<?php

/**
 * Convoca Publisher
 *
 * @package    Convoca\Publisher
 * @subpackage Channels
 *
 * @copyright  Copyright (C) 2026 Jose Carlos Nieto Ramos
 * @license    GPL-2.0-or-later
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 */

namespace ConvocaPublisher\Channels;

use ConvocaPublisher\Ajustes;

defined( 'ABSPATH' ) || exit;

class Telegram implements ChannelInterface {

	public function get_id(): string {
		return 'telegram';
	}

	public function get_name(): string {
		return __( 'Telegram', 'convoca-publisher' );
	}

	public function is_available(): bool {
		return ! empty( Ajustes::texto( 'convoca_publisher_telegram_token' ) ) && ! empty( Ajustes::texto( 'convoca_publisher_telegram_chat_id' ) );
	}

	/**
	 * Etiquetas que Telegram admite en `parse_mode=HTML`.
	 *
	 * @return array<string, array<string, bool>>
	 */
	private static function etiquetas_permitidas(): array {
		return array(
			'b'          => array(),
			'strong'     => array(),
			'i'          => array(),
			'em'         => array(),
			'u'          => array(),
			'ins'        => array(),
			's'          => array(),
			'strike'     => array(),
			'del'        => array(),
			'code'       => array(),
			'pre'        => array(),
			'blockquote' => array(),
			'br'         => array(),
			'a'          => array( 'href' => true ),
			'span'       => array( 'class' => true ),
		);
	}

