<?php

/**
 * Convoca Publisher
 *
 * @package    Convoca\Publisher
 * @subpackage Includes
 *
 * @copyright  Copyright (C) 2026 Jose Carlos Nieto Ramos
 * @license    GPL-2.0-or-later
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 */

namespace ConvocaPublisher;

defined( 'ABSPATH' ) || exit;

class Publisher {

	private static ?Publisher $instance = null;

	/**
	 * Cuentas con las que publica esta instancia.
	 *
	 * @var array<string, \ConvocaPublisher\Channels\ChannelInterface>
	 */
	private array $channels = array();

	/**
	 * El mensaje propio de esta entrada (meta), por delante de la plantilla de la cuenta.
	 */
	public const MESSAGE_META = '_convoca_publisher_message';

	/**
	 * Marca por cuenta de que la entrada ya salió (publisher#20).
	 *
	 * Sustituye al booleano `_convoca_publisher_published`, que impedía compartir en una cuenta
	 * después de que otra hubiera publicado.
	 */
	public const SENT_META = '_convoca_publisher_sent';

	/**
	 * Arranca el motor con las cuentas indicadas.
	 *
	 * @param array<string, \ConvocaPublisher\Channels\ChannelInterface> $channels Cuentas.
	 */
	public static function init( array $channels ): void {
		if ( null === self::$instance ) {
			self::$instance = new self( $channels );
		}
		add_action( 'publish_post', array( self::$instance, 'on_publish_post' ), 10, 2 );
		add_action( 'future_to_publish', array( self::$instance, 'on_scheduled_publish' ), 10, 1 );
		add_action( 'convoca_publisher_async_publish', array( self::$instance, 'on_async_publish' ), 10, 1 );
		add_action( 'wp_ajax_convoca_publisher_preview_template', array( self::$instance, 'ajax_preview_template' ) );
	}

	public static function instance(): ?Publisher {
		return self::$instance;
	}

	/**
	 * Construye el motor con las cuentas indicadas.
	 *
	 * @param array<string, \ConvocaPublisher\Channels\ChannelInterface> $channels Cuentas.
	 */
	public function __construct( array $channels ) {
		$this->channels = $channels;
	}

	public function on_publish_post( int $post_id, \WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( $post->post_status !== 'publish' ) {
			return;
		}

		// Si tiene programación, no publicar ahora (lo hará el cron)
		$schedule_ts = (int) get_post_meta( $post_id, '_convoca_publisher_schedule_time', true );
		if ( $schedule_ts > 0 ) {
			return;
		}

		// Qué cuentas tienen algo que hacer: las que esperan revisión y las que envían solas.
		// Una cuenta en `manual` no se toca hasta que alguien comparte (publisher#20).
		if ( ! $this->has_work( $post_id ) ) {
			return;
		}

		// Envío DIFERIDO: encolar para el siguiente tick de cron.
		// No bloquear el guardado del post con llamadas síncronas a las redes.
		if ( ! wp_next_scheduled( 'convoca_publisher_async_publish', array( $post_id ) ) ) {
			wp_schedule_single_event( time() + 5, 'convoca_publisher_async_publish', array( $post_id ) );
		}
	}

