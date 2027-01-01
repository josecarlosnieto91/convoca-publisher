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

class Metabox {

	public static function init(): void {
		add_action( 'add_meta_boxes', array( self::class, 'register' ) );
		add_action( 'save_post', array( self::class, 'save' ) );
		add_action( 'wp_ajax_convoca_publisher_share', array( self::class, 'ajax_share' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Lo que necesita el editor: su JS y los datos para actualizar la vista previa.
	 */
	public static function enqueue( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$post = get_post();
		if ( ! $post ) {
			return;
		}

		wp_enqueue_script(
			'convoca-publisher-metabox',
			CONVOCA_PUBLISHER_PLUGIN_URL . 'assets/js/metabox.js',
			array(),
			CONVOCA_PUBLISHER_VERSION,
			true
		);

		$reglas = array();

		foreach ( Plugin::accounts() as $cuenta ) {
			$reglas[ $cuenta->get_channel_id() ] = Platform_Rules::rules( $cuenta->get_channel_id() );
		}

		wp_localize_script(
			'convoca-publisher-metabox',
			'convocaPublisherMessage',
			array(
				'redes'     => $reglas,
				'valores'   => array(
					'title'          => $post->post_title,
					// Sin `get_the_excerpt`: en el editor no estamos en el bucle y esa función aplica
					// los filtros de excerpt de todo el sitio (publisher#76).
					'excerpt'        => Publisher::extracto( $post ),
					'url'            => (string) get_permalink( $post ),
					'permalink'      => (string) get_permalink( $post ),
					'hashtags'       => '',
					'date'           => get_the_date( '', $post ),
					'author'         => get_the_author_meta( 'display_name', (int) $post->post_author ),
					'featured_image' => '',
				),
				'compartir' => array(
					'ajax'  => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( 'convoca_publisher_share' ),
					'texto' => __( 'Compartido. Recargando para ver el resultado…', 'convoca-publisher' ),
				),
				'textos'    => array(
					/* translators: %d: caracteres de más */
					'recorta' => __( 'No cabe: se recortarán %d caracteres al enviar.', 'convoca-publisher' ),
				),
			)
		);
	}

	/**
	 * Tipos de contenido que llevan el metabox.
	 *
	 * @return string[]
	 */
	public static function tipos_con_metabox(): array {
		/**
		 * Tipos con metabox del publicador.
		 *
		 * @param string[] $tipos Tipos de contenido.
		 */
		return (array) apply_filters( 'convoca_publisher_metabox_post_types', array( 'post' ) );
	}

	public static function register(): void {
		foreach ( self::tipos_con_metabox() as $tipo ) {
			add_meta_box(
				'convoca-publisher',
				esc_html__( 'Publicar en RRSS', 'convoca-publisher' ),
				array( self::class, 'render' ),
				$tipo,
				'side',
				'high'
			);
		}
	}

	public static function render( \WP_Post $post ): void {
		wp_nonce_field( 'convoca_publisher_metabox', 'convoca_publisher_metabox_nonce' );

		$results  = get_post_meta( $post->ID, '_convoca_publisher_publish_results', true ) ?: array();
		$enviadas = Publisher::sent_map( $post->ID );
		$disabled = get_post_meta( $post->ID, '_convoca_publisher_disabled_channels', true ) ?: array();
		$channels = convoca_publisher()->get_channels();

		echo '<div class="cp-meta">';

		if ( ! empty( $enviadas ) ) {
			echo '<p class="cp-meta__ok"><strong>✅ ' . esc_html__( 'Publicado en redes', 'convoca-publisher' ) . '</strong></p>';
			foreach ( $enviadas as $channel_id => $marca ) {
				$nombre = isset( $channels[ $channel_id ] ) ? $channels[ $channel_id ]->get_name() : (string) $channel_id;
				echo '<p class="cp-meta__row">✅ <strong>' . esc_html( $nombre ) . '</strong>: ';
				echo '<span class="cp-meta__ok">' . esc_html( (string) ( $marca['time'] ?? 'OK' ) ) . '</span></p>';
			}
			if ( ! empty( $results['_warnings'] ) ) {
				foreach ( $results['_warnings'] as $w ) {
					echo '<p class="cp-meta__warn">⚠️ ' . esc_html( $w ) . '</p>';
				}
			}
		}

		// Lo que falló de verdad se sigue viendo: un error no se tapa porque otra cuenta saliera.
		foreach ( $results as $channel_id => $result ) {
			if ( '_warnings' === $channel_id || ! empty( $result['success'] ) || ! empty( $result['skipped'] ) ) {
				continue;
			}
			$nombre = isset( $channels[ $channel_id ] ) ? $channels[ $channel_id ]->get_name() : (string) $channel_id;
			if ( ! empty( $result['observed'] ) ) {
				echo '<p class="cp-meta__row">👁 <strong>' . esc_html( $nombre ) . '</strong>: ';
				echo esc_html__( 'Observado (registrado, no enviado)', 'convoca-publisher' ) . '</p>';
				continue;
			}
			echo '<p class="cp-meta__row">❌ <strong>' . esc_html( $nombre ) . '</strong>: ';
			echo '<span class="cp-meta__fail">' . esc_html( (string) ( $result['error'] ?? __( 'Error', 'convoca-publisher' ) ) ) . '</span></p>';
		}

		// Qué va a pasar con las cuentas que aún no tienen la entrada.
		$por_hacer = array();
		foreach ( $channels as $id => $cuenta ) {
			$id = (string) $id;
			if ( isset( $enviadas[ $id ] ) || in_array( $id, $disabled, true ) ) {
				continue;
			}
			$por_hacer[ Policy::policy_for( $id ) ][] = $cuenta->get_name();
		}

		if ( isset( $por_hacer[ Policy::AUTO ] ) ) {
			echo '<p>' . esc_html__( 'Se enviará al guardar:', 'convoca-publisher' ) . ' ' . esc_html( implode( ', ', $por_hacer[ Policy::AUTO ] ) ) . '</p>';
		}
		if ( isset( $por_hacer[ Policy::REVIEW ] ) ) {
			echo '<p>' . esc_html__( 'Quedará propuesta para revisar:', 'convoca-publisher' ) . ' ' . esc_html( implode( ', ', $por_hacer[ Policy::REVIEW ] ) ) . '</p>';
		}
		if ( isset( $por_hacer[ Policy::OBSERVE ] ) ) {
			echo '<p>' . esc_html__( 'Se observará sin publicar:', 'convoca-publisher' ) . ' ' . esc_html( implode( ', ', $por_hacer[ Policy::OBSERVE ] ) ) . '</p>';
		}
		if ( isset( $por_hacer[ Policy::MANUAL ] ) ) {
			echo '<p>' . esc_html__( 'Solo a mano (Compartir ahora):', 'convoca-publisher' ) . ' ' . esc_html( implode( ', ', $por_hacer[ Policy::MANUAL ] ) ) . '</p>';
		}

		$nota = (string) get_post_meta( $post->ID, '_convoca_publisher_proposal_note', true );
		if ( '' !== $nota ) {
			echo '<p class="cp-meta__warn">⚠️ ' . esc_html( $nota ) . '</p>';
		}

		if ( ! empty( $channels ) ) {
			echo '<hr><p><strong>' . esc_html__( 'Canales:', 'convoca-publisher' ) . '</strong></p>';
			foreach ( $channels as $id => $ch ) {
				$checked = in_array( $id, $disabled, true ) ? '' : 'checked';
				echo '<label class="cp-meta__check">';
				echo '<input type="checkbox" name="convoca_publisher_channels[' . esc_attr( $id ) . ']" value="1" ' . esc_attr( $checked ) . '> ';
				echo esc_html( $ch->get_name() );
				echo '</label>';
			}
		}

		// Programar publicación
		$schedule_ts  = (int) get_post_meta( $post->ID, '_convoca_publisher_schedule_time', true );
		$schedule_val = $schedule_ts ? wp_date( 'Y-m-d\TH:i', $schedule_ts ) : '';
		echo '<hr><p><strong>' . esc_html__( 'Programar publicación:', 'convoca-publisher' ) . '</strong></p>';
		echo '<label class="cp-meta__label" for="convoca_publisher_schedule_time">' . esc_html__( 'Fecha y hora de publicación', 'convoca-publisher' ) . '</label>';
		echo '<input type="datetime-local" id="convoca_publisher_schedule_time" name="convoca_publisher_schedule_time" value="' . esc_attr( (string) $schedule_val ) . '" class="cp-meta__input">';
		echo '<p class="description cp-meta__help">' . esc_html__( 'Déjalo vacío para publicar al guardar el post.', 'convoca-publisher' ) . '</p>';

		self::render_message( $post );

		echo '</div>';
	}

	/**
	 * El mensaje propio de esta entrada, y cómo queda en cada cuenta.
	 *
	 * La vista previa no es una aproximación: es el mensaje que se va a enviar (el mismo
	 * camino que usa el publicador), con el recuento que hace la red.
	 */
	private static function render_message( \WP_Post $post ): void {
		$propio  = (string) get_post_meta( $post->ID, Publisher::MESSAGE_META, true );
		$cuentas = convoca_publisher()->get_channels();

		echo '<hr><p><strong>' . esc_html__( 'Mensaje de esta entrada', 'convoca-publisher' ) . '</strong></p>';
		self::campo_mensaje( $propio );

		if ( array() === $cuentas ) {
			echo '<p class="description">' . esc_html__( 'Todavía no hay ninguna cuenta configurada.', 'convoca-publisher' ) . '</p>';

			return;
		}

		$publicador = Publisher::instance();

		foreach ( $cuentas as $id => $cuenta ) {
			self::cuenta_previa( $post, (string) $id, $cuenta, $publicador );
		}
	}

	/**
	 * Campo del mensaje propio de la entrada, con su etiqueta accesible (publisher#137).
	 *
	 * @param string $propio Mensaje guardado.
	 */
	private static function campo_mensaje( string $propio ): void {
		echo '<label class="screen-reader-text" for="convoca-publisher-message">' . esc_html__( 'Mensaje de esta entrada', 'convoca-publisher' ) . '</label>';
		echo '<textarea id="convoca-publisher-message" name="convoca_publisher_message" rows="4" class="widefat" placeholder="' . esc_attr__( '{title} — {url}', 'convoca-publisher' ) . '">' . esc_textarea( $propio ) . '</textarea>';
		echo '<p class="description cp-meta__help">' . esc_html__( 'Vacío = la plantilla de la cuenta. Puedes usar {title}, {excerpt}, {url}, {hashtags}, {date}, {author}.', 'convoca-publisher' ) . '</p>';
	}

	/**
	 * Vista previa y recuento de una cuenta: el mensaje que se enviaría de verdad.
	 *
	 * @param \WP_Post                             $post       Entrada.
	 * @param string                               $id         Id de la cuenta.
	 * @param Channel_Profile|Channels\ChannelInterface $cuenta     Cuenta.
	 * @param Publisher|null                       $publicador Publicador, o null si no está disponible.
	 */
	private static function cuenta_previa( \WP_Post $post, string $id, Channel_Profile|Channels\ChannelInterface $cuenta, ?Publisher $publicador ): void {
		$red          = $cuenta instanceof Channel_Profile ? $cuenta->get_channel_id() : $cuenta->get_id();
		$mensaje      = $publicador ? $publicador->preview_message( $post->ID, $id ) : '';
		$cuenta_chars = Platform_Rules::count( $red, $mensaje );
		$limite       = Platform_Rules::limit( $red );
		$clase        = $cuenta_chars > $limite ? 'cp-contador cp-contador--pasado' : ( $cuenta_chars > (int) ( $limite * 0.9 ) ? 'cp-contador cp-contador--justo' : 'cp-contador' );
		?>
		<div class="cp-cuenta" data-cp-resumen data-cp-red="<?php echo esc_attr( $red ); ?>" data-cp-plantilla="<?php echo esc_attr( $mensaje ); ?>">
			<p class="cp-cuenta__nombre">
				<strong><?php echo esc_html( $cuenta->get_name() ); ?></strong>
				<span class="cp-cuenta__red"><?php echo esc_html( $red ); ?></span>
				<span class="<?php echo esc_attr( $clase ); ?>" data-cp-contador><?php echo esc_html( $cuenta_chars . ' / ' . $limite ); ?></span>
			</p>
			<p class="cp-previa" data-cp-previa><?php echo esc_html( $mensaje ); ?></p>
			<p class="cp-aviso" data-cp-aviso hidden></p>
			<?php self::bloqueos_y_avisos( (int) $post->ID, $id ); ?>
			<?php if ( 'publish' === $post->post_status ) : ?>
			<p>
				<button type="button" class="button button-small cp-compartir" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>" data-cuenta="<?php echo esc_attr( $id ); ?>">
					<?php echo esc_html__( 'Compartir ahora en esta cuenta', 'convoca-publisher' ); ?>
				</button>
			</p>
			<?php else : ?>
			<p class="description"><?php echo esc_html__( 'Se podrá compartir a mano cuando la entrada esté publicada.', 'convoca-publisher' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Lo que impediría (bloqueos) o avisaría (avisos) la comprobación previa de esta cuenta.
	 *
	 * @param int    $post_id Entrada.
	 * @param string $id      Id de la cuenta.
	 */
	private static function bloqueos_y_avisos( int $post_id, string $id ): void {
		$cp_check = Preflight::validate( $post_id, $id, false );

		foreach ( $cp_check['blockers'] as $cp_bloqueo ) {
			echo '<p class="cp-meta__fail">⛔ ' . esc_html( $cp_bloqueo ) . '</p>';
		}

		foreach ( $cp_check['warnings'] as $cp_aviso ) {
			echo '<p class="cp-meta__warn">⚠️ ' . esc_html( $cp_aviso ) . '</p>';
		}
	}

	/**
	 * Convierte la hora de un `datetime-local` a marca de tiempo, en la zona del sitio.
	 *
	 * @param string $valor Valor del campo (`Y-m-d\TH:i`, o con segundos si el navegador los manda).
	 * @return int Marca de tiempo, o 0 si no se entiende.
	 */
	private static function hora_local_a_timestamp( string $valor ): int {
		foreach ( array( 'Y-m-d\TH:i', 'Y-m-d\TH:i:s' ) as $formato ) {
			$fecha = \DateTimeImmutable::createFromFormat( $formato, $valor, wp_timezone() );

			if ( false !== $fecha ) {
				return $fecha->getTimestamp();
			}
		}

		return 0;
	}

	/**
	 * ¿Toca guardar los canales de esta entrada?
	 *
	 * Autoguardado, revisión, tipo sin metabox, nonce y permiso. Vive aparte para que `save()`
	 * quede en una sola rama (publisher#67).
	 *
	 * @param int $post_id Entrada.
	 * @return bool
	 */
	private static function debe_guardar( int $post_id ): bool {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return false;
		}

		// Una revisión no es la entrada: guardar ahí los canales crea metas huérfanas.
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return false;
		}

		// El gancho corre para todo lo que se guarda: sin este filtro, un adjunto con el nonce en
		// el POST se llevaba metas del plugin.
		if ( ! in_array( get_post_type( $post_id ), self::tipos_con_metabox(), true ) ) {
			return false;
		}

		// `convoca_publisher_channels` se recorre como array: si llega una cadena, el `isset()` de
		// dentro da resultados sin sentido.
		if ( isset( $_POST['convoca_publisher_channels'] ) && ! is_array( $_POST['convoca_publisher_channels'] ) ) {
			unset( $_POST['convoca_publisher_channels'] );
		}

		if ( ! isset( $_POST['convoca_publisher_metabox_nonce'] ) ) {
			return false;
		}

		$nonce = sanitize_text_field( wp_unslash( (string) $_POST['convoca_publisher_metabox_nonce'] ) );

		if ( ! wp_verify_nonce( $nonce, 'convoca_publisher_metabox' ) ) {
			return false;
		}

		return current_user_can( 'edit_post', $post_id );
	}

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce y permiso se validan en debe_guardar().
	public static function save( int $post_id ): void {
		if ( ! self::debe_guardar( $post_id ) ) {
			return;
		}

		$disabled = array();
		$channels = convoca_publisher()->get_channels();
		foreach ( array_keys( $channels ) as $id ) {
			if ( ! isset( $_POST['convoca_publisher_channels'][ $id ] ) ) {
				$disabled[] = $id;
			}
		}
		update_post_meta( $post_id, '_convoca_publisher_disabled_channels', $disabled );

		// Mensaje propio de esta entrada (vacío = la plantilla de la cuenta).
		$mensaje = isset( $_POST['convoca_publisher_message'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['convoca_publisher_message'] ) ) : '';
		if ( '' !== trim( $mensaje ) ) {
			update_post_meta( $post_id, Publisher::MESSAGE_META, $mensaje );
		} else {
			delete_post_meta( $post_id, Publisher::MESSAGE_META );
		}

		// Guardar programación
		$schedule_raw = sanitize_text_field( wp_unslash( $_POST['convoca_publisher_schedule_time'] ?? '' ) );
		if ( $schedule_raw ) {
			// El campo es `datetime-local`: la hora está en la zona del SITIO, y `strtotime` la
			// leía en la del servidor (UTC), así que en Madrid se programaba dos horas antes
			// (publisher#66).
			$schedule_ts = self::hora_local_a_timestamp( $schedule_raw );

			if ( $schedule_ts > time() ) {
				update_post_meta( $post_id, '_convoca_publisher_schedule_time', $schedule_ts );
			}
		} else {
			delete_post_meta( $post_id, '_convoca_publisher_schedule_time' );
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	/**
	 * Compartir en una cuenta concreta (el botón de cada tarjeta del editor).
	 */
	public static function ajax_share(): void {
		check_ajax_referer( 'convoca_publisher_share', '_wpnonce' );

		$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
		$cuenta  = isset( $_POST['cuenta'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['cuenta'] ) ) : '';

		// Compartir publica en una red: la capacidad es la de publicar, no la de editar (publisher#69).
		if ( $post_id <= 0 || '' === $cuenta ) {
			wp_send_json_error( array( 'message' => __( 'No se pudo compartir.', 'convoca-publisher' ) ), 403 );
		}

		// Y se comprueba ANTES del efecto: antes el nonce valía como permiso y la cuenta no se
		// validaba contra las del plugin.
		if ( ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( 'publish_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'No tienes permisos para publicar.', 'convoca-publisher' ) ), 403 );
		}

		$post = get_post( $post_id );

		if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			wp_send_json_error( array( 'message' => __( 'Solo se puede compartir una entrada publicada.', 'convoca-publisher' ) ), 403 );
		}

		if ( ! in_array( $cuenta, array_map( 'strval', array_keys( convoca_publisher()->get_channels() ) ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Esa cuenta no existe.', 'convoca-publisher' ) ), 404 );
		}

		$publicador = Publisher::instance();
		if ( ! $publicador ) {
			wp_send_json_error( array( 'message' => __( 'El publicador no está disponible.', 'convoca-publisher' ) ), 500 );
		}

		$enviadas = Publisher::sent_map( $post_id );

		if ( isset( $enviadas[ $cuenta ] ) ) {
			wp_send_json(
				array(
					'success'  => true,
					'cuenta'   => $cuenta,
					'message'  => __( 'Ya se había compartido en esta cuenta.', 'convoca-publisher' ),
					'warnings' => array(),
				)
			);
		}

		$resultado = $publicador->publish_to_accounts( $post_id, array( $cuenta ), true, false );
		$envio     = $resultado[ $cuenta ] ?? array();

		self::responder_envio( $cuenta, $envio );
	}

	/**
	 * Respuesta JSON del envío a una cuenta: resultado, mensaje y avisos.
	 *
	 * @param string               $cuenta Cuenta de destino.
	 * @param array<string, mixed> $envio  Resultado de esa cuenta.
	 */
	private static function responder_envio( string $cuenta, array $envio ): void {
		$ok = ! empty( $envio['success'] );

		wp_send_json(
			array(
				'success'  => $ok,
				'cuenta'   => $cuenta,
				'message'  => $ok
					? __( 'Compartido. Recargando para ver el resultado…', 'convoca-publisher' )
					: esc_html( (string) ( $envio['error'] ?? __( 'No se pudo compartir.', 'convoca-publisher' ) ) ),
				'warnings' => array_merge( (array) ( $envio['warnings'] ?? array() ), isset( $envio['trimmed'] ) ? array( __( 'Se recortó para que cupiera en esa red.', 'convoca-publisher' ) ) : array() ),
			)
		);
	}
}
