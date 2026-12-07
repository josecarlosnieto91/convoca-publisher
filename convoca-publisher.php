<?php

/**
 * Plugin Name:       Convoca Publisher
 * Plugin URI:        https://getconvoca.app
 * Description:       Publish WordPress posts to social media channels with customizable templates.
 * Version: 1.24.32
 * Requires at least: 6.4
 * Requires PHP:      8.2
 * Tested up to:      7.1.3
 * Author:            Jose Carlos Nieto Ramos
 * Author URI:        https://getconvoca.app
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       convoca-publisher
 * Domain Path:       /languages
 * Requires Plugins:  convoca-core
 */

namespace ConvocaPublisher;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ── Composer autoload ─────────────────────────────── */
$composer_autoload = __DIR__ . '/vendor/autoload.php';
if ( file_exists( $composer_autoload ) ) {
	require_once $composer_autoload;
}

/*
 * Y además, las clases propias se cargan por su nombre de fichero.
 *
 * El autoload de Composer usa un mapa de clases que se genera con `composer dump-autoload`, y en
 * los servidores ese mapa es el que se subió: el despliegue no lleva `vendor/`. Consecuencia: una
 * clase nueva funcionaba en local y no existía en producción (pasó con `Icons`), con un error de
 * «clase no encontrada» en la pantalla y sin relación aparente con el cambio que se hizo.
 *
 * Cargarlas por glob cuesta 17 `require_once` de ficheros pequeños y quita el problema de raíz:
 * lo que hay en `includes/` queda cargado sin depender de ningún paso de construcción.
 */