	/**
	 * ¿Le queda algo por hacer a alguna cuenta con esta entrada?
	 *
	 * `manual` no cuenta (no envía ni encola) y una cuenta ya enviada tampoco.
	 *
	 * @param int $post_id Entrada.
	 */
	private function has_work( int $post_id ): bool {
		$enviadas = self::sent_map( $post_id );

		foreach ( Queue::accounts_for_post( $post_id, $this->channels ) as $channel_id => $channel ) {
			unset( $channel );
			$channel_id = (string) $channel_id;

			if ( Policy::MANUAL === Policy::policy_for( $channel_id ) ) {
				continue;
			}

			if ( ! isset( $enviadas[ $channel_id ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Cuentas a las que ya ha salido esta entrada, con su marca.
	 *
	 * @param int $post_id Entrada.
	 * @return array<string, array{time?: string, post_id?: string, permalink?: string}>
	 */
	public static function sent_map( int $post_id ): array {
		$mapa = array();

		// Una fila por cuenta: antes había un único array y dos envíos simultáneos se pisaban
		// (lee, añade, escribe; el que llegaba segundo borraba la marca del primero), así que
		// una cuenta quedaba «sin enviar» y un reintento duplicaba (auditoría 2026-12,
		// publisher#62).
		foreach ( (array) get_post_meta( $post_id ) as $clave => $valores ) {
			if ( 0 !== strpos( (string) $clave, self::SENT_META . '_' ) ) {
				continue;
			}

			// WordPress devuelve una lista de valores por clave; el doble de pruebas guarda el
			// valor tal cual, así que se aceptan las dos formas.
			$valor = is_array( $valores ) && array_is_list( $valores ) ? ( $valores[0] ?? null ) : $valores;

			if ( ! is_array( $valor ) || empty( $valor['channel'] ) ) {
				continue;
			}

			$mapa[ (string) $valor['channel'] ] = $valor;
		}

		// Compatibilidad: el array único de las versiones anteriores se sigue leyendo.
		$antiguo = get_post_meta( $post_id, self::SENT_META, true );

		if ( is_array( $antiguo ) ) {
			foreach ( $antiguo as $canal => $marca ) {
				if ( ! isset( $mapa[ (string) $canal ] ) && is_array( $marca ) ) {
					$mapa[ (string) $canal ] = $marca;
				}
			}
		}

		return $mapa;
	}

	/**
	 * Apunta que una entrada ha salido por una cuenta.
	 *
	 * @param int    $post_id   Entrada.
	 * @param string $channel_id Cuenta.
	 * @param string $remote_id  Identificador en la red (si lo devolvió).
	 */
	/**
	 * Limpia los textos de un resultado de canal antes de que salgan del plugin.
	 *
	 * @param array<string, mixed> $resultado Resultado del canal.
	 * @return array<string, mixed>
	 */
	public static function redactar_resultado( array $resultado ): array {
		foreach ( array( 'error', 'message', 'notice' ) as $clave ) {
			if ( isset( $resultado[ $clave ] ) && is_string( $resultado[ $clave ] ) ) {
				$resultado[ $clave ] = Crypto::redactar( $resultado[ $clave ] );
			}
		}

		return $resultado;
	}

	public static function mark_sent( int $post_id, string $channel_id, string $remote_id = '' ): void {
		// Escritura de una sola fila, sin leer el resto: dos cuentas a la vez ya no se pisan
		// (publisher#62).
		update_post_meta(
			$post_id,
			self::SENT_META . '_' . md5( $channel_id ),
			array(
				'channel'   => $channel_id,
				'time'      => (string) current_time( 'mysql' ),
				'post_id'   => $remote_id,
				'permalink' => (string) get_permalink( $post_id ),
			)
		);
	}

	/**
	 * Hook de cron para el envío diferido.
	 */
	public function on_async_publish( int $post_id ): void {
		$this->publish_post( $post_id );
	}

	/**
	 * Crear una propuesta por cuenta en vez de enviar.
	 *
	 * Es el modo por defecto: publicar la entrada no publica en redes. La propuesta
	 * guarda el mensaje final y se aprueba desde la pestaña de moderación.
	 *
	 * @return int Propuestas creadas.
	 */
	public function propose_post( int $post_id ): int {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type ) {
			return 0;
		}

		$enviadas = self::sent_map( $post_id );

		$cuentas = Queue::accounts_for_post( $post_id, $this->channels );
		if ( array() === $cuentas ) {
			update_post_meta( $post_id, '_convoca_publisher_proposal_note', $this->nota_sin_cuentas( $post_id ) );
			return 0;
		}

		$url      = (string) get_permalink( $post );
		$hashtags = $this->get_post_hashtags( $post );
		$creadas  = 0;

		foreach ( $cuentas as $channel_id => $channel ) {
			$channel_id = (string) $channel_id;

			if ( isset( $enviadas[ $channel_id ] ) || $this->cuenta_apartada( $post_id, $channel_id ) ) {
				continue;
			}

			$message = $this->build_channel_message( $post, $channel, $url, $hashtags );
			$red     = $this->network_of( $channel );
			$cabe    = Platform_Rules::check( $red, $message );
			Retry::enqueue_proposal( $post_id, (string) $channel_id, (string) $cabe['message'] );
			++$creadas;
		}

		if ( $creadas > 0 ) {
			delete_post_meta( $post_id, '_convoca_publisher_proposal_note' );
			update_post_meta( $post_id, '_convoca_publisher_proposed', current_time( 'mysql' ) );
		}

		return $creadas;
	}

	public function on_scheduled_publish( \WP_Post $post ): void {
		if ( ! get_option( 'convoca_publisher_enable_scheduler', true ) ) {
			return;
		}
		$this->publish_post( $post->ID );
	}

	/**
	 * Publicar un post en todos los canales configurados.
	 *
	 * @param int  $post_id
	 * @param bool $force    Ignorar si ya fue publicado
	 * @param bool $approved Si es true, se salta la moderación previa (envío aprobado).
	 * @return array<string, mixed>
	 */
	public function publish_post( int $post_id, bool $force = false, bool $approved = false ): array {
		return $this->publish_to_accounts( $post_id, array(), $force, $approved );
	}

	/**
	 * Publicar en unas cuentas concretas, o en las que le toquen a la entrada si no se dice
	 * ninguna.
	 *
	 * Un solo camino para todo: compartir a mano en una cuenta no puede ser una copia del
	 * envío normal, o se queda sin el registro, sin el reintento y sin el recorte por red.
	 *
	 * @param string[] $account_ids Cuentas destino (ids de cuenta); vacío = las de la entrada.
	 * @return array<string, mixed>
	 */
	public function publish_to_accounts( int $post_id, array $account_ids = array(), bool $force = false, bool $approved = false, string $message_override = '' ): array {
		$post = get_post( $post_id );
		if ( ! $post || $post->post_type !== 'post' ) {
			return array();
		}

		$enviadas = self::sent_map( $post_id );

		$url       = get_permalink( $post );
		$image_url = $this->get_featured_image( $post );
		$image_alt = self::get_featured_image_alt( $post_id );
		$hashtags  = $this->get_post_hashtags( $post );
		$results   = array();

		// Validaciones previas a la publicación
		$warnings  = array();
		$ambiguous = array();
		if ( empty( trim( $post->post_title ) ) ) {
			$warnings[] = __( 'El título del post está vacío.', 'convoca-publisher' );
		}
		if ( empty( $image_url ) ) {
			$warnings[] = __( 'No hay imagen destacada. Algunas redes (Facebook, Twitter) requieren imagen.', 'convoca-publisher' );
		}

		$sent_any       = false;
		$pending_review = false;

		// A qué cuentas va: la regla vive en Queue (desmarcada en el editor o sin
		// credenciales, no recibe la entrada).
		$cuentas = Queue::accounts_for_post( $post->ID, $this->channels );

		if ( array() !== $account_ids ) {
			$cuentas = array_intersect_key( $cuentas, array_flip( $account_ids ) );

			// Compartir a mano en una cuenta concreta es una acción explícita: la cuenta
			// desmarcada en la entrada no se excluye (publisher#131). Sin credenciales no se
			// puede enviar, y se dice por qué en vez de quedarse en «No se pudo compartir».
			if ( $force ) {
				foreach ( $account_ids as $cuenta_id ) {
					$cuenta_id = (string) $cuenta_id;

					if ( isset( $cuentas[ $cuenta_id ] ) || ! isset( $this->channels[ $cuenta_id ] ) ) {
						continue;
					}

					$canal = $this->channels[ $cuenta_id ];

					if ( ! $canal->is_available() ) {
						$results[ $cuenta_id ] = array(
							'success' => false,
							'error'   => sprintf(
								/* translators: %s: nombre de la cuenta. */
								__( 'La cuenta %s no tiene sus credenciales completas: complétalas en Canales antes de compartir.', 'convoca-publisher' ),
								$canal->get_name()
							),
						);
						continue;
					}

					$cuentas[ $cuenta_id ] = $canal;
				}
			}
		}

		foreach ( $cuentas as $channel_id => $channel ) {
			$channel_id = (string) $channel_id;
			$policy     = Policy::policy_for( $channel_id );

			// `manual`: no se envía ni se encola; solo sale cuando alguien comparte esa cuenta.
			if ( Policy::MANUAL === $policy && ! $force ) {
				$results[ $channel_id ] = array(
					'success' => false,
					'skipped' => Policy::MANUAL,
				);
				continue;
			}

			// Envío normal: no se repite lo que ya salió por esa cuenta.
			if ( ! $force && isset( $enviadas[ $channel_id ] ) ) {
				$results[ $channel_id ] = array(
					'success' => false,
					'skipped' => 'enviada',
				);
				continue;
			}

			$message = $this->build_channel_message( $post, $channel, $url, $hashtags, $message_override );

			// Lo que admite la red: se recorta lo que no cabe y se avisa de lo que solo conviene.
			$red    = $this->network_of( $channel );
			$cabe   = Platform_Rules::check( $red, $message );
			$avisos = array();

			if ( ! $cabe['fit'] ) {
				$avisos['trimmed'] = array(
					'from' => mb_strlen( $message ),
					'to'   => mb_strlen( $cabe['message'] ),
				);
				$warnings[]        = sprintf(
					/* translators: 1: nombre del canal, 2: caracteres que tenía, 3: caracteres que se enviaron */
					__( 'El mensaje no cabía en %1$s: se recortó de %2$d a %3$d caracteres.', 'convoca-publisher' ),
					$channel->get_name(),
					mb_strlen( $message ),
					mb_strlen( $cabe['message'] )
				);
			}

			if ( array() !== $cabe['warnings'] ) {
				$avisos['warnings'] = $cabe['warnings'];
			}

			$message = $cabe['message'];

			// Observar: se registra lo que se habría publicado y no se toca el canal.
			// No crea propuesta aprobable ni fila de reintento (estado `observado`), así que
			// el cron de reintentos no la toca y nadie puede «aprobar» un envío que no hubo.
			// Ni siquiera `force` lo salta: es una salvaguarda, no una preferencia (H-033).
			if ( Policy::OBSERVE === $policy ) {
				$nuevo = ! Retry::has_observed( $post_id, $channel_id );
				Retry::observe( $post_id, $channel_id, $message );

				$results[ $channel_id ] = array(
					'success'  => false,
					'observed' => true,
				);

				if ( $nuevo ) {
					$this->log_publish(
						array(
							'post_id'   => $post_id,
							'title'     => $post->post_title,
							'channel'   => $channel_id,
							'permalink' => $url,
							'success'   => false,
							'observed'  => true,
							'time'      => current_time( 'mysql' ),
							'response'  => __( 'Observado: no se ha publicado (cuenta en modo observar).', 'convoca-publisher' ),
						)
					);
				}
				continue;
			}

			// Moderación (PRO): la cuenta en `revisar` deja una propuesta, no se envía.
			if ( Policy::REVIEW === $policy && ! $approved ) {
				if ( ! Retry::has_proposal( $post_id, $channel_id ) ) {
					Retry::enqueue_proposal( $post_id, $channel_id, $message );
				}
				$pending_review         = true;
				$results[ $channel_id ] = array(
					'success'        => false,
					'pending_review' => true,
				);

				$this->log_publish(
					array(
						'post_id'  => $post_id,
						'title'    => $post->post_title,
						'channel'  => $channel_id,
						'success'  => false,
						'time'     => current_time( 'mysql' ),
						'response' => __( 'Pendiente de revisión.', 'convoca-publisher' ),
					)
				);
				continue;
			}

			if ( Queue::daily_limit_reached( (string) $channel_id ) ) {
				$results[ $channel_id ] = array(
					'success' => false,
					'error'   => __( 'Límite diario de esta cuenta alcanzado; no se ha enviado.', 'convoca-publisher' ),
				);
				$warnings[]             = sprintf(
					/* translators: %s: nombre de la cuenta */
					__( 'No se envió a %s: límite diario alcanzado.', 'convoca-publisher' ),
					$channel->get_name()
				);
				continue;
			}

			// Cerrojo por entrada y cuenta: dos trabajadores no pueden enviar a la vez
			// la misma publicación a la misma red (issue #32).
			if ( ! $this->claim( $post_id, $channel_id ) ) {
				$results[ $channel_id ] = array(
					'success' => false,
					'skipped' => 'en_curso',
				);
				continue;
			}

			// El «¿ya salió?» de arriba se leyó ANTES del cerrojo: entre leer y cerrar, otro
			// trabajador puede haber publicado. Se vuelve a comprobar ya con el cerrojo tomado
			// (auditoría 2026-12, publisher#60).
			$ya_enviadas = self::sent_map( $post_id );

			if ( ! $force && isset( $ya_enviadas[ $channel_id ] ) ) {
				$this->release( $post_id, $channel_id );
				$results[ $channel_id ] = array(
					'success' => false,
					'skipped' => 'enviada',
				);
				continue;
			}

			try {
				self::preparar_alt( $channel, $post_id );

				$result = $channel->publish( $post_id, $message, $url, $image_url );

				// El texto de error viene de la red (o de `WP_Error`, que arrastra la URL con el
				// token dentro). Se limpia aquí, en el único punto por el que pasan todos los
				// canales antes de ir al historial, al correo y a la pantalla (publisher#83).
				$result = self::redactar_resultado( $result );

				$results[ $channel_id ] = array_merge( $result, $avisos );
				$sent_any               = true;

				if ( ! empty( $result['success'] ) ) {
					self::mark_sent( $post_id, $channel_id, (string) ( $result['post_id'] ?? '' ) );
				}

				$this->log_publish(
					array(
						'post_id'   => $post_id,
						'title'     => $post->post_title,
						'channel'   => $channel_id,
						'permalink' => $url,
						'success'   => $result['success'],
						'time'      => current_time( 'mysql' ),
						// Un envío puede salir bien en una red y mal en otra (el muro se publica y
						// Instagram falla): el aviso va con la respuesta para que el historial lo cuente.
						'response'  => trim(
							(string) ( $result['post_id'] ?? $result['error'] ?? '' )
							. ( '' !== (string) ( $result['notice'] ?? '' ) ? ' — ' . (string) ( $result['notice'] ?? '' ) : '' )
						),
					)
				);

				// D14 — Si la red falla, encolar reintento con backoff.
				if ( empty( $result['success'] ) ) {
					Retry::enqueue( $post_id, $channel_id, $message, 0 );
				}
			} catch ( \Throwable $e ) {
				// Una excepción después de haber publicado en la red deja el envío en el aire: sin
				// esto no se registraba nada, la cuenta seguía como no enviada y el siguiente pase
				// (cron o «Compartir») publicaba otra vez (auditoría 2026-12, publisher#61).
				// No se reintenta solo: se marca para revisar, porque puede haber salido.
				$results[ $channel_id ]   = array(
					'success'   => false,
					'ambiguous' => true,
					'error'     => $e->getMessage(),
				);
				$ambiguous[ $channel_id ] = $e->getMessage();

				update_post_meta( $post_id, '_convoca_publisher_revisar_' . md5( $channel_id ), $e->getMessage() );

				$this->log_publish(
					array(
						'post_id'   => $post_id,
						'title'     => $post->post_title,
						'channel'   => $channel_id,
						'permalink' => $url,
						'success'   => false,
						'time'      => current_time( 'mysql' ),
						'response'  => __( 'Envío ambiguo: excepción tras la llamada, comprueba en la red si salió — ', 'convoca-publisher' ) . $e->getMessage(),
					)
				);
			} finally {
				$this->release( $post_id, $channel_id );
			}
		}

		if ( $pending_review ) {
			update_post_meta( $post_id, '_convoca_publisher_moderation', 'pending' );
		}

		if ( $sent_any ) {
			update_post_meta( $post_id, '_convoca_publisher_published', true );
			update_post_meta( $post_id, '_convoca_publisher_publish_results', $results );
		}

		// Adjuntar warnings al resultado si los hay
		// Los avisos son para quien escribe (título vacío, sin imagen destacada, recorte): se
		// devuelven para que la pantalla los enseñe, pero **no** se escriben en el historial.
		// Un historial con una fila roja por cada envío que sí salió no informa de nada.
		if ( ! empty( $warnings ) ) {
			$results['_warnings'] = $warnings;
		}

		return $results;
	}

	/**
	 * Cerrojo asesor de MySQL por entrada y cuenta.
	 *
	 * GET_LOCK es atómico entre procesos; si otro trabajador lo tiene, este sigue sin enviar
	 * y lo deja marcado como `en_curso` (issue #32). Se libera siempre al terminar el envío.
	 *
	 * @param int    $post_id    Entrada.
	 * @param string $channel_id Cuenta.
	 */
	private function claim( int $post_id, string $channel_id ): bool {
		global $wpdb;

		$name = 'convoca_publisher_' . md5( $post_id . '|' . $channel_id );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- el nombre va por prepare.
		$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $name ) );

		return '1' === (string) $got;
	}

	/**
	 * Suelta el cerrojo de la entrada y cuenta.
	 *
	 * @param int    $post_id    Entrada.
	 * @param string $channel_id Cuenta.
	 */
	private function release( int $post_id, string $channel_id ): void {
		global $wpdb;

		$name = 'convoca_publisher_' . md5( $post_id . '|' . $channel_id );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- el nombre va por prepare.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}

	/**
	 * Nota para el editor cuando el enrutado no deja ninguna cuenta.
	 *
	 * @param int $post_id Entrada.
	 */
	private function nota_sin_cuentas( int $post_id ): string {
		return Routing::no_match_note( $post_id ) ?: __( 'No hay cuentas disponibles para esta entrada.', 'convoca-publisher' );
	}

	/**
	 * ¿Esta cuenta ya tiene propuesta u observación, o está en `observar`?
	 *
	 * Observar no crea propuesta aprobable: se registra la observación y nada más.
	 *
	 * @param int    $post_id    Entrada.
	 * @param string $channel_id Cuenta.
	 */
	private function cuenta_apartada( int $post_id, string $channel_id ): bool {
		return Retry::has_proposal( $post_id, $channel_id )
			|| Retry::has_observed( $post_id, $channel_id )
			|| Policy::OBSERVE === Policy::policy_for( $channel_id );
	}

	/**
	 * Resultado de la simulación para una cuenta que no envía (manual u observar).
	 *
	 * @param string                                                   $policy  Estado efectivo.
	 * @param \ConvocaPublisher\Channels\ChannelInterface              $channel Cuenta.
	 * @return array<string, mixed>
	 */
	private static function preview_skip( string $policy, \ConvocaPublisher\Channels\ChannelInterface $channel ): array {
		if ( Policy::OBSERVE === $policy ) {
			return array(
				'success'  => false,
				'skipped'  => Policy::OBSERVE,
				'observed' => true,
				'dry_run'  => true,
				'message'  => sprintf(
					/* translators: %s: channel name */
					__( 'Simulación: %s está en modo observar y no se enviaría.', 'convoca-publisher' ),
					$channel->get_name()
				),
			);
		}

		return array(
			'success' => false,
			'skipped' => Policy::MANUAL,
			'dry_run' => true,
			'message' => sprintf(
				/* translators: %s: channel name */
				__( 'Simulación: %s está en modo manual y no se enviaría.', 'convoca-publisher' ),
				$channel->get_name()
			),
		);
	}

	/**
	 * Resultado de la simulación para una cuenta que sí enviaría.
	 *
	 * @param \ConvocaPublisher\Channels\ChannelInterface $channel Cuenta.
	 * @return array<string, mixed>
	 */
	private static function preview_ok( \ConvocaPublisher\Channels\ChannelInterface $channel ): array {
		return array(
			'success' => true,
			'dry_run' => true,
			'message' => sprintf(
				/* translators: %s: channel name */
				__( 'Simulación: se publicaría en %s.', 'convoca-publisher' ),
				$channel->get_name()
			),
		);
	}

	/**
	 * Simular el envío normal sin publicar en ninguna red (issue #30).
	 *
	 * Se usa cuando la pantalla de pruebas no tiene un canal configurado: antes publicaba
	 * en todas las cuentas reales, que es justo lo que una prueba no debe hacer.
	 *
	 * @param int $post_id Entrada a simular.
	 * @return array<string, mixed>
	 */
	public function preview_post( int $post_id ): array {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type ) {
			return array();
		}

		$results = array();
		foreach ( Queue::accounts_for_post( $post_id, $this->channels ) as $channel_id => $channel ) {
			$channel_id = (string) $channel_id;
			$policy     = Policy::policy_for( $channel_id );

			$results[ $channel_id ] = ( Policy::MANUAL === $policy || Policy::OBSERVE === $policy )
				? self::preview_skip( $policy, $channel )
				: self::preview_ok( $channel );
		}

		return $results;
	}

	/**
	 * Publica en UN canal y solo en él, para probar la integración sin tocar las demás.
	 *
	 * Es una publicación de verdad: si el canal elegido es el del centro social, en él queda.
	 * Por eso existe el ajuste del canal de pruebas; aquí no se decide nada, se obedece.
	 *
	 * No pasa por la cola ni por el historial: no es una publicación de la entrada, es una
	 * prueba, y el resultado se cuenta en la pantalla.
	 *
	 * @param int    $post_id    Entrada con la que se prueba.
	 * @param string $channel_id Cuenta o red a la que mandarlo.
	 * @return array{success: bool, post_id?: string, error?: string, networks?: string, notice?: string}
	 */
	public function publish_test( int $post_id, string $channel_id ): array {
		$post  = get_post( $post_id );
		$canal = $this->channels[ $channel_id ] ?? null;

		if ( ! $post instanceof \WP_Post || ! $canal ) {
			return array(
				'success' => false,
				'error'   => __( 'Ese canal no está configurado.', 'convoca-publisher' ),
			);
		}

		self::preparar_alt( $canal, (int) $post_id );

		$resultado = $canal->publish(
			$post_id,
			$this->preview_message( $post_id, $channel_id ),
			(string) get_permalink( $post ),
			$this->get_featured_image( $post )
		);

		// Una prueba manda un mensaje de verdad, así que tiene que dejar rastro: si no, «¿salió?»
		// no se puede responder mirando el historial, y eso fue justo lo que pasó. Va marcada como
		// prueba para no confundirla con una publicación de la entrada.
		$this->log_publish(
			array(
				'post_id'   => $post_id,
				'title'     => $post->post_title,
				'channel'   => $channel_id,
				'permalink' => (string) get_permalink( $post ),
				'success'   => ! empty( $resultado['success'] ),
				'time'      => current_time( 'mysql' ),
				'response'  => ! empty( $resultado['success'] )
					? __( 'Prueba de publicación: salió.', 'convoca-publisher' )
					: (string) ( $resultado['error'] ?? __( 'Prueba de publicación: falló.', 'convoca-publisher' ) ),
				'test'      => true,
			)
		);

		return $resultado;
	}

	/**
	 * Cómo queda el mensaje de esta entrada en una cuenta, con lo que se mande para este
	 * envío concreto por delante (es lo que enseña y usa «compartir ahora en esta cuenta»).
	 */
	public function preview_message( int $post_id, string $account_id, string $override = '' ): string {
		$post  = get_post( $post_id );
		$canal = $this->channels[ $account_id ] ?? null;

		if ( ! $post || ! $canal ) {
			return '';
		}

		return $this->build_channel_message( $post, $canal, (string) get_permalink( $post ), $this->get_post_hashtags( $post ), $override );
	}

	/**
	 * Obtener el mensaje formateado para un canal específico.
	 * Método público que envuelve build_channel_message() para testing.
	 */
	public function get_channel_message( int $post_id, string $channel_id ): string {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return '';
		}
		$channel = $this->channels[ $channel_id ] ?? null;
		if ( ! $channel ) {
			return '';
		}
		$url      = get_permalink( $post );
		$hashtags = $this->get_post_hashtags( $post );
		return $this->build_channel_message( $post, $channel, $url, $hashtags );
	}

