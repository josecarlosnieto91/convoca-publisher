<?php

/**
 * Convoca Publisher
 *
 * @package    Convoca\Publisher
 * @subpackage Convoca-publisher
 *
 * @copyright  Copyright (C) 2026 Jose Carlos Nieto Ramos
 * @license    GPL-2.0-or-later
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 */

/**
 * Uninstall handler for Convoca Publisher.
 *
 * @package ConvocaPublisher
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// ─── Keep data mode ───
// Define CONVOCA_KEEP_DATA_ON_UNINSTALL in wp-config.php to preserve all data
// when uninstalling. Useful for temporary deactivation + reactivation.
if (
	( defined( 'CONVOCA_KEEP_DATA_ON_UNINSTALL' ) && CONVOCA_KEEP_DATA_ON_UNINSTALL )
	|| 1 === (int) get_option( 'convoca_uninstall_keep_data', 0 )
) {
	return;
}

global $wpdb;

// 1. Eliminar opciones del plugin (cp_*)
$options = array(
	'convoca_publisher_version',
	'convoca_publisher_auto_publish',
	'convoca_publisher_enable_scheduler',
	'convoca_publisher_message_template',
	'convoca_publisher_publish_log',
	'convoca_publisher_queue_interval',
	'convoca_publisher_daily_limit',
	'convoca_publisher_routing',
	'convoca_publisher_moderation',
	'convoca_publisher_moderation_channels',
	'convoca_publisher_retry_table_version',
	'convoca_publisher_version',
	'convoca_publisher_encryption_key',
	'convoca_publisher_privacy_acknowledged',
	// Tokens de canales
	'convoca_publisher_facebook_token',
	'convoca_publisher_facebook_page_id',
	'convoca_publisher_instagram_business_id',
	'convoca_publisher_facebook_template',
	'convoca_publisher_linkedin_token',
	'convoca_publisher_linkedin_urn',
	'convoca_publisher_linkedin_template',
	'convoca_publisher_twitter_bearer_token',
	'convoca_publisher_twitter_template',
	'convoca_publisher_tiktok_token',
	'convoca_publisher_tiktok_open_id',
	'convoca_publisher_tiktok_template',
	'convoca_publisher_gmb_token',
	'convoca_publisher_gmb_location',
	'convoca_publisher_gmb_template',
	'convoca_publisher_telegram_token',
	'convoca_publisher_telegram_chat_id',
	'convoca_publisher_telegram_parse_mode',
	'convoca_publisher_telegram_template',
	'convoca_publisher_mastodon_server',
	'convoca_publisher_mastodon_token',
	'convoca_publisher_mastodon_visibility',
	'convoca_publisher_mastodon_template',
);

foreach ( $options as $option ) {
	delete_option( $option );
}

// 2. Eliminar TODOS los metadatos de posts del plugin, incluidos los dinámicos
// (`_sent_<md5>`, `_revisar_<md5>`, `_fb_<md5>_post_id`, `_gmb_jpeg`…). `_` se escapa
// para que LIKE no se lleve claves de otros plugins (H-126).
$prefijo_meta = $wpdb->esc_like( '_convoca_publisher_' ) . '%';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $prefijo_meta ) );

// Los transients del plugin (incluidos los tokens de acceso de GMB y los avisos de cola)
// se guardan en options con prefijo `_transient_` y no los borraba el LIKE anterior.
$prefijo_transient = $wpdb->esc_like( '_transient_convoca_publisher_' ) . '%';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $prefijo_transient ) );
$prefijo_timeout = $wpdb->esc_like( '_transient_timeout_convoca_publisher_' ) . '%';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $prefijo_timeout ) );

// 3. Eliminar user meta (dismissed notices)
// `_` es comodín en LIKE: sin escapar, borraba claves que no eran del plugin (publisher#49).
$prefijo_notices = $wpdb->esc_like( 'convoca_publisher_dismiss_' ) . '%';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $prefijo_notices ) );

// 4. Eliminar tabla de cola de reintentos
$table = $wpdb->prefix . 'convoca_publisher_retry_queue';
$wpdb->query( "DROP TABLE IF EXISTS {$table}" );

// 5. Limpiar cron hooks
wp_clear_scheduled_hook( 'convoca_publisher_retry_failed_posts' );
wp_clear_scheduled_hook( 'convoca_publisher_retry_process' );
// Faltaban estos dos (`Scheduler::CRON_HOOK` y `Scheduler::SPACING_HOOK`): desinstalado en un
// WordPress limpio (09/10/2026) seguían en la lista de cron.
wp_clear_scheduled_hook( 'convoca_publisher_scheduled_publish' );
wp_clear_scheduled_hook( 'convoca_publisher_apply_spacing' );
// Faltaba el reintento de un evento concreto (`Scheduler::RETRY_EVENT_HOOK`): tras desinstalar
// seguía en la lista de cron del WordPress limpio (13/10/2026).
wp_clear_scheduled_hook( 'convoca_publisher_retry_event' );
// Y el de publicación asíncrona: también lo encontró la prueba de contrato (13/10/2026).
wp_clear_scheduled_hook( 'convoca_publisher_async_publish' );

// Y los perfiles de canal, que guardan los tokens cifrados: sin esto se quedaban en la base.
// Se borran TODAS las opciones del plugin, que casi todas guardan credenciales o ajustes suyos.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$prefijo_opciones           = $wpdb->esc_like( 'convoca_publisher_' ) . '%';
$convoca_publisher_opciones = $wpdb->get_col(
	$wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $prefijo_opciones )
);
foreach ( $convoca_publisher_opciones as $convoca_publisher_opcion ) {
	delete_option( $convoca_publisher_opcion );
}