	public function publish( int $post_id, string $message, string $url, string $image_url = '', string $image_alt = '' ): array {
		$token   = Ajustes::texto( 'convoca_publisher_telegram_token' );
		$chat_id = Ajustes::texto( 'convoca_publisher_telegram_chat_id' );

		if ( empty( $token ) || empty( $chat_id ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Token o Chat ID de Telegram no configurados.', 'convoca-publisher' ),
			);
		}

		// `html_entity_decode` convierte `&lt;script&gt;` en una etiqueta viva, y con
		// `parse_mode=HTML` Telegram la interpreta: se decodifica y se deja pasar solo lo que
		// Telegram admite (publisher#119).
		$text  = wp_kses( html_entity_decode( $message ), self::etiquetas_permitidas() );
		$falta = \ConvocaPublisher\Platform_Rules::url_if_missing( $message, $url );
		if ( '' !== $falta ) {
			$text .= "\n\n" . $falta;
		}

		// Ojo: `get_option($clave, 'HTML')` devuelve la cadena vacía si la opción EXISTE vacía, no
		// el valor por defecto. Con eso, Telegram recibía `<b>` como texto y se veía la etiqueta en
		// el mensaje. Una opción vacía aquí significa «lo de siempre», que es HTML.
		// Lista blanca: Telegram solo acepta estos tres; cualquier otro valor hace que rechace el
		// envío (publisher#118).
		$parse_mode = Ajustes::texto( 'convoca_publisher_telegram_parse_mode', 'HTML' );
		if ( ! in_array( $parse_mode, array( 'HTML', 'Markdown', 'MarkdownV2' ), true ) ) {
			$parse_mode = 'HTML';
		}
		$body = array(
			'chat_id'                  => $chat_id,
			'text'                     => mb_substr( $text, 0, 4096 ),
			'parse_mode'               => $parse_mode,
			'disable_web_page_preview' => false,
		);

		if ( ! empty( $image_url ) ) {
			$response = wp_remote_post(
				"https://api.telegram.org/bot{$token}/sendPhoto",
				array(
					'body'    => array(
						'chat_id'    => $chat_id,
						'photo'      => $image_url,
						'caption'    => mb_substr( $text, 0, 1024 ),
						'parse_mode' => $parse_mode,
					),
					'timeout' => 30,
				)
			);
		} else {
			$response = wp_remote_post(
				"https://api.telegram.org/bot{$token}/sendMessage",
				array(
					'body'    => $body,
					'timeout' => 30,
				)
			);
		}

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'error'   => \ConvocaPublisher\Secrets::redact( (string) $response->get_error_message() ),
			);
		}

		// El cuerpo puede no ser JSON y `result` puede no venir: indexarlo a ciegas daba un warning y
		// devolvía un entero en un campo que la interfaz declara como texto (publisher#122).
		$resp_body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $resp_body ) ) {
			$resp_body = array();
		}

		if ( ! empty( $resp_body['ok'] ) && isset( $resp_body['result'] ) && is_array( $resp_body['result'] ) ) {
			return array(
				'success' => true,
				// `message_id` es un número en la API y el contrato pide texto: se convierte aquí y no
				// en cada sitio que lo lea.
				'post_id' => (string) ( $resp_body['result']['message_id'] ?? '' ),
			);
		}

		$descripcion = $resp_body['description'] ?? '';

		if ( ! is_scalar( $descripcion ) || '' === (string) $descripcion ) {
			$descripcion = __( 'Telegram no ha explicado el fallo. Reintenta la publicacion; si se repite, revisa las credenciales del canal en Ajustes.', 'convoca-publisher' );
		}

		return array(
			'success' => false,
			'error'   => \ConvocaPublisher\Secrets::redact( (string) $descripcion ),
		);
	}

	public function get_settings_fields(): array {
		return array(
			'convoca_publisher_telegram_token'      => array(
				'title'       => __( 'Token del Bot', 'convoca-publisher' ),
				'type'        => 'password',
				'description' => __( 'Token del bot de Telegram (de @BotFather).', 'convoca-publisher' ),
			),
			'convoca_publisher_telegram_chat_id'    => array(
				'title'       => __( 'Chat ID', 'convoca-publisher' ),
				'type'        => 'text',
				'description' => __( 'ID del canal o grupo (negativo para grupos).', 'convoca-publisher' ),
			),
			'convoca_publisher_telegram_parse_mode' => array(
				'title'       => __( 'Modo de parseo', 'convoca-publisher' ),
				'type'        => 'text',
				'description' => __( 'HTML o Markdown (por defecto HTML).', 'convoca-publisher' ),
			),
			'convoca_publisher_telegram_template'   => array(
				'title'       => __( 'Plantilla del mensaje', 'convoca-publisher' ),
				'type'        => 'text',
				'description' => __( '{title}, {excerpt}, {url}, {hashtags}. Por defecto: {title} — {url} {hashtags}', 'convoca-publisher' ),
			),
		);
	}

	public function validate_settings( array $settings ): array {
		$errors = array();
		if ( empty( $settings['convoca_publisher_telegram_token'] ) ) {
			$errors[] = __( 'El token de Telegram es obligatorio.', 'convoca-publisher' );
		}
		if ( empty( $settings['convoca_publisher_telegram_chat_id'] ) ) {
			$errors[] = __( 'El Chat ID de Telegram es obligatorio.', 'convoca-publisher' );
		}
		return $errors;
	}

	public function verify_connection(): array {
		$token   = Ajustes::texto( 'convoca_publisher_telegram_token' );
		$chat_id = Ajustes::texto( 'convoca_publisher_telegram_chat_id' );

		if ( empty( $token ) || empty( $chat_id ) ) {
			return array(
				'success' => false,
				'message' => __( 'Token o Chat ID no configurados.', 'convoca-publisher' ),
			);
		}

		$resp = wp_remote_get( "https://api.telegram.org/bot{$token}/getMe", array( 'timeout' => 15 ) );

		if ( is_wp_error( $resp ) ) {
			return array(
				'success' => false,
				'message' => __( 'Error de conexión: ', 'convoca-publisher' ) . $resp->get_error_message(),
			);
		}

		$body = json_decode( wp_remote_retrieve_body( $resp ), true );

		if ( $body['ok'] ?? false ) {
			$username = $body['result']['username'] ?? 'desconocido';
			return array(
				'success' => true,
				'message' => sprintf(
					/* translators: %s: Telegram bot username */
					__( '✅ Conexión correcta. Bot: @%s', 'convoca-publisher' ),
					$username
				),
			);
		}

		return array(
			'success' => false,
			'message' => $body['description'] ?? __( 'Telegram no ha explicado el fallo. Reintenta la publicacion; si se repite, revisa las credenciales del canal en Ajustes.', 'convoca-publisher' ),
		);
	}
}