	/**
	 * De qué red es este canal.
	 *
	 * Con cuentas (perfiles) el canal es un envoltorio que dice a qué red pertenece; un canal
	 * suelto es ya la red. Preguntar por el envoltorio en cada sitio invita a que uno se olvide
	 * y acabe aplicando las reglas de otra red (o de ninguna).
	 */
	private function network_of( \ConvocaPublisher\Channels\ChannelInterface $channel ): string {
		if ( method_exists( $channel, 'get_channel_id' ) ) {
			return (string) $channel->get_channel_id();
		}

		return (string) $channel->get_id();
	}

	/**
	 * Variables que se pueden usar en una plantilla.
	 *
	 * Una sola lista: la usan la ayuda de la pantalla y los botones que las insertan. Si
	 * estuvieran en dos sitios, la ayuda acabaría prometiendo algo que ya no existe.
	 *
	 * @return array<string, string> variable => para qué sirve
	 */
	public static function variables(): array {
		return array(
			'{title}'               => __( 'Título de la entrada', 'convoca-publisher' ),
			'{titulo_negrita}'      => __( 'Título en negrita, en las redes que admiten formato (Telegram y Mastodon)', 'convoca-publisher' ),
			'{excerpt}'             => __( 'Extracto de la entrada', 'convoca-publisher' ),
			'{entradilla}'          => __( 'Texto anterior al «seguir leyendo», o el extracto si no lo lleva', 'convoca-publisher' ),
			'{url}'                 => __( 'Enlace permanente de la entrada', 'convoca-publisher' ),
			'{hashtags}'            => __( 'Primeras 5 etiquetas como hashtags', 'convoca-publisher' ),
			'{date}'                => __( 'Fecha de publicación', 'convoca-publisher' ),
			'{author}'              => __( 'Nombre del autor', 'convoca-publisher' ),
			'{featured_image}'      => __( 'URL de la imagen destacada', 'convoca-publisher' ),
			'{categorias}'          => __( 'Nombres de las categorías, separados por comas', 'convoca-publisher' ),
			'{categorias_hashtags}' => __( 'Primeras 5 categorías como hashtags', 'convoca-publisher' ),
			'{etiquetas}'           => __( 'Nombres de las etiquetas, separados por comas (sin almohadilla)', 'convoca-publisher' ),
			'{sitio}'               => __( 'Nombre del sitio', 'convoca-publisher' ),
			'{autor_url}'           => __( 'Enlace a la lista de entradas del autor', 'convoca-publisher' ),
		);
	}

