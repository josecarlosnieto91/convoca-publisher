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

/**
 * Cola de reintentos con backoff configurable y cola de moderación previa.
 *
 * La misma tabla `convoca_publisher_retry_queue` aloja dos flujos:
 *  - Reintentos: entradas con status `pending` que se reintentan con backoff
 *    creciente hasta agotar MAX_ATTEMPTS intentos.
 *  - Moderación: entradas con status `pending_review` que esperan aprobación
 *    manual del administrador antes de publicarse.
 */
class Retry {

	private const TABLE = 'convoca_publisher_retry_queue';

	private const TABLE_VERSION = 3;

	private const TABLE_VERSION_OPTION = 'convoca_publisher_retry_table_version';

	private const CRON_HOOK = 'convoca_publisher_retry_event';

	private const MAX_ATTEMPTS = 5;

	/**
	 * Backoff por defecto en horas (1h, 4h, 12h, 24h, 72h).
	 *
	 * @var array<int, int>
	 */
	private const DEFAULT_BACKOFF_HOURS = array( 1, 4, 12, 24, 72 );

	public const STATUS_PENDING = 'pending';

	public const STATUS_PROCESSING = 'processing';

	private const STATUS_PENDING_REVIEW = 'pending_review';

	public const STATUS_PROPOSAL = 'proposal';

	public const STATUS_FAILED = 'failed';

	/**
	 * Cuenta en `observar`: se registra lo que se habría publicado, sin enviar ni ofrecer
	 * aprobación. El cron de reintentos solo mira `pending` y `processing`, así que esta
	 * fila queda fuera de él.
	 */
	public const STATUS_OBSERVED = 'observado';

