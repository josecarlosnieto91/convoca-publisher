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

class Admin {

	/**
	 * Grupo de opciones de las plantillas.
	 *
	 * Las plantillas van en su propio grupo porque `options.php` actualiza **todo** lo
	 * registrado en el grupo que trae el formulario, poniendo vacío lo que no viaja en ese
	 * POST: guardar una plantilla apagaba el límite diario, el espaciado, los avisos y la
	 * política por cuenta (publisher#135).
	 */
	public const GRUPO_PLANTILLAS = 'convoca_publisher_templates';

	/**
	 * Grupo de la pestaña Probar (solo el canal de pruebas).
	 */
	public const GRUPO_PRUEBA = 'convoca_publisher_admin_test';

	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu_page' ) );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( self::class, 'aviso_redes_pro' ) );
		// «Limpiar historial» y «Reintentar» (página de registro) van por POST a admin-post.php.
		// Estas dos acciones borran y reenvían: van por POST a `admin-post.php`, no por un enlace
		// GET (auditoría 2026-12, publisher#96).
		add_action( 'admin_post_convoca_publisher_delete_log', array( self::class, 'handle_delete_log' ) );
		add_action( 'admin_post_convoca_publisher_retry_log', array( self::class, 'handle_retry_log' ) );
		add_action( 'admin_post_convoca_publisher_verify_channel', array( self::class, 'handle_verify_channel' ) );
		add_action( 'admin_post_convoca_publisher_save_account', array( self::class, 'handle_save_account' ) );
		add_action( 'admin_post_convoca_publisher_delete_account', array( self::class, 'handle_delete_account' ) );
		add_action( 'admin_post_convoca_publisher_queue_reschedule', array( self::class, 'handle_queue_reschedule' ) );
		add_action( 'admin_post_convoca_publisher_queue_cancel', array( self::class, 'handle_queue_cancel' ) );
		add_action( 'admin_post_convoca_publisher_queue_spacing', array( self::class, 'handle_queue_spacing' ) );
		add_action( 'admin_post_convoca_publisher_queue_send_stuck', array( self::class, 'handle_queue_send_stuck' ) );
		add_action( 'admin_post_convoca_publisher_share_now', array( self::class, 'handle_share_now' ) );
		add_filter( 'post_row_actions', array( self::class, 'row_action' ), 10, 2 );
		add_action( 'admin_notices', array( self::class, 'shared_notice' ) );
		add_action( 'admin_post_convoca_publisher_approve_review', array( self::class, 'handle_approve_review' ) );
		add_action( 'admin_post_convoca_publisher_reject_review', array( self::class, 'handle_reject_review' ) );
	}

	public static function add_menu_page(): void {
		add_menu_page(
			esc_html__( 'Convoca Publisher', 'convoca-publisher' ),
			esc_html__( 'Convoca Publisher', 'convoca-publisher' ),
			'manage_options',
			'convoca-publisher',
			array( self::class, 'render_page' ),
			'dashicons-share',
			80
		);

		// Decisión de publisher#151: el menú sigue siendo de primer nivel. El plugin se instala
		// y funciona sin convoca-core (no hay menú «Convoca» donde colgarlo), y cambiar de padre
		// movería la página de sitio en las instalaciones con núcleo. Lo que sí se quita es la
		// entrada duplicada: WordPress crea un primer submenú con el mismo nombre que el menú;
		// se sustituye por «Canales», que es lo que abre.
		add_submenu_page(
			'convoca-publisher',
			esc_html__( 'Convoca Publisher', 'convoca-publisher' ),
			esc_html__( 'Canales', 'convoca-publisher' ),
			'manage_options',
			'convoca-publisher',
			array( self::class, 'render_page' )
		);

		add_submenu_page(
			'convoca-publisher',
			esc_html__( 'Historial', 'convoca-publisher' ),
			esc_html__( 'Historial', 'convoca-publisher' ),
			'manage_options',
			'convoca-publisher-log',
			array( self::class, 'render_log_page' )
		);

		add_submenu_page(
			'convoca-publisher',
			esc_html__( 'Acerca de', 'convoca-publisher' ),
			esc_html__( 'Acerca de', 'convoca-publisher' ),
			'manage_options',
			'convoca-publisher-about',
			array( self::class, 'render_about_page' )
		);
	}

	public static function register_settings(): void {
		// Las plantillas de red se registran siempre, haya cuenta o no (y sin licencia): son
		// las opciones `convoca_publisher_<red>_template` que lee el publicador. Antes solo
		// se registraban las de las redes con cuenta, así que escribir en LinkedIn o X sin
		// tener cuenta de esa red se descartaba al guardar (publisher#135).
		foreach ( array_keys( Publisher::factory_templates() ) as $red ) {
			self::registrar_plantilla( 'convoca_publisher_' . $red . '_template' );
		}

		$channels = convoca_publisher()->get_channels();
		foreach ( $channels as $channel ) {
			foreach ( $channel->get_settings_fields() as $key => $field ) {
				if ( str_ends_with( $key, '_template' ) ) {
					// `wp_kses_post` y no `sanitize_text_field`: la segunda borra los saltos
					// de línea, así que una plantilla de varias líneas volvía hecha una sola.
					self::registrar_plantilla( (string) $key );
				} elseif ( 'password' === $field['type'] ) {
					// Una credencial no se limpia como texto visible: `sanitize_text_field` colapsa
					// espacios y quita `<` y `>`, y cambiarle un byte a un token es dejarlo inválido
					// con el usuario viendo que se ha guardado (publisher#56).
					register_setting(
						'convoca_publisher_settings',
						$key,
						array(
							'type'              => 'string',
							'sanitize_callback' => array( Ajustes::class, 'credencial' ),
							'show_in_rest'      => false,
							'default'           => '',
						)
					);
				} else {
					register_setting(
						'convoca_publisher_settings',
						$key,
						array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
							'show_in_rest'      => false,
							'default'           => '',
						)
					);
				}
			}
		}

		register_setting(
			'convoca_publisher_settings',
			'convoca_publisher_email_alerts',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_checkbox' ),
				'show_in_rest'      => false,
				'default'           => '1',
			)
		);
		register_setting(
			'convoca_publisher_settings',
			'convoca_publisher_queue_interval',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( self::class, 'sanitize_queue_interval' ),
				'show_in_rest'      => false,
				'default'           => Queue::DEFAULT_INTERVAL,
			)
		);
		register_setting(
			self::GRUPO_PLANTILLAS,
			'convoca_publisher_message_template',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'wp_kses_post',
				'default'           => '{title} — {url} {hashtags}',
			)
		);
		register_setting(
			self::GRUPO_PRUEBA,
			'convoca_publisher_test_channel',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_key',
				'show_in_rest'      => false,
				'default'           => '',
			)
		);
		register_setting(
			'convoca_publisher_settings',
			'convoca_publisher_auto_publish',
			array(
				'type'    => 'boolean',
				'default' => false,
			)
		);
		register_setting(
			'convoca_publisher_settings',
			'convoca_publisher_enable_scheduler',
			array(
				'type'    => 'boolean',
				'default' => true,
			)
		);
		register_setting(
			'convoca_publisher_settings',
			'convoca_publisher_privacy_acknowledged',
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => array( self::class, 'sanitize_privacy_ack' ),
			)
		);
		register_setting(
			'convoca_publisher_settings',
			'convoca_publisher_moderation',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_moderation_mode' ),
				'show_in_rest'      => false,
				'default'           => 'off',
			)
		);
		register_setting(
			'convoca_publisher_settings',
			'convoca_publisher_moderation_channels',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize_moderation_channels' ),
				'show_in_rest'      => false,
				'default'           => array(),
			)
		);
		register_setting(
			'convoca_publisher_settings',
			Policy::MODE_OPTION,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_publish_mode' ),
				'show_in_rest'      => false,
				'default'           => Policy::MODE_AUTO,
			)
		);
		register_setting(
			'convoca_publisher_settings',
			Policy::POLICY_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize_account_policy' ),
				'show_in_rest'      => false,
				'default'           => array(),
			)
		);
		register_setting(
			'convoca_publisher_settings',
			'convoca_publisher_daily_limit',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( self::class, 'sanitize_daily_limit' ),
				'show_in_rest'      => false,
				'default'           => 0,
			)
		);
		register_setting(
			'convoca_publisher_settings',
			Routing::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize_routing' ),
				'show_in_rest'      => false,
				'default'           => array(),
			)
		);
	}

	/**
	 * Registra una opción de plantilla en el grupo de plantillas.
	 *
	 * `wp_kses_post` y no `sanitize_text_field`: la segunda borra los saltos de línea, así que
	 * una plantilla de varias líneas volvía hecha una sola.
	 */
	private static function registrar_plantilla( string $key ): void {
		register_setting(
			self::GRUPO_PLANTILLAS,
			$key,
			array(
				'type'              => 'string',
				'sanitize_callback' => 'wp_kses_post',
				'show_in_rest'      => false,
				'default'           => '',
			)
		);
	}

	/**
	 * Sanitizar el modo de moderación (off|all|canal).
	 *
	 * @param mixed $value
	 */
	/**
	 * Casilla de ajustes: '1' o '' según venga marcada.
	 *
	 * @param mixed $value
	 * @return string
	 */
	public static function sanitize_checkbox( $value ): string {
		return empty( $value ) ? '' : '1';
	}

	/**
	 * Ajuste: cada cuánto como mínimo entre envíos (en segundos; 0 = sin espaciado).
	 *
	 * @param mixed $value
	 * @return int
	 */
	public static function sanitize_queue_interval( $value ): int {
		// OJO: un saneador NO escribe la opción que está saneando.
		//
		// Antes esto llamaba a `Queue::save_interval()`, que guarda con `update_option()`. Al
		// guardar, WordPress pasa otra vez por `sanitize_option` y vuelve a llamar a este
		// método: el saneador se llamaba a sí mismo sin fin hasta reventar la pila, y el
		// guardado terminaba en un 500. Pasaba guardando una plantilla porque el grupo de
		// ajustes se guarda entero desde esa pestaña, aunque el intervalo no se toque.
		return Queue::clamp_interval( (int) $value );
	}

	/**
	 * Límite diario por cuenta: 0–20 (0 = sin límite).
	 *
	 * @param mixed $value Valor recibido.
	 */
	public static function sanitize_daily_limit( $value ): int {
		return max( 0, min( 20, (int) $value ) );
	}

	/**
	 * Reglas de enrutado: `cat_12`/`tag_34` => ids de cuenta existentes.
	 *
	 * @param mixed $value Valor recibido.
	 * @return array<string, string[]>
	 */
	public static function sanitize_routing( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$valid = array_keys( convoca_publisher()->get_channels() );
		$rules = array();

		foreach ( $value as $key => $ids ) {
			if ( ! is_string( $key ) || ! preg_match( '/^(cat|tag)_[0-9]+$/', $key ) ) {
				continue;
			}

			$clean = array_values( array_unique( array_intersect( array_map( 'strval', (array) $ids ), $valid ) ) );
			if ( array() !== $clean ) {
				$rules[ $key ] = $clean;
			}
		}

		return $rules;
	}

	/**
	 * Sanitiza el modo de moderación.
	 *
	 * @param mixed $value Valor recibido.
	 * @return string
	 */
	public static function sanitize_moderation_mode( $value ): string {
		$value = (string) $value;

		return in_array( $value, array( 'off', 'all', 'canal' ), true ) ? $value : 'off';
	}

	/**
	 * Sanitiza el modo de publicación (`auto` | `cola`).
	 *
	 * @param mixed $value Valor recibido.
	 */
	public static function sanitize_publish_mode( $value ): string {
		$value = sanitize_key( (string) $value );

		return Policy::MODE_QUEUE === $value ? Policy::MODE_QUEUE : Policy::MODE_AUTO;
	}

	/**
	 * Sanitiza el estado por cuenta.
	 *
	 * Acepta la clave `*` (valor por defecto) y los ids de cuenta reales. Un valor desconocido cae
	 * a `auto`; el motor vuelve a sanear al decidir, así que un mapa viejo tampoco puede publicar
	 * lo que no debe.
	 *
	 * @param mixed $value Valor recibido.
	 * @return array<string, string>
	 */
	public static function sanitize_account_policy( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$validos = array_keys( convoca_publisher()->get_channels() );
		$limpio  = array();

		foreach ( $value as $cuenta => $estado ) {
			$cuenta = sanitize_key( (string) $cuenta );
			$estado = sanitize_key( (string) $estado );

			if ( ! in_array( $estado, Policy::states(), true ) ) {
				continue;
			}

			if ( '*' === $cuenta || in_array( $cuenta, $validos, true ) ) {
				$limpio[ $cuenta ] = $estado;
			}
		}

		return $limpio;
	}

	/**
	 * Sanitize the privacy acknowledgement.
	 *
	 * El aviso vive solo en la pestaña Configuración, pero el grupo de opciones se
	 * guarda también desde otras pestañas (Plantillas). Si el campo no viene en
	 * el POST, se conserva el valor guardado en lugar de desmarcarlo.
	 *
	 * @param mixed $value Valor enviado.
	 * @return bool
	 */
	public static function sanitize_privacy_ack( $value ): bool {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Función de saneado del API de ajustes: el nonce de la pantalla lo comprueba options.php antes de llamarla.
		if ( ! isset( $_POST['convoca_publisher_privacy_acknowledged'] ) ) {
			return (bool) get_option( 'convoca_publisher_privacy_acknowledged', false );
		}

		return ! empty( $value );
	}

	/**
	 * Sanitizar la lista de canales con moderación previa.
	 *
	 * @param mixed $value
	 * @return array<int, string>
	 */
	public static function sanitize_moderation_channels( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$valid = array_keys( convoca_publisher()->get_channels() );
		$clean = array();
		foreach ( $value as $channel ) {
			$channel = sanitize_key( (string) $channel );
			if ( $channel !== '' && in_array( $channel, $valid, true ) ) {
				$clean[] = $channel;
			}
		}

		return $clean;
	}

	public static function enqueue_assets( string $hook ): void {
		$es_pantalla_del_plugin = str_contains( $hook, 'convoca-publisher' );
		$es_editor              = in_array( $hook, array( 'post.php', 'post-new.php' ), true );

		if ( ! $es_pantalla_del_plugin && ! $es_editor ) {
			return;
		}

		// Ficheros de verdad, encolados solo donde hacen falta (antes iban en un
		// `wp_add_inline_style` colgado de `dashicons`: dependía de que WordPress
		// encolara ese fichero y el estilo no se podía cachear).
		wp_enqueue_style(
			'convoca-publisher-admin',
			CONVOCA_PUBLISHER_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			CONVOCA_PUBLISHER_VERSION
		);

		if ( ! $es_pantalla_del_plugin ) {
			return;
		}

		wp_enqueue_script(
			'convoca-publisher-admin',
			CONVOCA_PUBLISHER_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			CONVOCA_PUBLISHER_VERSION,
			true
		);

		// El JS necesita saber a dónde llamar para la vista previa. Los manejadores AJAX
		// existían pero nunca se usaron desde la pantalla (el botón usaba un POST normal).
		wp_localize_script(
			'convoca-publisher-admin',
			'convocaPublisher',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'convoca_publisher_preview' ),
				'i18n'    => array(
					/* translators: %s: número de caracteres que quedan. */
					'quedan' => __( 'Quedan %s caracteres', 'convoca-publisher' ),
					/* translators: %s: número de caracteres de más. */
					'pasado' => __( 'Te pasas por %s caracteres: se recortará antes de enviar. Esto es lo que se mandaría:', 'convoca-publisher' ),
					'error'  => __( 'No se pudo generar la vista previa.', 'convoca-publisher' ),
				),
			)
		);
	}

	/**
	 * Pinta la pantalla de una cuenta o del alta de una red, si el id lo pide.
	 *
	 * @param string                          $channel_id Id de cuenta o de red.
	 * @param array<string, mixed>            $accounts   Cuentas (perfiles o canales).
	 * @param array<string, Channels\ChannelInterface> $networks Redes.
	 * @return bool Si ya se pintó algo (el llamador debe salir).
	 */
	private static function render_canal_si_toca( string $channel_id, array $accounts, array $networks ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( '' === $channel_id ) {
			return false;
		}

		$objeto = $accounts[ $channel_id ] ?? $networks[ $channel_id ] ?? null;

		if ( null === $objeto ) {
			return false;
		}

		self::render_channel_screen( $objeto );

		return true;
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$accounts   = convoca_publisher()->get_channels();
		$networks   = Plugin::networks();
		$channel_id = isset( $_GET['canal'] ) ? sanitize_key( wp_unslash( (string) $_GET['canal'] ) ) : '';

		// La pantalla de una cuenta manda sobre las pestañas. Si el id es de una red que
		// todavía no tiene cuenta, es el alta de una cuenta nueva de esa red.
		if ( self::render_canal_si_toca( $channel_id, $accounts, $networks ) ) {
			return;
		}

		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'channels';

		$tabs = array(
			'channels'   => __( 'Canales', 'convoca-publisher' ),
			'queue'      => __( 'Cola', 'convoca-publisher' ),
			'settings'   => __( 'Configuración', 'convoca-publisher' ),
			'templates'  => __( 'Plantillas', 'convoca-publisher' ),
			'test'       => __( 'Probar', 'convoca-publisher' ),
			'moderation' => __( 'Moderación', 'convoca-publisher' ),
			'guide'      => __( 'Guía', 'convoca-publisher' ),
		);
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Convoca Publisher', 'convoca-publisher' ); ?></h1>

			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( self::tab_url( $slug ) ); ?>" class="nav-tab <?php echo $active_tab === $slug ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php
			switch ( $active_tab ) {
				case 'queue':
					Vista_Cola::tab();
					break;
				case 'settings':
					self::render_settings_tab();
					break;
				case 'templates':
					self::render_templates_tab();
					break;
				case 'test':
					self::render_test_tab();
					break;
				case 'moderation':
					self::render_moderation_tab();
					break;
				case 'guide':
					self::render_guide_tab();
					break;
				case 'channels':
				default:
					self::render_channels_tab();
					break;
			}
			?>
		</div>
		<?php
	}

	/**
	 * URL de una pestaña del panel (una sola forma de construirla en todo el plugin).
	 *
	 * @param array<string, mixed> $extra
	 */
	public static function tab_url( string $tab, array $extra = array() ): string {
		return Vista_Canales::tab_url( $tab, $extra );
	}

	/**
	 * Pantalla de un canal: estado, campos, verificación, plantilla y su guía, todo
	 * junto. Es el sitio único de un canal: no hay que ir a otra pestaña a buscar nada.
	 */
	/**
	 * Lanza la prueba de publicación y pinta el resultado.
	 *
	 * Extraído de `render_test_tab()`: el método ya tenía complejidad de sobra y la comprobación de
	 * permisos añadía otra rama (publisher#42).
	 *
	 * @param string $canal_de_pruebas Cuenta de pruebas, o vacío para simular.
	 * @return void
	 */
	private static function imprimir_prueba( string $canal_de_pruebas ): void {
		// El nonce prueba la intención, no el permiso: sin esto, cualquier usuario con la
		// pantalla abierta podía lanzar una publicación real.
		if ( ! current_user_can( 'publish_posts' ) ) {
			wp_die( esc_html__( 'No tienes permisos para publicar.', 'convoca-publisher' ) );
		}

		// El nonce se comprueba en `render_test_tab()` antes de llamar aquí; este método solo pinta.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$post_id = isset( $_POST['convoca_publisher_test_post_id'] ) ? (int) $_POST['convoca_publisher_test_post_id'] : 0;

		if ( $post_id <= 0 ) {
			return;
		}

		echo '<h3>' . esc_html__( 'Resultado:', 'convoca-publisher' ) . '</h3>';

		$publisher = Publisher::instance();

		if ( ! $publisher ) {
			return;
		}

		// Con canal de pruebas se manda SOLO ahí: probar no puede publicar en las redes reales.
		$results = '' !== $canal_de_pruebas
			? array( $canal_de_pruebas => $publisher->publish_test( $post_id, $canal_de_pruebas ) )
			: $publisher->preview_post( $post_id );

		foreach ( $results as $channel_id => $result ) {
			self::imprimir_resultado_canal( (string) $channel_id, (array) $result );
		}
	}

	/**
	 * Una línea del resultado de la prueba.
	 *
	 * @param string               $channel_id Canal.
	 * @param array<string, mixed> $result     Resultado.
	 * @return void
	 */
	private static function imprimir_resultado_canal( string $channel_id, array $result ): void {
		// Una simulación correcta no es un fallo: antes salía con ❌ y el id interno
		// (publisher#146).
		if ( ! empty( $result['dry_run'] ) ) {
			$icon = 'ℹ️';
		} else {
			$icon = ! empty( $result['success'] ) ? '✅' : '❌';
		}

		// La cuenta se nombra por su nombre visible; el id queda como detalle (#146).
		$cuenta_visible = Admin\Log_View::etiqueta_cuenta( $channel_id );

		echo '<p>' . esc_html( $icon ) . ' <strong>' . esc_html( $cuenta_visible ) . '</strong>';

		if ( $cuenta_visible !== $channel_id ) {
			echo ' <span class="description">(' . esc_html( $channel_id ) . ')</span>';
		}

		echo ': ';

		if ( ! empty( $result['dry_run'] ) ) {
			echo esc_html( (string) ( $result['message'] ?? __( 'Simulación: no se publica.', 'convoca-publisher' ) ) );
		} elseif ( ! empty( $result['success'] ) ) {
			echo esc_html__( 'Publicado! ID: ', 'convoca-publisher' ) . esc_html( (string) ( $result['post_id'] ?? '' ) );
		} else {
			echo esc_html( (string) ( $result['error'] ?? __( 'La red no ha explicado el fallo. Reintenta la publicación; si se repite, revisa las credenciales del canal en Canales.', 'convoca-publisher' ) ) );
		}

		echo '</p>';
	}

	/**
	 * Nombre visible de la red por su id, para enseñarlo en la pestaña Probar.
	 *
	 * @param string $network_id Id de la red.
	 */
	private static function nombre_de_red( string $network_id ): string {
		$redes = Plugin::networks();

		return isset( $redes[ $network_id ] ) ? $redes[ $network_id ]->get_name() : $network_id;
	}

	private static function render_channel_screen( \ConvocaPublisher\Channels\ChannelInterface $channel ): void {
		Vista_Canales::render_channel_screen( $channel );
	}

	private static function render_settings_tab(): void {
		Vista_Ajustes::render();
	}

	/**
	 * La pestaña de plantillas delega en su vista.
	 */
	private static function render_templates_tab(): void {
		Vista_Plantillas::render();
	}

	/**
	 * Dónde se consigue el token de una red.
	 *
	 * El aviso «Falta token» era un callejón sin salida: decía qué faltaba y no de dónde sacarlo (issue #8).
	 * Aquí va el sitio concreto donde se genera, sin describir interfaces que cambian: el nombre del panel y
	 * su dirección. Lo que se pega en el campo es lo que dé esa herramienta.
	 *
	 * @param string $network_id Identificador de la red (`facebook`, `telegram`, …).
	 * @return string Marcado **ya escapado** (se imprime sin volver a escaparlo), o cadena vacía.
	 */
	public static function token_help( string $network_id ): string {
		return Vista_Canales::token_help( $network_id );
	}

	/**
	 * Estado de un canal, tal y como se ve en su tarjeta y en su pantalla.
	 *
	 * ✅ Configurado · ❌ Falta token · ⚠️ Error al verificar · 🔑 Necesita reconexión.
	 * El resultado de la última verificación solo cuenta si la configuración no ha
	 * cambiado desde entonces: si el token es otro, el estado viejo no vale.
	 *
	 * @return array{key: string, class: string, icon: string, label: string, detail?: string}
	 */
	public static function channel_status( \ConvocaPublisher\Channels\ChannelInterface $channel ): array {
		return Vista_Canales::channel_status( $channel );
	}

	/**
	 * Huella de la configuración de un canal: sirve para saber si el resultado de una
	 * verificación sigue siendo válido.
	 */
	/**
	 * Guarda el mapa de estados de verificación sin pisar lo que escriba otro a la vez.
	 *
	 * @param array<string, array<string, mixed>> $estados Mapa.
	 * @return void
	 */
	private static function guardar_estados_verificacion( array $estados ): void {
		$clave = 'convoca_publisher_verify_status_lock';
		$tomar = static fn(): bool => add_option( $clave, time(), '', false );

		if ( ! $tomar() ) {
			return;
		}

		try {
			update_option( 'convoca_publisher_verify_status', $estados, false );
		} finally {
			delete_option( $clave );
		}
	}

	public static function channel_fingerprint( \ConvocaPublisher\Channels\ChannelInterface $channel ): string {
		return Vista_Canales::channel_fingerprint( $channel );
	}

	/**
	 * ¿El error suena a credencial caducada o sin permiso?
	 */
	public static function looks_like_auth_error( string $message ): bool {
		return Vista_Canales::looks_like_auth_error( $message );
	}

	/**
	 * Etiqueta de estado (marcado ya escapado: no volver a escaparla).
	 *
	 * @param array<string, mixed> $status
	 */
	public static function status_badge( array $status ): string {
		return Vista_Canales::status_badge( $status );
	}

	/**
	 * Botón de «Verificar conexión» de un canal (llama a su API y guarda el resultado).
	 */
	public static function verify_button( \ConvocaPublisher\Channels\ChannelInterface $channel ): string {
		return Vista_Canales::verify_button( $channel );
	}

	private static function render_channels_tab(): void {
		Vista_Canales::render_channels_tab();
	}

	/**
	 * Entradas recientes que se pueden usar en la prueba de publicación.
	 *
	 * Devuelve el id y la etiqueta ya formateada (título y fecha) para que la pantalla no
	 * consulte nada y esta regla se pueda probar aislada.
	 *
	 * Ojo: aquí NO vale `wp_dropdown_pages()`. Esa función trabaja con `get_pages()`, que
	 * solo devuelve tipos jerárquicos: con `post_type => 'post'` devuelve `false` y no pinta
	 * nada, así que el desplegable salía vacío y parecía que el plugin no tenía nada que probar.
	 *
	 * @param int $limit Cuántas entradas traer.
	 * @return array<int, array{id: int, label: string}>
	 */
	public static function test_candidates( int $limit = 30 ): array {
		return Vista_Plantillas::candidatas( $limit );
	}

	private static function render_test_tab(): void {
		self::aviso_guardado();

		$canal_de_pruebas = (string) get_option( 'convoca_publisher_test_channel', '' );
		?>
		<div class="cp-section">
			<h2><?php echo esc_html__( 'Prueba de publicación', 'convoca-publisher' ); ?></h2>
			<p><?php echo esc_html__( 'Selecciona una entrada reciente y haz clic en «Simular publicación» (o en «Publicar solo en el canal de pruebas», si eliges uno) para probar la integración.', 'convoca-publisher' ); ?></p>

			<?php self::form_canal_de_pruebas( $canal_de_pruebas ); ?>
			<?php self::form_prueba_publicacion( $canal_de_pruebas ); ?>
			<?php self::quizas_imprimir_prueba( $canal_de_pruebas ); ?>
		</div>
		<?php
	}

	/**
	 * Aviso de «guardado» tras el redirect de `options.php` (publisher#138).
	 */
	private static function aviso_guardado(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo decide si se pinta el aviso de guardado; el nonce ya lo comprobó options.php.
		if ( isset( $_GET['settings-updated'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Cambios guardados.', 'convoca-publisher' ) . '</p></div>';
		}
	}

	/**
	 * Formulario que elige la cuenta de pruebas de la pestaña Probar.
	 *
	 * @param string $canal_de_pruebas Cuenta elegida, o vacío.
	 */
	private static function form_canal_de_pruebas( string $canal_de_pruebas ): void {
		?>
		<form method="post" action="options.php">
			<?php settings_fields( self::GRUPO_PRUEBA ); ?>
			<table class="form-table">
				<tr>
					<th scope="row"><label for="convoca_publisher_test_channel"><?php echo esc_html__( 'Canal de pruebas', 'convoca-publisher' ); ?></label></th>
					<td>
						<select name="convoca_publisher_test_channel" id="convoca_publisher_test_channel">
							<option value=""><?php echo esc_html__( 'Ninguno: prueba en las redes configuradas', 'convoca-publisher' ); ?></option>
							<?php foreach ( convoca_publisher()->get_channels() as $cuenta_id => $cuenta ) : ?>
								<?php
								$cp_red = $cuenta instanceof Channel_Profile ? $cuenta->get_channel_id() : $cuenta->get_id();
								?>
								<option value="<?php echo esc_attr( (string) $cuenta_id ); ?>" <?php selected( $canal_de_pruebas, (string) $cuenta_id ); ?>>
									<?php echo esc_html( $cuenta->get_name() . ' — ' . self::nombre_de_red( (string) $cp_red ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php echo esc_html__( 'Si eliges uno, el botón de abajo publica SOLO ahí: es la forma de probar sin que la entrada salga en las redes de verdad. Elige un canal que no sea público (por ejemplo tu Telegram).', 'convoca-publisher' ); ?>
						</p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Guardar canal de pruebas', 'convoca-publisher' ), 'secondary' ); ?>
		</form>
		<?php
	}

	/**
	 * Formulario que lanza la prueba (simulada o solo en la cuenta de pruebas).
	 *
	 * @param string $canal_de_pruebas Cuenta elegida, o vacío.
	 */
	private static function form_prueba_publicacion( string $canal_de_pruebas ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Solo para recordar la entrada elegida en el desplegable de la pestaña Probar.
		$elegida = isset( $_POST['convoca_publisher_test_post_id'] ) ? intval( $_POST['convoca_publisher_test_post_id'] ) : 0;
		?>
		<form method="post">
			<?php wp_nonce_field( 'convoca_publisher_test_publish', 'convoca_publisher_test_nonce' ); ?>
			<table class="form-table">
				<tr>
					<th scope="row"><label for="convoca_publisher_test_post_id"><?php echo esc_html__( 'Entrada', 'convoca-publisher' ); ?></label></th>
					<td>
						<?php $candidatas = self::test_candidates(); ?>
						<select name="convoca_publisher_test_post_id" id="convoca_publisher_test_post_id">
							<option value=""><?php echo esc_html__( 'Seleccionar entrada...', 'convoca-publisher' ); ?></option>
							<?php foreach ( $candidatas as $candidata ) : ?>
								<option value="<?php echo esc_attr( (string) $candidata['id'] ); ?>" <?php selected( $elegida, $candidata['id'] ); ?>>
									<?php echo esc_html( $candidata['label'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<?php if ( ! $candidatas ) : ?>
							<p class="description"><?php echo esc_html__( 'No hay entradas publicadas que probar todavía: publica una y vuelve a esta pestaña.', 'convoca-publisher' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			</table>
			<p class="sp-test-publish">
				<button type="submit" name="convoca_publisher_do_test" class="button button-primary">
					<?php
					echo '' !== $canal_de_pruebas
						? esc_html__( '🚀 Publicar solo en el canal de pruebas', 'convoca-publisher' )
						: esc_html__( '🔎 Simular publicación', 'convoca-publisher' );
					?>
				</button>
				<?php if ( '' === $canal_de_pruebas ) : ?>
					<span class="description"><?php echo esc_html__( 'Sin canal de pruebas, esto solo simula: no publica en ninguna red.', 'convoca-publisher' ); ?></span>
				<?php endif; ?>
			</p>
		</form>
		<?php
	}

	/**
	 * Pinta el resultado de la prueba si se ha lanzado el formulario con su nonce.
	 *
	 * @param string $canal_de_pruebas Cuenta elegida, o vacío.
	 */
	private static function quizas_imprimir_prueba( string $canal_de_pruebas ): void {
		if ( isset( $_POST['convoca_publisher_do_test'] ) && check_admin_referer( 'convoca_publisher_test_publish', 'convoca_publisher_test_nonce' ) ) {
			self::imprimir_prueba( $canal_de_pruebas );
		}
	}
	/**
	 * Historial de publicaciones: con filtros por red, cuenta y estado, y reintento de lo que falló.
	 */
	public static function render_log_page(): void {
		Vista_Registro::log_page();
	}

	/**
	 * Un reenvío solo vale con permiso, con una cuenta del plugin y con la entrada publicada.
	 *
	 * Vive aparte para que `handle_retry_log()` no acumule ramas (publisher#44).
	 *
	 * @param int    $post_id Entrada.
	 * @param string $canal   Cuenta.
	 * @return void
	 */
	private static function validar_reenvio( int $post_id, string $canal ): void {
		if ( $post_id <= 0 || '' === $canal || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-publisher' ) );
		}

		// El canal tiene que ser una cuenta de ESTE plugin: con un id cualquiera se llegaba a
		// `publish_to_accounts()` con una clave inventada.
		$canales = array_map( 'strval', array_keys( convoca_publisher()->get_channels() ) );
		if ( ! in_array( $canal, $canales, true ) ) {
			wp_die( esc_html__( 'Ese canal no existe.', 'convoca-publisher' ) );
		}

		// Y la entrada tiene que estar publicada: reintentar sobre un borrador publicaba un
		// enlace que no existe.
		if ( 'publish' !== get_post_status( $post_id ) ) {
			wp_die( esc_html__( 'La entrada no está publicada.', 'convoca-publisher' ) );
		}
	}

	/**
	 * Reintentar un envío que falló, desde el historial.
	 */
	public static function handle_retry_log(): void {
		$post_id = absint( $_POST['post'] ?? 0 );
		$canal   = sanitize_text_field( wp_unslash( (string) ( $_POST['channel'] ?? '' ) ) );

		self::validar_reenvio( $post_id, $canal );

		check_admin_referer( 'convoca_publisher_retry_log_' . $post_id . '_' . $canal );

		self::avisar_reenvio( $canal, self::reenviar( $post_id, $canal ) );

		wp_safe_redirect( admin_url( 'admin.php?page=convoca-publisher-log' ) );
		exit;
	}

	/**
	 * Reenvía a la cuenta y devuelve lo que contestó la red.
	 *
	 * Se devuelve el resultado entero (no solo si salió) para que el aviso pueda decir el
	 * motivo real cuando falla, en vez de mandar a buscar un dato que el historial no
	 * enseñaba (publisher#136).
	 *
	 * @param int    $post_id Entrada.
	 * @param string $canal   Cuenta.
	 * @return array<string, mixed>
	 */
	private static function reenviar( int $post_id, string $canal ): array {
		$publicador = Publisher::instance();

		if ( ! $publicador ) {
			return array(
				'success' => false,
				'error'   => __( 'El publicador no está disponible.', 'convoca-publisher' ),
			);
		}

		$resultado = (array) $publicador->publish_to_accounts( $post_id, array( $canal ), true, true );

		return isset( $resultado[ $canal ] ) && is_array( $resultado[ $canal ] )
			? $resultado[ $canal ]
			: array(
				'success' => false,
				'error'   => __( 'No se pudo compartir.', 'convoca-publisher' ),
			);
	}

	/**
	 * Deja el aviso del reenvío y resuelve el nombre visible de la cuenta.
	 *
	 * @param string               $canal      Cuenta.
	 * @param array<string, mixed> $resultado Lo que contestó la red.
	 * @return void
	 */
	private static function avisar_reenvio( string $canal, array $resultado ): void {
		$nombre = $canal;

		foreach ( convoca_publisher()->get_channels() as $id => $cuenta ) {
			if ( (string) $id === $canal ) {
				$nombre = $cuenta->get_name();
				break;
			}
		}

		$salio = ! empty( $resultado['success'] );

		$aviso = $salio
			? sprintf(
				/* translators: %s: nombre de la cuenta. */
				__( 'Reenviado a %s.', 'convoca-publisher' ),
				$nombre
			)
			: sprintf(
				/* translators: 1: nombre de la cuenta, 2: motivo que dio la red. */
				__( 'No se pudo reenviar a %1$s: %2$s', 'convoca-publisher' ),
				$nombre,
				(string) ( $resultado['error'] ?? __( 'la red no ha explicado el fallo.', 'convoca-publisher' ) )
			);

		set_transient( 'convoca_publisher_queue_notice_' . get_current_user_id(), $aviso, 30 );
	}

	public static function render_about_page(): void {
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Acerca de Convoca Publisher', 'convoca-publisher' ); ?></h1>
			<div class="cp-section">
				<h2><?php echo esc_html__( 'Convoca Publisher', 'convoca-publisher' ); ?> v<?php echo esc_html( CONVOCA_PUBLISHER_VERSION ); ?></h2>
				<p><?php echo esc_html__( 'Plugin de publicación automática en redes sociales para WordPress.', 'convoca-publisher' ); ?></p>
				<p><?php echo esc_html__( 'Parte del ecosistema Convoca.', 'convoca-publisher' ); ?></p>
				<ul>
					<li>📘 <a href="https://github.com/josecarlosnieto91/convoca-publisher" target="_blank" rel="noopener noreferrer">GitHub</a></li>
					<li>🐛 <a href="https://github.com/josecarlosnieto91/convoca-publisher/issues" target="_blank" rel="noopener noreferrer">Reportar un problema</a></li>
				</ul>
				<h3><?php echo esc_html__( 'Canales disponibles', 'convoca-publisher' ); ?></h3>
				<ul>
					<li>✅ Facebook / Instagram</li>
					<li>✅ LinkedIn</li>
					<li>✅ Twitter / X</li>
					<li>✅ TikTok</li>
					<li>✅ Google My Business</li>
					<li>✅ Telegram</li>
					<li>✅ Mastodon</li>
				</ul>
			</div>
		</div>
		<?php
	}

	public static function handle_delete_log(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-publisher' ) );
		}
		check_admin_referer( 'convoca_publisher_delete_log' );
		delete_option( 'convoca_publisher_publish_log' );
		wp_safe_redirect( admin_url( 'admin.php?page=convoca-publisher-log' ) );
		exit;
	}

	/**
	 * Handle the verify channel admin-post action.
	 */
	public static function handle_verify_channel(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-publisher' ) );
		}
		check_admin_referer( 'convoca_publisher_verify_channel' );
		$channel_id = isset( $_GET['channel'] ) ? sanitize_text_field( wp_unslash( $_GET['channel'] ) ) : '';
		$channel    = convoca_publisher()->get_channel( $channel_id );
		if ( ! $channel ) {
			wp_die( esc_html__( 'Canal no encontrado.', 'convoca-publisher' ) );
		}
		$result = $channel->verify_connection();

		// El resultado se guarda por canal (no solo como aviso de un momento): es lo
		// que alimenta el estado ✅/⚠️/🔑 de la tarjeta. La huella evita enseñar un
		// error viejo cuando la credencial ya es otra.
		$estados                = (array) get_option( 'convoca_publisher_verify_status', array() );
		$estados[ $channel_id ] = array(
			'success'     => ! empty( $result['success'] ),
			// El mensaje lo escribe la red y puede traer el token en la URL de la petición
			// (publisher#46).
			'message'     => Crypto::redactar( (string) $result['message'] ),
			'time'        => current_time( 'mysql' ),
			'fingerprint' => self::channel_fingerprint( $channel ),
		);

		// Lectura-modificación-escritura de una opción: el cerrojo evita que dos
		// verificaciones simultáneas se pisen el estado (publisher#48).
		self::guardar_estados_verificacion( $estados );

		set_transient( 'convoca_publisher_verify_result_' . get_current_user_id(), $result, 30 );
		// `wp_get_referer()` devuelve `false` sin cabecera: `add_query_arg` sobre `false` generaba
		// una URL rota (publisher#47).
		$volver = wp_get_referer();
		if ( ! $volver ) {
			$volver = admin_url( 'admin.php?page=convoca-publisher-canales' );
		}

		// Al volver a la ficha no puede arrastrar `guardado=1` de un guardado anterior: el
		// banner «Cuenta guardada.» se quedaba pegado a la URL y salía tras verificar
		// (publisher#142).
		$volver = remove_query_arg( array( 'guardado', 'convoca_publisher_verified' ), $volver );

		wp_safe_redirect( add_query_arg( 'convoca_publisher_verified', $channel_id, $volver ) );
		exit;
	}

	/**
	 * Render the moderation queue tab: listado de pendientes con Aprobar/Rechazar.
	 */
	private static function render_moderation_tab(): void {
		Vista_Registro::moderacion();
	}

	/**
	 * Aprobar una publicación pendiente de moderación.
	 */
	public static function handle_approve_review(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-publisher' ) );
		}
		$id = isset( $_POST['id'] ) ? intval( $_POST['id'] ) : 0;
		check_admin_referer( 'convoca_publisher_review_' . $id );

		$result = Retry::approve( $id );
		set_transient(
			'convoca_publisher_review_notice_' . get_current_user_id(),
			array(
				'success' => ! empty( $result['success'] ),
				'message' => ! empty( $result['success'] ) ? __( 'Publicación aprobada y enviada.', 'convoca-publisher' ) : ( $result['error'] ?? __( 'No se pudo publicar.', 'convoca-publisher' ) ),
			),
			30
		);

		wp_safe_redirect( admin_url( 'admin.php?page=convoca-publisher&tab=moderation' ) );
		exit;
	}

	/**
	 * Rechazar una publicación pendiente de moderación.
	 */
	public static function handle_reject_review(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-publisher' ) );
		}
		$id = isset( $_POST['id'] ) ? intval( $_POST['id'] ) : 0;
		check_admin_referer( 'convoca_publisher_review_' . $id );

		Retry::reject( $id );
		set_transient(
			'convoca_publisher_review_notice_' . get_current_user_id(),
			array(
				'success' => true,
				'message' => __( 'Publicación rechazada.', 'convoca-publisher' ),
			),
			30
		);

		wp_safe_redirect( admin_url( 'admin.php?page=convoca-publisher&tab=moderation' ) );
		exit;
	}

	/**
	 * Render the setup guide tab with step-by-step instructions for each channel.
	 */
	private static function render_guide_tab(): void {
		Vista_Guia::render();
	}

	/**
	 * ¿Se puede ofrecer y guardar una cuenta de esta red con la licencia actual?
	 *
	 * Las redes PRO (Telegram, Mastodon, TikTok, Google My Business) van con la licencia PRO
	 * del Publisher. Sin ella, el alta se bloquea en vez de guardar una cuenta que Canales no
	 * enseña ni el publicador usa (publisher#134).
	 */
	public static function red_permitida( string $network_id ): bool {
		return ! in_array( $network_id, Plugin::REDES_PRO, true ) || Plugin::tiene_licencia_publisher();
	}

	/**
	 * Deja un aviso de un solo uso para la pantalla de Canales (lo pinta Vista_Canales).
	 *
	 * @param string               $mensaje Texto del aviso.
	 * @param bool                 $error   Si es de error (rojo) o de éxito (verde).
	 * @param array<string, mixed> $datos   Extra opcional: `errores` (lista) y `valores` (lo escrito).
	 */
	public static function aviso_canales( string $mensaje, bool $error = false, array $datos = array() ): void {
		set_transient(
			'convoca_publisher_channels_notice_' . get_current_user_id(),
			array(
				'message' => $mensaje,
				'error'   => $error,
				'errores' => array_values( array_map( 'strval', (array) ( $datos['errores'] ?? array() ) ) ),
				'valores' => (array) ( $datos['valores'] ?? array() ),
			),
			30
		);
	}

	/**
	 * Guardar (o crear) una cuenta.
	 */
	public static function handle_save_account(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-publisher' ) );
		}

		check_admin_referer( 'convoca_publisher_save_account' );

		$network_id = isset( $_POST['red'] ) ? sanitize_key( wp_unslash( (string) $_POST['red'] ) ) : '';
		$account_id = isset( $_POST['cuenta'] ) ? sanitize_key( wp_unslash( (string) $_POST['cuenta'] ) ) : '';
		$name       = isset( $_POST['cuenta_nombre'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['cuenta_nombre'] ) ) : '';
		$template   = isset( $_POST['cuenta_plantilla'] ) ? wp_kses_post( wp_unslash( (string) $_POST['cuenta_plantilla'] ) ) : '';
		$networks   = Plugin::networks();

		if ( ! isset( $networks[ $network_id ] ) ) {
			wp_die( esc_html__( 'Esa red no existe.', 'convoca-publisher' ) );
		}

		if ( ! self::red_permitida( $network_id ) ) {
			self::aviso_canales(
				sprintf(
					/* translators: %s: nombre de la red. */
					__( '%s va con la licencia PRO del Publisher: no se ha guardado la cuenta.', 'convoca-publisher' ),
					$networks[ $network_id ]->get_name()
				),
				true
			);
			wp_safe_redirect( self::tab_url( 'channels' ) );

			return;
		}

		$campos     = $networks[ $network_id ]->get_settings_fields();
		$anteriores = array();

		// Una búsqueda, no dos: la misma condición se evaluaba antes y después del formulario y
		// duplicaba las ramas del método.
		$existe = '' !== $account_id ? Profile_Store::find( $account_id ) : null;

		if ( $existe ) {
			$anteriores = (array) ( $existe['settings'] ?? array() );
		}

		$settings = self::ajustes_del_formulario( $campos, (array) wp_unslash( $_POST ), $anteriores );
		$errores  = self::validar_ajustes( $network_id, $settings );

		if ( array() !== $errores ) {
			// Antes esto era un `wp_die`: pantalla blanca de error de WordPress, sin cabecera ni
			// formulario, y lo escrito se perdía. Ahora se vuelve a la ficha con los avisos y
			// con los valores tecleados (publisher#141).
			$valores = array( 'cuenta_nombre' => $name );

			foreach ( array_keys( $campos ) as $campo ) {
				if ( isset( $_POST[ $campo ] ) && is_scalar( $_POST[ $campo ] ) ) {
					$valores[ (string) $campo ] = (string) wp_unslash( (string) $_POST[ $campo ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- se vuelve a pintar escapado y es lo que la persona acaba de escribir.
				}
			}

			if ( isset( $_POST['cuenta_plantilla'] ) && is_scalar( $_POST['cuenta_plantilla'] ) ) {
				$valores['cuenta_plantilla'] = (string) wp_unslash( (string) $_POST['cuenta_plantilla'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			}

			self::aviso_canales(
				__( 'No se ha guardado la cuenta. Revisa los avisos.', 'convoca-publisher' ),
				true,
				array(
					'errores' => $errores,
					'valores' => $valores,
				)
			);

			$volver = '' !== $account_id
				? array( 'canal' => $account_id )
				: array(
					'canal' => $network_id,
					'nueva' => 1,
				);

			wp_safe_redirect( self::tab_url( 'channels', $volver ) );

			return;
		}

		if ( $existe ) {
			Profile_Store::update(
				$account_id,
				array(
					'name'     => $name,
					'template' => $template,
					'settings' => $settings,
				)
			);
			$destino = $account_id;
		} else {
			$cuenta = Profile_Store::create( $network_id, $name, $settings, $template );

			if ( false === $cuenta ) {
				// Antes volvía a Canales en silencio. El motivo es el límite de cuentas por red
				// (publisher#148).
				self::aviso_canales(
					sprintf(
						/* translators: %d: máximo de cuentas por red. */
						__( 'No se pudo crear la cuenta: ya hay %d de esa red, que es el máximo. Borra una para añadir otra.', 'convoca-publisher' ),
						(int) Profile_Store::LIMIT_PER_NETWORK
					),
					true
				);
				wp_safe_redirect( self::tab_url( 'channels' ) );

				return;
			}

			$destino = $cuenta['id'];
		}

		wp_safe_redirect(
			self::tab_url(
				'channels',
				array(
					'canal'    => $destino,
					'guardado' => 1,
				)
			)
		);
		exit;
	}

	/**
	 * Ajustes de una cuenta a partir del formulario.
	 *
	 * Un campo secreto vacío significa «no lo cambio»: el token no se pinta en el formulario, así
	 * que guardar la pantalla no puede borrarlo (auditoría 2026-12, publisher#41 y #77).
	 *
	 * @param array<string, array<string, string>> $campos     Campos del canal.
	 * @param array<string, mixed>                 $enviado    Datos del formulario.
	 * @param array<string, mixed>                 $anteriores Ajustes guardados.
	 * @return array<string, string>
	 */
	public static function ajustes_del_formulario( array $campos, array $enviado, array $anteriores = array() ): array {
		$settings = array();

		foreach ( array_keys( $campos ) as $option ) {
			if ( str_ends_with( $option, '_template' ) || ! isset( $enviado[ $option ] ) ) {
				continue;
			}

			$es_credencial = 'password' === ( $campos[ $option ]['type'] ?? '' );

			// Un token puede llevar `<`, `>`, `%` o dos espacios: `sanitize_text_field` está
			// hecho para texto visible y le cambia bytes que el proveedor rechaza después
			// (H-123). Se limpia como credencial y solo se conserva el anterior si llega vacío.
			$valor = $es_credencial
				? Ajustes::credencial( $enviado[ $option ] )
				: sanitize_text_field( (string) $enviado[ $option ] );

			if ( $es_credencial && '' === $valor && isset( $anteriores[ $option ] ) ) {
				$valor = (string) $anteriores[ $option ];
			}

			$settings[ $option ] = $valor;
		}

		return $settings;
	}

	/**
	 * Valida los ajustes de una cuenta con las reglas de su canal.
	 *
	 * @param string               $network_id Red.
	 * @param array<string, mixed> $settings   Ajustes ya limpios.
	 * @return string[] Errores; vacío si valen.
	 */
	public static function validar_ajustes( string $network_id, array $settings ): array {
		$networks = Plugin::networks();

		return isset( $networks[ $network_id ] ) ? $networks[ $network_id ]->validate_settings( $settings ) : array();
	}

	/**
	 * Borrar una cuenta.
	 */
	public static function handle_delete_account(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-publisher' ) );
		}

		check_admin_referer( 'convoca_publisher_delete_account' );

		$account_id = isset( $_POST['cuenta'] ) ? sanitize_key( wp_unslash( (string) $_POST['cuenta'] ) ) : '';

		Profile_Store::delete( $account_id );

		self::aviso_canales( __( 'Cuenta borrada.', 'convoca-publisher' ) );

		wp_safe_redirect( self::tab_url( 'channels' ) );
		exit;
	}












	/**
	 * Dar salida a mano a lo atrasado (una entrada o todas).
	 */
	public static function handle_queue_send_stuck(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-publisher' ) );
		}

		check_admin_referer( 'convoca_publisher_queue_send_stuck' );

		// Se comprueba la capacidad del post concreto, como en `handle_share_now`: `manage_options`
		// ya implica poder editarlo, pero que la puerta sea la misma evita que un cambio futuro en
		// los roles abra un agujero por aquí (publisher#53).
		$todos   = ! empty( $_POST['convoca_publisher_todos'] );
		$post_id = isset( $_POST['convoca_publisher_post'] ) ? absint( wp_unslash( $_POST['convoca_publisher_post'] ) ) : 0;

		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-publisher' ) );
		}

		self::terminar( Manejador_Cola::forzar_atrasados( $todos, $post_id ) );
	}



	/**
	 * «Compartir ahora» en el listado de entradas, sin abrir el editor: va a las cuentas que
	 * tenga marcadas esa entrada. Para elegir una cuenta concreta, el editor.
	 *
	 * @param array<string, string> $acciones
	 *
	 * @return array<string, string>
	 */
	public static function row_action( array $acciones, \WP_Post $post ): array {
		// Compartir publica en las cuentas oficiales: solo una entrada ya publicada, con
		// permiso para publicar y por POST con nonce (H-033).
		if (
			'post' !== $post->post_type
			|| 'publish' !== $post->post_status
			|| ! current_user_can( 'edit_post', $post->ID )
			|| ! current_user_can( 'publish_posts' )
			|| array() === convoca_publisher()->get_channels()
		) {
			return $acciones;
		}

		$acciones['convoca_compartir'] = sprintf(
			'<form method="post" action="%s" class="cp-share-now">'
			. '<input type="hidden" name="action" value="convoca_publisher_share_now" />'
			. '<input type="hidden" name="post" value="%d" />'
			. '%s'
			. '<button type="submit" class="button-link">%s</button>'
			. '</form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			(int) $post->ID,
			wp_nonce_field( 'convoca_publisher_share_now_' . (int) $post->ID, '_wpnonce', false, false ),
			esc_html__( 'Compartir ahora', 'convoca-publisher' )
		);

		return $acciones;
	}

	/**
	 * Compartir desde el listado: lanza la publicación y vuelve a la lista.
	 */
	public static function handle_share_now(): void {
		$post_id = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0;

		if ( $post_id <= 0 || ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( 'publish_posts' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-publisher' ) );
		}

		$post = get_post( $post_id );

		if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			wp_die( esc_html__( 'Solo se puede compartir una entrada publicada.', 'convoca-publisher' ) );
		}

		check_admin_referer( 'convoca_publisher_share_now_' . $post_id );

		$enviados = self::share_now( $post_id );

		set_transient(
			'convoca_publisher_queue_notice_' . get_current_user_id(),
			array() === $enviados
				? __( 'No había ninguna cuenta pendiente a la que enviar esta entrada.', 'convoca-publisher' )
				: __( 'Compartido. Mirando la cola, lo tienes.', 'convoca-publisher' ),
			30
		);
		wp_safe_redirect( self::tab_url( 'queue' ) );
		exit;
	}

	/**
	 * Enviar a las cuentas pendientes de una entrada publicada, sin repetir las que ya salieron.
	 *
	 * Es la lógica de «Compartir ahora», separada del `exit` para poder probarla. Respeta
	 * `observar` y `revisar` (no pasa `approved`): solo la cuenta en `manual` se salta su
	 * política a propósito, y el mapa `sent` evita que un doble clic republique (H-033).
	 *
	 * @param int $post_id Entrada publicada.
	 * @return array<string, mixed>
	 */
	public static function share_now( int $post_id ): array {
		$publicador = Publisher::instance();
		$post       = get_post( $post_id );

		if ( ! $publicador || ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			return array();
		}

		$enviadas   = Publisher::sent_map( $post_id );
		$pendientes = array();

		foreach ( array_keys( Queue::accounts_for_post( $post_id ) ) as $cuenta ) {
			$cuenta = (string) $cuenta;

			if ( ! isset( $enviadas[ $cuenta ] ) ) {
				$pendientes[] = $cuenta;
			}
		}

		if ( array() === $pendientes ) {
			return array();
		}

		return $publicador->publish_to_accounts( $post_id, $pendientes, true, false );
	}

	/**
	 * Aviso tras compartir desde el listado.
	 */
	public static function shared_notice(): void {
		if ( ! isset( $_GET['convoca_compartido'] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html__( 'Compartido. El detalle está en la cola.', 'convoca-publisher' )
		);
	}

	/**
	 * Reprogramar un envío (desde la lista o arrastrándolo en el calendario).
	 */
	public static function handle_queue_reschedule(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-publisher' ) );
		}

		check_admin_referer( 'convoca_publisher_queue_reschedule' );

		$ref    = isset( $_POST['convoca_publisher_envio'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['convoca_publisher_envio'] ) ) : '';
		$dia    = isset( $_POST['convoca_publisher_dia'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['convoca_publisher_dia'] ) ) : '';
		$cuando = isset( $_POST['convoca_publisher_cuando'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['convoca_publisher_cuando'] ) ) : '';

		self::terminar( Manejador_Cola::reprogramar( $ref, $dia, $cuando ) );
	}

	/**
	 * Quitar un envío de la cola.
	 */
	public static function handle_queue_cancel(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-publisher' ) );
		}

		check_admin_referer( 'convoca_publisher_queue_cancel' );

		$ref = isset( $_POST['convoca_publisher_envio'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['convoca_publisher_envio'] ) ) : '';

		self::terminar( Manejador_Cola::cancelar( $ref ) );
	}

	/**
	 * Recolocar ahora mismo, sin esperar al cron.
	 */
	public static function handle_queue_spacing(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-publisher' ) );
		}

		check_admin_referer( 'convoca_publisher_queue_spacing' );

		self::terminar( Manejador_Cola::recolocar() );
	}

	/**
	 * Del formulario a un sello de tiempo del sitio.
	 *
	 * Dos formas de decir cuándo: el día desde el que se suelta un envío en el calendario
	 * (`$dia`, a las 9:00, que es lo que se puede elegir arrastrando) o una fecha y hora
	 * completas (`$cuando`, de la lista de la cola). Todo en la zona horaria del sitio.
	 */
	public static function queue_parse_when( string $dia, string $cuando ): int {
		return Manejador_Cola::parse_when( $dia, $cuando );
	}

	/**
	 * Cierra un manejador: avisa, vuelve a la cola y corta la petición.
	 *
	 * Es el único sitio del bloque que sale con `exit`, y por eso el único que no se puede probar:
	 * lo que se prueba es lo de antes, `Manejador_Cola`, que devuelve el resultado.
	 *
	 * @param array{ok: bool, aviso: string} $resultado Lo que ha pasado.
	 */
	private static function terminar( array $resultado ): void {
		if ( '' !== $resultado['aviso'] ) {
			set_transient( 'convoca_publisher_queue_notice_' . get_current_user_id(), $resultado['aviso'], 30 );
		}

		wp_safe_redirect( self::tab_url( 'queue' ) );
		exit;
	}

	/**
	 * Avisa de las redes que deja fuera la licencia, para que no parezcan un fallo.
	 *
	 * Aplicado el reparto gratis/PRO (issue core#17), cuatro redes no se ofrecen sin licencia. Sin este
	 * aviso, el administrador ve menos canales de los que anuncia la web y no sabe por qué; con él, sabe
	 * qué le falta y dónde se activa.
	 */
	public static function aviso_redes_pro(): void {
		if ( \ConvocaPublisher\Plugin::tiene_licencia_publisher() ) {
			return;
		}

		$pantalla = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $pantalla || false === strpos( (string) $pantalla->id, 'convoca-publisher' ) ) {
			return;
		}

		$nombres = array();
		foreach ( \ConvocaPublisher\Plugin::networks() as $red => $canal ) {
			if ( in_array( $red, \ConvocaPublisher\Plugin::REDES_PRO, true ) ) {
				$nombres[] = $canal->get_name();
			}
		}

		if ( empty( $nombres ) ) {
			return;
		}

		printf(
			'<div class="notice notice-info is-dismissible"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: lista de redes. */
					__( 'Estas redes van con la licencia PRO del Publisher y ahora no se ofrecen: %s. Con la licencia se activan solas.', 'convoca-publisher' ),
					implode( ', ', $nombres )
				)
			)
		);
	}
}