	/**
	 * Plantilla de fábrica de cada red: lo que se usa cuando no hay nada escrito.
	 *
	 * Vive aquí y no en la pantalla para que la pantalla pueda enseñarla y el publicador
	 * usarla con el mismo texto. Cada red tiene su forma: X va corta y sin hashtags (no
	 * caben), Instagram vive en el canal de Facebook y sí los lleva, y Google My Business
	 * prefiere el extracto.
	 *
	 * @return array<string, string> network_id => plantilla
	 */
	public static function factory_templates(): array {
		return array(
			'facebook'         => '{title} — {url} {hashtags}',
			'linkedin'         => '{title} — {url} {hashtags}',
			'twitter'          => '{title} {url}',
			'tiktok'           => '{title}',
			'googlemybusiness' => '{excerpt} — {url}',
			'telegram'         => '{title} — {url} {hashtags}',
			'mastodon'         => '{title} — {url} {hashtags}',
		);
	}

	/**
	 * Construir mensaje específico para un canal usando su plantilla.
	 */
	private function build_channel_message( \WP_Post $post, \ConvocaPublisher\Channels\ChannelInterface $channel, string $url, string $hashtags, string $override = '' ): string {
		// Con cuentas (perfiles), el id del canal es el de la cuenta: la red va aparte.
		$network_id   = $this->network_of( $channel );
		$template_key = 'convoca_publisher_' . $network_id . '_template';
		$default      = self::factory_templates()[ $network_id ] ?? '{title} — {url}';

		// De lo más concreto a lo más general: lo que se escribe para este envío, lo que se
		// escribe para esta entrada, la plantilla de la cuenta, la de la red y la global.
		$candidatas = array_filter(
			array(
				$override,
				(string) get_post_meta( $post->ID, self::MESSAGE_META, true ),
				$channel instanceof Channel_Profile ? $channel->get_template() : '',
				(string) get_option( $template_key, '' ),
				(string) get_option( 'convoca_publisher_message_template', '' ),
			),
			static fn( string $candidata ): bool => '' !== trim( $candidata )
		);

		// El primero que haya manda: lo de este envío, lo de la entrada, la cuenta, la red, lo global.
		$template = array() === $candidatas ? $default : (string) array_values( $candidatas )[0];

		return $this->render_template( $post, $template, $url, $hashtags, $network_id );
	}