	/**
	 * Nombre completo de la tabla de la cola (con el prefijo del sitio).
	 */
	public static function table_name(): string {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	public static function init(): void {
		add_action( 'init', array( self::class, 'create_table' ) );
		add_action( self::CRON_HOOK, array( self::class, 'process_queue' ) );

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time(), 'hourly', self::CRON_HOOK );
		}
	}

	public static function create_table(): void {
		// dbDelta es idempotente, pero evitamos correrlo en cada request.
		if ( (int) get_option( self::TABLE_VERSION_OPTION, 0 ) >= self::TABLE_VERSION ) {
			return;
		}

		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;

		// Antes de crear el índice único hay que quitar duplicados históricos; si no,
		// dbDelta no puede aplicar la restricción (issue #33). Se conserva la fila más antigua.
		$existe = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $existe === $table ) {
			self::quitar_duplicados( $table );
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( self::schema() );

		update_option( self::TABLE_VERSION_OPTION, self::TABLE_VERSION, false );
	}

	/**
	 * Borra los duplicados históricos que impiden crear el índice único.
	 *
	 * Solo corre si el índice NO existe: con el índice puesto no puede haber duplicados, así que
	 * un `DELETE` a ciegas era un borrado destructivo gratuito (publisher#84). Va por tandas para
	 * no bloquear la tabla y deja dicho cuántas filas se llevó.
	 *
	 * @param string $table Tabla de reintentos.
	 * @return void
	 */
	protected static function quitar_duplicados( string $table ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$indice = $wpdb->get_var(
			$wpdb->prepare( 'SHOW INDEX FROM ' . $table . ' WHERE Key_name = %s', 'uniq_post_channel_status' ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- el nombre de tabla es propio.
		);

		if ( null !== $indice ) {
			return;
		}

		$borradas = 0;
		$tandas   = 0;

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nombre de tabla propio.
			$tanda = (int) $wpdb->query(
				"DELETE a FROM {$table} a INNER JOIN {$table} b
				ON a.post_id = b.post_id AND a.channel = b.channel AND a.status = b.status AND a.id > b.id
				LIMIT 500"
			);

			$borradas += $tanda;
			++$tandas;
		} while ( $tanda > 0 && $tandas < 200 ); // Tope: 100.000 filas. Un bucle sin límite aquí bloquea la migración.

		if ( $borradas > 0 ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- queda en el log del sitio como rastro de la migración.
			error_log( sprintf( 'Convoca Publisher: %d duplicados retirados de %s antes de crear el índice único.', $borradas, $table ) );
		}
	}

	/**
	 * SQL de la tabla, con la clave única que impide duplicados por entrada, cuenta y estado.
	 *
	 * @return string
	 */
	public static function schema(): string {
		global $wpdb;

		$table   = $wpdb->prefix . self::TABLE;
		$charset = $wpdb->get_charset_collate();

		return "CREATE TABLE {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id BIGINT(20) UNSIGNED NOT NULL,
            channel VARCHAR(50) NOT NULL,
            payload TEXT NULL,
            error_text TEXT NULL,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            last_attempt DATETIME NULL,
            next_attempt DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uniq_post_channel_status (post_id, channel, status),
            KEY idx_next (next_attempt),
            KEY idx_status (status),
            KEY idx_post (post_id)
        ) {$charset};";
	}

	/**
	 * Intentos máximos antes de dar un fallo por definitivo.
	 */
	public static function max_attempts(): int {
		return self::MAX_ATTEMPTS;
	}

	/**
	 * ¿Hay ya un reintento pendiente para esta entrada y cuenta?
	 *
	 * @param int    $post_id Entrada.
	 * @param string $channel Cuenta.
	 * @return bool
	 */
	public static function has_pending( int $post_id, string $channel ): bool {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;

		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE post_id = %d AND channel = %s AND status = %s LIMIT 1",
				$post_id,
				$channel,
				self::STATUS_PENDING
			)
		);
	}

	/**
	 * Backoff configurable vía filtro `convoca_publisher_retry_backoff`.
	 *
	 * @return array<int, int> Horas de espera entre reintentos.
	 */
	public static function get_backoff(): array {
		/**
		 * Backoff configurable por el filtro de abajo.
		 *
		 * @var mixed $backoff
		 */
		$backoff = apply_filters( 'convoca_publisher_retry_backoff', self::DEFAULT_BACKOFF_HOURS );

		$hours = array();
		foreach ( (array) $backoff as $hour ) {
			$hour = (int) $hour;
			if ( $hour > 0 ) {
				$hours[] = $hour;
			}
		}

		return $hours !== array() ? $hours : self::DEFAULT_BACKOFF_HOURS;
	}

	/**
	 * Timestamp del siguiente intento para un intento dado.
	 *
	 * @param int      $attempt  Índice del intento (0 = primer reintento).
	 * @param int|null $from_ts  Timestamp base (por defecto `time()`).
	 * @return int
	 */
	public static function get_next_attempt_time( int $attempt, ?int $from_ts = null ): int {
		$backoff = self::get_backoff();
		$index   = max( 0, min( $attempt, count( $backoff ) - 1 ) );
		$hours   = $backoff[ $index ];
		$from    = $from_ts ?? time();

		return $from + ( $hours * HOUR_IN_SECONDS );
	}

	/**
	 * Encolar un reintento o una entrada de moderación.
	 *
	 * @param int    $post_id  ID del post.
	 * @param string $channel  ID del canal.
	 * @param string $payload  Mensaje construido para el canal.
	 * @param int    $attempt  Número de intento previo (0 = aún no reintentado).
	 * @param string $status   Estado de la entrada en cola.
	 * @return int ID de la fila insertada.
	 */
	public static function enqueue( int $post_id, string $channel, string $payload = '', int $attempt = 0, string $status = self::STATUS_PENDING ): int {
		global $wpdb;

		$tabla = $wpdb->prefix . self::TABLE;

		// Un fallo permanente se reintenta una y otra vez: si ya hay un pendiente para esta
		// entrada y cuenta, se actualiza en vez de insertar otra fila. La cola crecía sin techo
		// (696 filas duplicadas en producción, publisher#22).
		if ( self::STATUS_PENDING === $status ) {
			$existente = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$tabla} WHERE post_id = %d AND channel = %s AND status = %s LIMIT 1",
					$post_id,
					$channel,
					self::STATUS_PENDING
				)
			);

			if ( $existente > 0 ) {
				$wpdb->update(
					$tabla,
					array(
						'payload'    => $payload,
						'error_text' => '',
					),
					array( 'id' => $existente ),
					array( '%s', '%s' ),
					array( '%d' )
				);

				return $existente;
			}
		}

		$insertado = $wpdb->insert(
			$tabla,
			array(
				'post_id'      => $post_id,
				'channel'      => $channel,
				'payload'      => $payload,
				'error_text'   => '',
				'attempts'     => $attempt,
				'status'       => $status,
				'next_attempt' => gmdate( 'Y-m-d H:i:s', self::get_next_attempt_time( $attempt ) ),
			)
		);

		// La clave única decide la carrera: si otro trabajador insertó primero, se
		// actualiza esa fila en vez de crear una segunda (issue #33).
		if ( false === $insertado ) {
			$existente = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$tabla} WHERE post_id = %d AND channel = %s AND status = %s LIMIT 1",
					$post_id,
					$channel,
					$status
				)
			);

			if ( $existente > 0 ) {
				$wpdb->update(
					$tabla,
					array(
						'payload'    => $payload,
						'error_text' => '',
					),
					array( 'id' => $existente ),
					array( '%s', '%s' ),
					array( '%d' )
				);

				return $existente;
			}

			return 0;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Encolar una publicación pendiente de revisión (moderación previa).
	 *
	 * @param int    $post_id  ID del post.
	 * @param string $channel  ID del canal.
	 * @param string $payload  Mensaje construido para el canal.
	 * @return int ID de la fila insertada.
	 */
	public static function enqueue_review( int $post_id, string $channel, string $payload = '' ): int {
		return self::enqueue( $post_id, $channel, $payload, 0, self::STATUS_PENDING_REVIEW );
	}

	/**
	 * Encolar una propuesta de publicación (modo borrador).
	 *
	 * @param int    $post_id ID del post.
	 * @param string $channel ID de la cuenta.
	 * @param string $payload Mensaje final renderizado.
	 * @return int ID de la fila insertada.
	 */
	public static function enqueue_proposal( int $post_id, string $channel, string $payload = '' ): int {
		return self::enqueue( $post_id, $channel, $payload, 0, self::STATUS_PROPOSAL );
	}

	/**
	 * ¿Hay ya una propuesta para esta entrada y cuenta?
	 */
	public static function has_proposal( int $post_id, string $channel ): bool {
		return self::has_status( $post_id, $channel, self::STATUS_PROPOSAL );
	}

	/**
	 * Registrar una observación: lo que se habría publicado en una cuenta en `observar`.
	 *
	 * Idempotente por la clave única (entrada, cuenta, estado): publicar varias veces la misma
	 * entrada no multiplica filas.
	 *
	 * @param int    $post_id ID del post.
	 * @param string $channel ID de la cuenta.
	 * @param string $payload Mensaje que se habría enviado.
	 * @return int ID de la fila.
	 */
	public static function observe( int $post_id, string $channel, string $payload = '' ): int {
		if ( self::has_observed( $post_id, $channel ) ) {
			return 0;
		}

		return self::enqueue( $post_id, $channel, $payload, 0, self::STATUS_OBSERVED );
	}

	/**
	 * ¿Esta entrada ya tiene una fila de observación en esta cuenta?
	 */
	public static function has_observed( int $post_id, string $channel ): bool {
		return self::has_status( $post_id, $channel, self::STATUS_OBSERVED );
	}

	/**
	 * ¿Existe una fila de la cola con este estado para la entrada y la cuenta?
	 */
	private static function has_status( int $post_id, string $channel, string $status ): bool {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;

		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE post_id = %d AND channel = %s AND status = %s LIMIT 1",
				$post_id,
				$channel,
				$status
			)
		);
	}

	/**
	 * Propuestas pendientes de aprobación.
	 *
	 * @return array<int, object>
	 */
	public static function get_proposals(): array {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;

		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status = %s ORDER BY created_at ASC, id ASC",
				self::STATUS_PROPOSAL
			)
		);

		return is_array( $items ) ? $items : array();
	}

	/**
	 * Listar entradas pendientes de revisión.
	 *
	 * @return array<int, object>
	 */
	public static function get_review_items(): array {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;

		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status = %s ORDER BY created_at ASC, id ASC",
				self::STATUS_PENDING_REVIEW
			)
		);

		return is_array( $items ) ? $items : array();
	}

	/**
	 * Aprobar una publicación pendiente y disparar el envío al canal.
	 *
	 * @param int $id ID de la entrada en cola.
	 * @return array{success: bool, error?: string, post_id?: string}
	 */
	public static function approve( int $id ): array {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;

		/**
		 * Fila de la cola.
		 *
		 * @var object{id: int|string, post_id: int|string, channel: string, payload?: string, status?: string, created_at?: string}|null $item
		 */
		$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );

		if ( ! $item || ! in_array( (string) ( $item->status ?? '' ), array( self::STATUS_PENDING_REVIEW, self::STATUS_PROPOSAL ), true ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Entrada de moderación no encontrada.', 'convoca-publisher' ),
			);
		}

		return self::approve_item( $item, $id );
	}

	/**
	 * Enviar una fila aprobada y dejar rastro.
	 *
	 * @param object{post_id: int|string, channel: string, payload?: string} $item Fila.
	 * @param int                                                           $id   Id de la fila.
	 * @return array{success: bool, error?: string, post_id?: string}
	 */
	private static function approve_item( object $item, int $id ): array {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;

		$post    = get_post( (int) $item->post_id );
		$channel = convoca_publisher()->get_channel( (string) $item->channel );

		if ( ! $post || ! $channel ) {
			$wpdb->delete( $table, array( 'id' => $id ) );
			delete_post_meta( (int) $item->post_id, '_convoca_publisher_moderation' );

			return array(
				'success' => false,
				'error'   => __( 'Post o canal no disponibles.', 'convoca-publisher' ),
			);
		}

		$message = (string) ( $item->payload ?? '' );
		$check   = Preflight::validate( (int) $item->post_id, (string) $item->channel );

		if ( ! $check['ok'] ) {
			return array(
				'success' => false,
				'error'   => implode( ' ', $check['blockers'] ),
			);
		}

		$image = (string) wp_get_attachment_image_url( (int) get_post_thumbnail_id( (int) $item->post_id ), 'full' );
		Publisher::preparar_alt( $channel, (int) $item->post_id );
		$result = $channel->publish( (int) $item->post_id, $message, (string) get_permalink( $post ), $image );

		$wpdb->delete( $table, array( 'id' => $id ) );
		delete_post_meta( (int) $item->post_id, '_convoca_publisher_moderation' );
		self::log_approval( $item, $result );

		if ( ! empty( $result['success'] ) ) {
			Publisher::mark_sent( (int) $item->post_id, (string) $item->channel, (string) ( $result['post_id'] ?? '' ) );
		}

		if ( empty( $result['success'] ) ) {
			self::enqueue( (int) $item->post_id, (string) $item->channel, $message, 0 );
		}

		return $result;
	}

	/**
	 * Dejar constancia en el historial de una propuesta aprobada.
	 *
	 * @param object{post_id: int|string, channel: string} $item   Fila de la cola.
	 * @param array<string, mixed>                        $result Respuesta del canal.
	 */
	private static function log_approval( object $item, array $result ): void {
		$publicador = Publisher::instance();

		if ( ! $publicador ) {
			return;
		}

		$publicador->log_publish(
			array(
				'post_id'     => (int) $item->post_id,
				'title'       => (string) get_the_title( (int) $item->post_id ),
				'channel'     => (string) $item->channel,
				'success'     => ! empty( $result['success'] ),
				'time'        => current_time( 'mysql' ),
				'post_id_red' => (string) ( $result['post_id'] ?? '' ),
				'permalink'   => (string) get_permalink( (int) $item->post_id ),
				'response'    => trim( (string) ( $result['post_id'] ?? $result['error'] ?? '' ) . ( '' !== (string) ( $result['notice'] ?? '' ) ? ' — ' . (string) ( $result['notice'] ?? '' ) : '' ) ),
			)
		);
	}

	/**
	 * Rechazar una publicación pendiente y marcarla en el historial.
	 *
	 * @param int $id ID de la entrada en cola.
	 * @return bool
	 */
	public static function reject( int $id ): bool {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;

		/**
		 * Fila de la cola.
		 *
		 * @var object{post_id: int|string, channel: string}|null $item
		 */
		$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
		if ( ! $item ) {
			return false;
		}

		$wpdb->delete( $table, array( 'id' => $id ) );
		delete_post_meta( (int) $item->post_id, '_convoca_publisher_moderation' );

		self::log_rejection( (int) $item->post_id, (string) $item->channel );

		return true;
	}

	/**
	 * Deja constancia de un envío de la cola que sí salió.
	 *
	 * Hasta ahora la rama de éxito borraba la fila y nada más: la cuenta se quedaba sin su
	 * marca de enviada y sin fila en el historial, así que el siguiente pase del publicador
	 * (o el cron horario) la volvía a publicar. Ahora queda igual que un envío a la primera
	 * (publisher#129).
	 *
	 * @param object{post_id: int|string, channel: string} $item   Fila de la cola.
	 * @param array<string, mixed>                         $result Respuesta ya redactada del canal.
	 */
	private static function registrar_exito( object $item, array $result ): void {
		$post_id    = (int) $item->post_id;
		$channel_id = (string) $item->channel;

		Publisher::mark_sent( $post_id, $channel_id, (string) ( $result['post_id'] ?? '' ) );

		$publicador = Publisher::instance();

		if ( $publicador ) {
			$publicador->log_publish(
				array(
					'post_id'   => $post_id,
					'title'     => (string) get_the_title( $post_id ),
					'channel'   => $channel_id,
					'permalink' => (string) get_permalink( $post_id ),
					'success'   => true,
					'time'      => current_time( 'mysql' ),
					'response'  => trim(
						(string) ( $result['post_id'] ?? '' )
						. ( '' !== (string) ( $result['notice'] ?? '' ) ? ' — ' . (string) ( $result['notice'] ?? '' ) : '' )
					),
				)
			);
		}

		$resultados = get_post_meta( $post_id, '_convoca_publisher_publish_results', true );
		$resultados = is_array( $resultados ) ? $resultados : array();

		$resultados[ $channel_id ] = $result;

		update_post_meta( $post_id, '_convoca_publisher_publish_results', $resultados );
		update_post_meta( $post_id, '_convoca_publisher_published', true );
	}

	/**
	 * Reclama una fila de la cola para este proceso.
	 *
	 * Primero el paso normal (`pending` → `processing`); si no entra y la fila quedó atrás
	 * (proceso muerto a mitad), se reclama también como `processing`. El WHERE por estado es
	 * atómico: de dos procesos, solo uno pasa (publisher#78 y #79).
	 *
	 * @param string $table           Tabla de reintentos.
	 * @param object{id: int|string, last_attempt: string|null} $item Fila del SELECT.
	 * @param string $limite_huerfano Marca por debajo de la cual la fila es huérfana.
	 * @return bool
	 */
	private static function reclamar( string $table, object $item, string $limite_huerfano ): bool {
		global $wpdb;

		// UTC, igual que `next_attempt` y el límite de huérfanos: mezclar `current_time()` (local)
		// con `gmdate()` (UTC) hacía que en Madrid un claim recién tomado pareciera de hace dos
		// horas y otro proceso se lo llevara en paralelo (publisher#87).
		$cambio = array(
			'status'       => self::STATUS_PROCESSING,
			'last_attempt' => gmdate( 'Y-m-d H:i:s' ),
		);

		$claimed = $wpdb->update(
			$table,
			$cambio,
			array(
				'id'     => $item->id,
				'status' => self::STATUS_PENDING,
			)
		);

		if ( 0 === (int) $claimed && (string) $item->last_attempt < $limite_huerfano ) {
			$claimed = $wpdb->update(
				$table,
				$cambio,
				array(
					'id'     => $item->id,
					'status' => self::STATUS_PROCESSING,
				)
			);
		}

		return false !== $claimed && 0 !== (int) $claimed;
	}

	/**
	 * Procesar reintentos debidos (next_attempt <= now).
	 */
	public static function process_queue(): void {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;

		// Todo en UTC: `last_attempt`, `next_attempt` y este límite. Antes el límite llevaba el
		// desfase del sitio sumado y las otras dos columnas no, así que «más de 2 h» podía ser
		// cierto a los 10 minutos (publisher#87).
		$ahora_utc       = gmdate( 'Y-m-d H:i:s' );
		$limite_huerfano = gmdate( 'Y-m-d H:i:s', time() - 2 * HOUR_IN_SECONDS );

		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table}
                 WHERE (status = %s OR (status = %s AND last_attempt < %s))
                   AND next_attempt <= %s
                 ORDER BY next_attempt ASC LIMIT 20",
				self::STATUS_PENDING,
				self::STATUS_PROCESSING,
				$limite_huerfano,
				$ahora_utc
			)
		);

		if ( ! is_array( $items ) ) {
			return;
		}

		foreach ( $items as $item ) {
			// Claim atómico: transicionar pending -> processing solo si nadie
			// más lo reclamó (evita doble publicación si dos crons se solapan).
			if ( ! self::reclamar( $table, $item, $limite_huerfano ) ) {
				// Otro proceso ya lo reclamó (o cambió de estado): saltar.
				continue;
			}

			// Si la marca de enviada ya está puesta, la publicación salió antes de morir el
			// proceso: la fila se descarta y no se vuelve a publicar.
			$marcas = Publisher::sent_map( (int) $item->post_id );

			if ( isset( $marcas[ (string) $item->channel ] ) ) {
				$wpdb->delete( $table, array( 'id' => $item->id ) );
				continue;
			}

			$post    = get_post( (int) $item->post_id );
			$channel = convoca_publisher()->get_channel( (string) $item->channel );

			if ( ! $post || $post->post_status !== 'publish' || ! $channel ) {
				// Post eliminado, no publicado o canal desaparecido: descartar.
				$wpdb->delete( $table, array( 'id' => $item->id ) );
				continue;
			}

			$url     = get_permalink( $post );
			$message = (string) ( $item->payload ?? '' );
			$image   = (string) wp_get_attachment_image_url( (int) get_post_thumbnail_id( (int) $item->post_id ), 'full' );
			Publisher::preparar_alt( $channel, (int) $item->post_id );
			$result = $channel->publish( (int) $item->post_id, $message, $url, $image );

			if ( ! empty( $result['success'] ) ) {
				$wpdb->delete( $table, array( 'id' => $item->id ) );
				self::registrar_exito( $item, Publisher::redactar_resultado( $result ) );
				continue;
			}

			$attempt = (int) $item->attempts + 1;
			$error   = (string) ( $result['error'] ?? $item->error_text ?? '' );

			if ( $attempt >= self::MAX_ATTEMPTS ) {
				// Agotados los reintentos: fallo definitivo + notificación.
				$wpdb->update(
					$table,
					array(
						'status'       => self::STATUS_FAILED,
						'attempts'     => $attempt,
						'error_text'   => $error,
						'last_attempt' => gmdate( 'Y-m-d H:i:s' ),
						'next_attempt' => null,
					),
					array( 'id' => $item->id )
				);

				self::notify_failed( $item, $error );
				continue;
			}

			$wpdb->update(
				$table,
				array(
					'attempts'     => $attempt,
					'error_text'   => $error,
					'status'       => self::STATUS_PENDING,
					'last_attempt' => gmdate( 'Y-m-d H:i:s' ),
					'next_attempt' => gmdate( 'Y-m-d H:i:s', self::get_next_attempt_time( $attempt ) ),
				),
				array( 'id' => $item->id )
			);
		}
	}

	/**
	 * Notificar al administrador un fallo definitivo de reintentos.
	 *
	 * @param object{post_id: int|string, channel: string} $item Fila de la cola.
	 * @param string $error Último error registrado.
	 */
	private static function notify_failed( object $item, string $error ): void {
		// Hook para integraciones (email, Slack, etc.).
		do_action( 'convoca_publisher_retry_failed', $item );

		if ( ! apply_filters( 'convoca_publisher_retry_failed_notify_email', true, $item ) ) {
			return;
		}

		$admin_email = get_option( 'admin_email' );
		if ( ! $admin_email ) {
			return;
		}

		$post       = get_post( (int) $item->post_id );
		$post_title = $post ? $post->post_title : '';

		$subject = sprintf(
			/* translators: %s: nombre del canal */
			__( '[Convoca Publisher] Fallo definitivo al publicar en %s', 'convoca-publisher' ),
			(string) $item->channel
		);

		$body = sprintf(
			/* translators: 1: título del post, 2: id del post, 3: canal, 4: error */
			__( "No se pudo publicar «%1\$s» (ID %2\$d) en %3\$s tras 5 intentos.\n\nÚltimo error: %4\$s", 'convoca-publisher' ),
			(string) $post_title,
			(int) $item->post_id,
			(string) $item->channel,
			$error
		);

		// Sale con la identidad de Convoca. Sin copia: el destinatario ya es la asociación.
		\Convoca\Core\Mailer::send(
			(string) $admin_email,
			$subject,
			$body,
			array(
				'plugin'   => 'convoca-publisher',
				'template' => 'fallo_publicacion_admin',
				'copy'     => false,
			)
		);
	}

	/**
	 * Registrar un rechazo en el historial de publicaciones.
	 */
	private static function log_rejection( int $post_id, string $channel ): void {
		$post = get_post( $post_id );

		// Por la puerta del historial, no escribiendo la opción a mano: aquí faltaba el cerrojo y el
		// tope estaba escrito a ciegas en dos sitios. Un rechazo y un envío a la vez se pisaban y una
		// de las dos entradas desaparecía (publisher#57).
		Historial::anadir(
			array(
				'post_id'  => $post_id,
				'title'    => $post ? $post->post_title : '',
				'channel'  => $channel,
				'success'  => false,
				'time'     => current_time( 'mysql' ),
				'response' => __( 'Rechazado por moderación.', 'convoca-publisher' ),
			)
		);
	}

	/**
	 * Envios por estado: pendientes, en revision y fallidos.
	 *
	 * @return array{pending: int, pending_review: int, failed: int}
	 */
	public static function get_queue_stats(): array {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;

		return array(
			'pending'        => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", self::STATUS_PENDING ) ),
			'pending_review' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", self::STATUS_PENDING_REVIEW ) ),
			'proposal'       => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", self::STATUS_PROPOSAL ) ),
			'failed'         => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", self::STATUS_FAILED ) ),
		);
	}
}