// Load translations.
add_action(
	'init',
	function () {
		load_plugin_textdomain( 'convoca-publisher', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
);

/*
 * ── Guarda de arranque: sin el núcleo no se sigue cargando ─────────────────────
 *
 * Antes solo se avisaba en un `admin_notices` colgado de `plugins_loaded` y el plugin SEGUÍA
 * cargando: cualquier gancho suyo que tocara una clase del núcleo (`Utils`, `Logger`,
 * `Pantalla_Admin`…) reventaba con «class not found» en cuanto corría en front, en un cron o en
 * una petición REST — donde el aviso del escritorio no lo ve nadie. Es la única de las nueve
 * extensiones que no paraba.
 *
 * Se comprueba la clase y no una constante: `CONVOCA_COMMON_VERSION` es del nombre anterior del
 * núcleo y podría desaparecer sin que el núcleo hubiera dejado de estar.
 */
if ( ! class_exists( '\Convoca\Core\Utils' ) ) {
	add_action(
		'admin_notices',
		function () {
			printf(
				'<div class="notice notice-error"><p><strong>%s:</strong> %s <strong>%s</strong> %s</p></div>',
				esc_html__( 'Convoca Publisher', 'convoca-publisher' ),
				esc_html__( 'Este plugin requiere el plugin', 'convoca-publisher' ),
				esc_html__( 'Convoca Core', 'convoca-publisher' ),
				esc_html__( 'activo.', 'convoca-publisher' )
			);
		}
	);

	return;
}

/*
 * ── Las clases propias ──────────────────────────────────────────────────────────
 *
 * Por glob y **detrás de la guarda del núcleo**: antes se cargaban las 17 clases antes de
 * comprobar que `Convoca\Core` está, así que una clase que hereda del núcleo reventaba con
 * «class not found» en vez de verse el aviso (publisher#59).
 */
foreach ( glob( __DIR__ . '/includes/class-*.php' ) ?: array() as $convoca_publisher_class_file ) {
	require_once $convoca_publisher_class_file;
}

// Cache-buster de los assets y version del endpoint REST. Debe seguir la version
// del plugin: si se queda fija, la CDN sirve JS/CSS viejos para esa misma URL.
$convoca_publisher_header = get_file_data( __FILE__, array( 'Version' => 'Version' ), 'plugin' );
// Con guarda: si ya están definidas (el arnés de pruebas las aporta), definirlas otra vez avisa en PHP 8 y
// es un error en PHP 9. En producción no cambia nada: aquí no las define nadie más.
if ( ! defined( 'CONVOCA_PUBLISHER_VERSION' ) ) {
	define( 'CONVOCA_PUBLISHER_VERSION', ! empty( $convoca_publisher_header['Version'] ) ? $convoca_publisher_header['Version'] : '1.4.2' );
}
if ( ! defined( 'CONVOCA_PUBLISHER_PLUGIN_DIR' ) ) {
	define( 'CONVOCA_PUBLISHER_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'CONVOCA_PUBLISHER_PLUGIN_URL' ) ) {
	define( 'CONVOCA_PUBLISHER_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'CONVOCA_PUBLISHER_MIN_PHP' ) ) {
	// Tiene que decir lo mismo que la cabecera (`Requires PHP: 8.2`). Con 8.0 el plugin arrancaba y
	// reventaba después, en la primera función que usa algo de 8.1 o 8.2 (publisher#58).
	define( 'CONVOCA_PUBLISHER_MIN_PHP', '8.2' );
}
if ( ! defined( 'CONVOCA_PUBLISHER_MIN_WP' ) ) {
	// Igual que `Requires at least: 6.4` (publisher#58).
	define( 'CONVOCA_PUBLISHER_MIN_WP', '6.4' );
}

// Comprobación de requisitos al activar
register_activation_hook( __FILE__, 'ConvocaPublisher\\convoca_publisher_activation_check' );
function convoca_publisher_activation_check(): void {
	global $wp_version;

	if ( version_compare( PHP_VERSION, CONVOCA_PUBLISHER_MIN_PHP, '<' ) ) {
		deactivate_plugins( plugin_basename( __FILE__ ) );
		wp_die(
			sprintf(
				/* translators: %1$s: minimum required PHP version, %2$s: current PHP version */
				esc_html__( 'Convoca Publisher requiere PHP %1$s o superior. Tu versión: %2$s', 'convoca-publisher' ),
				esc_html( CONVOCA_PUBLISHER_MIN_PHP ),
				PHP_VERSION
			)
		);
	}

	if ( version_compare( $wp_version, CONVOCA_PUBLISHER_MIN_WP, '<' ) ) {
		deactivate_plugins( plugin_basename( __FILE__ ) );
		wp_die(
			sprintf(
				/* translators: %s: minimum required WordPress version */
				esc_html__( 'Convoca Publisher requiere WordPress %s o superior.', 'convoca-publisher' ),
				esc_html( CONVOCA_PUBLISHER_MIN_WP )
			)
		);
	}

	// Migración: renombrar opciones antiguas sp_* → cp_*
	convoca_publisher_migrate_legacy_options();
}

// Desactivación
register_deactivation_hook( __FILE__, 'ConvocaPublisher\\convoca_publisher_deactivation' );
function convoca_publisher_deactivation(): void {
	wp_clear_scheduled_hook( 'convoca_publisher_retry_failed_posts' );
	wp_clear_scheduled_hook( 'convoca_publisher_retry_process' );
	wp_clear_scheduled_hook( 'convoca_publisher_retry_event' );
}

/**
 * Migrar opciones heredadas a convoca_publisher_*
 *
 * Sin instalaciones antiguas (los prefijos sp_ y cp_ nunca existieron en
 * producción), esta función es un no-op mantenido como guarda de futuras
 * migraciones.
 */
function convoca_publisher_migrate_legacy_options(): void {
	// No-op: sin instalaciones antiguas no hay nada que migrar.
}

// Aviso de privacidad
function convoca_publisher_privacy_notice(): void {
	echo '<div class="notice notice-info is-dismissible">';
	echo '<p><strong>' . esc_html__( '🔐 Convoca Publisher — Aviso de privacidad', 'convoca-publisher' ) . '</strong></p>';
	echo '<p>' . esc_html__( 'Este plugin envía datos (título, extracto, URL, imagen destacada y etiquetas de tus entradas) a APIs de terceros (Meta, LinkedIn, Twitter/X, TikTok, Google, Telegram, Mastodon) cuando publicas contenido en redes sociales. Los tokens de acceso se almacenan cifrados en la base de datos de WordPress.', 'convoca-publisher' ) . '</p>';
	echo '<p><label><input type="checkbox" name="convoca_publisher_privacy_ack" value="1" ' . checked( get_option( 'convoca_publisher_privacy_acknowledged', false ), true, false ) . '> ' . esc_html__( 'He leído y acepto este aviso', 'convoca-publisher' ) . '</label></p>';
	echo '</div>';
}

function convoca_publisher(): \ConvocaPublisher\Plugin {
	// El contenedor se guarda en `Plugin::$instance`, no en un `static` local: ver el docblock de la clase.
	return \ConvocaPublisher\Plugin::instance();
}

// El contenedor se construye en `plugins_loaded`, no al cargar el fichero.
//
// Todos los módulos del plugin enganchan en `init` o más tarde (`admin_*`, `rest_api_init`, `save_post`,
// ganchos de cron), así que diferirlo un paso no pierde nada; y así el arranque se puede cargar en las
// pruebas —constantes, guarda de dependencia, traducciones, activación y desactivación— sin montar el
// plugin entero, que es lo que impedía medirlo (publisher#12).
add_action( 'plugins_loaded', 'ConvocaPublisher\\convoca_publisher' );