	/**
	 * Sustituye las variables de una plantilla con los datos de una entrada.
	 *
	 * Es el ÚNICO sitio donde se sustituyen: lo usan tanto la publicación real como la
	 * vista previa de la pantalla de plantillas, para que lo que se ve sea exactamente lo
	 * que se manda. Si hubiera dos listas de variables, la vista previa mentiría.
	 *
	 * @param \WP_Post $post     Entrada.
	 * @param string   $template Plantilla con las variables sin sustituir.
	 * @param string   $url      Enlace a usar (vacío = el permanente de la entrada).
	 * @param string   $hashtags Hashtags ya preparados (vacío = los de las etiquetas).
	 */
	public function render_template( \WP_Post $post, string $template, string $url = '', string $hashtags = '', string $network = '' ): string {
		if ( '' === $url ) {
			$url = (string) get_permalink( $post );
		}

		if ( '' === $hashtags ) {
			$hashtags = $this->get_post_hashtags( $post );
		}

		$excerpt = self::extracto( $post );

		// La categoría por defecto del sitio no aporta nada al mensaje: si un blog no ha
		// tocado las categorías, TODAS las entradas están ahí y el mensaje saldría diciendo
		// «Uncategorized» en cada publicación. Se trata como si no hubiera categorías.
		$categorias = array_values(
			array_diff(
				(array) wp_get_post_categories( $post->ID, array( 'fields' => 'names' ) ),
				array( (string) get_cat_name( (int) get_option( 'default_category' ) ) )
			)
		);

		// La entradilla: lo que va antes del «seguir leyendo» (`<!--more-->`), que es lo que
		// se enseña en un mensaje corto. Si la entrada no lo lleva, vale el extracto.
		$entradilla = '';
		$partes     = explode( '<!--more-->', (string) $post->post_content, 2 );
		if ( count( $partes ) > 1 ) {
			$entradilla = trim( wp_strip_all_tags( $partes[0] ) );
		}

		// En las redes que interpretan HTML, lo que viene de la entrada se escapa: un `&` o un `<`
		// en un título rompen el parseo y la red rechaza el mensaje entero. Nuestro propio `<b>` no
		// se escapa, porque se añade después.
		//
		// En las que no interpretan HTML (Facebook, Instagram, LinkedIn, X, …) WordPress puede
		// tener guardado el título con entidades (`&amp;`) cuando lo escribió alguien sin
		// `unfiltered_html`: se decodifican aquí, en el único sitio que sustituye variables, para
		// que el mensaje diga «Huerto & compost» y no «Huerto &amp; compost» (publisher#153).
		$escapa = static fn( string $valor ): string => 'html' === Platform_Rules::bold_format( $network )
			? esc_html( $valor )
			: html_entity_decode( $valor, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		// El título, escapado una sola vez si la red interpreta HTML: se usa para `{title}` y, en
		// las redes con formato, dentro de `{titulo_negrita}`. Escaparlo dos veces sacaría
		// `&amp;amp;` a la vista.
		$titulo = $escapa( (string) $post->post_title );

		// Y el título en negrita, solo donde la red acepta formato: donde no, sale tal cual, para
		// que la misma plantilla valga en todas y ninguna enseñe etiquetas.
		$titulo_negrita = 'html' === Platform_Rules::bold_format( $network )
			? '<b>' . $titulo . '</b>'
			: $titulo;

		$replacements = array(
			'{title}'               => $titulo,
			'{titulo_negrita}'      => $titulo_negrita,
			'{entradilla}'          => $escapa( '' !== $entradilla ? $entradilla : wp_trim_words( $excerpt, 25, '…' ) ),
			'{categorias}'          => $escapa( implode( ', ', $categorias ) ),
			'{categorias_hashtags}' => $this->names_to_hashtags( $categorias ),
			'{etiquetas}'           => $escapa( implode( ', ', (array) wp_get_post_tags( $post->ID, array( 'fields' => 'names' ) ) ) ),
			'{sitio}'               => $escapa( (string) get_bloginfo( 'name' ) ),
			'{autor_url}'           => (string) get_author_posts_url( (int) $post->post_author ),
			'{excerpt}'             => $escapa( wp_trim_words( $excerpt, 25, '…' ) ),
			'{url}'                 => $url,
			'{hashtags}'            => $hashtags,
			'{permalink}'           => $url,
			'{date}'                => $escapa( (string) get_the_date( '', $post ) ),
			'{author}'              => $escapa( (string) get_the_author_meta( 'display_name', (int) $post->post_author ) ),
			'{featured_image}'      => $this->get_featured_image( $post ),
		);

		// Una sola pasada sobre el texto original, con las claves en minúsculas para no distinguir
		// mayúsculas. Con `str_ireplace` la sustitución es secuencial: si el **título** de una entrada
		// contiene `{url}`, se expandía en la pasada siguiente y el mensaje enviado no coincidía con el
		// título. Y lo mismo con cualquier variable que escribiera el autor del post (publisher#75).
		// Con `preg_replace_callback` cada llave se sustituye una vez y el resultado no se vuelve a mirar.
		$mapa = array();

		foreach ( $replacements as $clave => $valor ) {
			$mapa[ strtolower( $clave ) ] = $valor;
		}

		return (string) preg_replace_callback(
			'/\{[a-z_]+\}/i',
			static fn( array $m ): string => $mapa[ strtolower( $m[0] ) ] ?? $m[0],
			$template
		);
	}


	/**
	 * El extracto de una entrada, sin filtros ni bucle.
	 *
	 * `get_the_excerpt()` está pensado para la plantilla y aplica los filtros de excerpt (y, si está
	 * vacío, monta uno con `wp_trim_excerpt`): llamarlo desde el editor o desde un cron ejecuta código
	 * de otros plugins fuera de su contexto. Aquí se lee lo guardado y, si no hay, se recorta el
	 * contenido quitando etiquetas y shortcodes (publisher#76).
	 *
	 * @param \WP_Post $post Entrada.
	 * @return string
	 */
	public static function extracto( \WP_Post $post ): string {
		$excerpt = trim( (string) $post->post_excerpt );

		if ( '' === $excerpt ) {
			$texto = wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) );

			// `strip_shortcodes` solo quita los shortcodes **registrados**: uno de un plugin que se
			// desactivó, o escrito a mano, se queda en el mensaje. Comprobado en la demo: `[galeria
			// ids="1,2"]` llegaba entero a la vista previa. Un mensaje de red social no lleva corchetes
			// de plantilla.
			$texto = (string) preg_replace( '/\[[^\]]*\]/', '', $texto );

			$excerpt = wp_trim_words( trim( (string) preg_replace( '/\s+/', ' ', $texto ) ), 30, '…' );
		}

		return $excerpt;
	}

	/**
	 * Cómo quedaría el mensaje en una red: el texto ya sustituido, cuánto ocupa según las
	 * reglas de esa red (que cuentan los enlaces con su peso real, no como caracteres
	 * normales) y qué se mandaría si no cabe.
	 *
	 * @param int    $post_id    Entrada con la que se prueba.
	 * @param string $network_id Red, para aplicar sus límites.
	 * @param string $template   Plantilla tal y como está escrita en pantalla, sin guardar.
	 * @return array<string, mixed>
	 */
	public function preview_for_network( int $post_id, string $network_id, string $template ): array {
		$post = get_post( $post_id );

		if ( ! $post instanceof \WP_Post ) {
			return array( 'error' => __( 'Esa entrada no existe.', 'convoca-publisher' ) );
		}

		$mensaje = $this->render_template( $post, $template, '', '', $network_id );
		$limite  = Platform_Rules::limit( $network_id );
		$cuenta  = Platform_Rules::count( $network_id, $mensaje );
		$cabe    = $cuenta <= $limite;

		return array(
			'message'   => $cabe ? $mensaje : Platform_Rules::trim( $network_id, $mensaje ),
			'recortado' => ! $cabe,
			'count'     => $cuenta,
			'limit'     => $limite,
			'restante'  => max( 0, $limite - $cuenta ),
			'entry'     => array(
				'id'    => $post->ID,
				'title' => get_the_title( $post ),
			),
		);
	}

	/**
	 * Obtener hashtags de las primeras 5 etiquetas del post.
	 */
	private function get_post_hashtags( \WP_Post $post ): string {
		return $this->names_to_hashtags( (array) wp_get_post_tags( $post->ID, array( 'fields' => 'names' ) ) );
	}

	/**
	 * Convierte una lista de nombres (etiquetas o categorías) en hashtags.
	 *
	 * Criterio (decidido en publisher#160 y escrito también en la ayuda de Plantillas):
	 * `sanitize_title` quita acentos y ñ, pasa a minúsculas y deja guiones; los guiones se
	 * quitan después para que quede una sola palabra: «Educación ambiental» da
	 * `#educacionambiental` y «año 2027» da `#ano2027`. Se mantiene a propósito: es lo que
	 * aceptan todas las redes del plugin sin discusión sobre mayúsculas Unicamel.
	 *
	 * Una etiqueta que no deja un slug de alfanuméricos (o de una sola letra) no genera
	 * hashtag: `#` suelto, `#%f0%9f%8d%8a` o `#c` son basura publicada y consumen cupo
	 * (publisher#155). El tope cuenta solo hashtags válidos y distintos.
	 *
	 * @param array<int, string> $names Nombres tal y como están escritos.
	 * @param int                $limit Cuántos como mucho.
	 */
	private function names_to_hashtags( array $names, int $limit = 5 ): string {
		if ( empty( $names ) ) {
			return '';
		}

		// Dos etiquetas distintas acaban en el mismo hashtag más veces de las que parece: la
		// variante en minúsculas de la misma frase, o dos que solo se distinguen en un signo.
		// Se repite una sola vez, y el tope cuenta hashtags distintos, no etiquetas.
		$hashtags = array();

		foreach ( $names as $name ) {
			$slug = str_replace( array( '-', '_', ' ' ), '', sanitize_title( (string) $name ) );

			// Ni vacío, ni con `%` (lo que WordPress codifica de un emoji), ni de una sola letra.
			if ( ! preg_match( '/^[A-Za-z0-9]{2,}$/', $slug ) ) {
				continue;
			}

			$tag = '#' . $slug;

			if ( in_array( $tag, $hashtags, true ) ) {
				continue;
			}

			$hashtags[] = $tag;

			if ( count( $hashtags ) >= $limit ) {
				break;
			}
		}

		return implode( ' ', $hashtags );
	}

	private function get_featured_image( \WP_Post $post ): string {
		$thumb_id = get_post_thumbnail_id( $post );
		if ( ! $thumb_id ) {
			return '';
		}
		$image = wp_get_attachment_image_src( $thumb_id, 'large' );
		return $image ? $image[0] : '';
	}

	/**
	 * Deja puesto en el canal el texto alternativo de la imagen destacada, si lo admite.
	 *
	 * El alt no viaja en `publish()` (el contrato se queda con cuatro parámetros): solo lo
	 * usan Mastodon y X, que exponen `set_image_alt()` (publisher#156).
	 *
	 * @param object $canal   Instancia del canal o cuenta.
	 * @param int    $post_id Entrada.
	 */
	public static function preparar_alt( object $canal, int $post_id ): void {
		if ( method_exists( $canal, 'set_image_alt' ) ) {
			$canal->set_image_alt( self::get_featured_image_alt( $post_id ) );
		}
	}

	/**
	 * Texto alternativo de la imagen destacada: el `alt` que ya está en la Mediateca.
	 *
	 * Lo usan Mastodon y X, que lo admiten (publisher#156).
	 *
	 * @param int $post_id Entrada.
	 */
	public static function get_featured_image_alt( int $post_id ): string {
		$thumb_id = (int) get_post_thumbnail_id( $post_id );

		if ( $thumb_id <= 0 ) {
			return '';
		}

		return trim( (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) );
	}

	/**
	 * Guarda una entrada en el historial de envíos.
	 *
	 * @param array<string, mixed> $entry Entrada del historial.
	 */
	public function log_publish( array $entry ): void {
		Historial::anadir( $entry );
	}   /**
	 * Vista previa de una plantilla sin guardarla: lo que se está escribiendo ahora mismo.
	 */
	public function ajax_preview_template(): void {
		check_ajax_referer( 'convoca_publisher_preview', '_wpnonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '-1' );
		}

		$post_id    = intval( $_POST['post_id'] ?? 0 );
		$network_id = sanitize_key( wp_unslash( (string) ( $_POST['network'] ?? '' ) ) );
		// La plantilla llega sin guardar y sin sustituir: sale del área de texto.
		$template = wp_kses_post( wp_unslash( (string) ( $_POST['template'] ?? '' ) ) );

		// La vista de Plantillas manda el id de la RED (`data-cp-network`), no el de una cuenta,
		// y el JS espera el objeto con message/count/limit/recortado/restante (H-127).
		wp_send_json( $this->preview_for_network( $post_id, $network_id, $template ) );
	}
}
