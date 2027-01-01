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
use ConvocaPublisher\Respuestas;

defined( 'ABSPATH' ) || exit;

class Twitter implements ChannelInterface {

	public function get_id(): string {
		return 'twitter';
	}

	public function get_name(): string {
		return __( 'Twitter / X', 'convoca-publisher' );
	}

	public function is_available(): bool {
		$bearer = Ajustes::texto( 'convoca_publisher_twitter_bearer_token' );
		return ! empty( $bearer );
	}

	/**
	 * Texto alternativo de la imagen que se va a subir (el `alt` de la Mediateca).
	 *
	 * @var string
	 */
	private string $image_alt = '';

	/**
	 * Deja puesto el texto alternativo de la imagen (publisher#156).
	 *
	 * @param string $alt Texto alternativo.
	 */
	public function set_image_alt( string $alt ): void {
		$this->image_alt = $alt;
	}

	public function publish( int $post_id, string $message, string $url, string $image_url = '' ): array {
		$bearer = Ajustes::texto( 'convoca_publisher_twitter_bearer_token' );

		if ( empty( $bearer ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Bearer token de Twitter no configurado.', 'convoca-publisher' ),
			);
		}

		$tweet_text = html_entity_decode( $message, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		// Si el mensaje ya trae el enlace, no se pega otra vez; y el recorte se calcula sobre lo
		// que de verdad se va a mandar, no sobre un enlace que ya estaba dentro.
		$falta    = \ConvocaPublisher\Platform_Rules::url_if_missing( $tweet_text, $url );
		$cola     = '' === $falta ? '' : ' ' . $falta;
		$completo = trim( $tweet_text . $cola );

		// Se envía entero si cabe en los 280 (con el peso que X da a los enlaces); si no, se
		// recorta por caracteres conservando el enlace, no por palabras (publisher#154).
		$tweet = \ConvocaPublisher\Platform_Rules::check( 'twitter', $completo )['fit']
			? $completo
			: \ConvocaPublisher\Platform_Rules::trim( 'twitter', $completo );

		$body = array( 'text' => $tweet );

		$aviso = '';

		if ( ! empty( $image_url ) ) {
			$media_id = $this->upload_media( $image_url, $bearer, $this->image_alt );
			if ( '' !== $media_id ) {
				$body['media'] = array( 'media_ids' => array( $media_id ) );
			} else {
				// Antes el fallo de la imagen era invisible y el tuit salía sin foto como si nada
				// (auditoría 2026-12, publisher#113).
				$aviso = __( 'El tuit salió sin imagen: no se pudo subir el adjunto.', 'convoca-publisher' );
			}
		}

		$response = wp_remote_post(
			'https://api.twitter.com/2/tweets',
			array(
				'headers' => array(
					'Authorization' => "Bearer {$bearer}",
					'Content-Type'  => 'application/json',
				),
				'body'    => (string) wp_json_encode( $body ),
				'timeout' => 30,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'error'   => $response->get_error_message(),
			);
		}

		$http_code = wp_remote_retrieve_response_code( $response );
		$resp_body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $http_code >= 200 && $http_code < 300 && isset( $resp_body['data']['id'] ) ) {
			$exito = array(
				'success' => true,
				'post_id' => (string) $resp_body['data']['id'],
			);

			if ( '' !== $aviso ) {
				$exito['notice'] = $aviso;
			}

			return $exito;
		}

		// El motivo de X, con la frase de qué hacer si es de credencial (publisher#151).
		$defecto = is_scalar( $resp_body['title'] ?? null ) && '' !== trim( (string) $resp_body['title'] )
			? (string) $resp_body['title']
			: __( 'X (Twitter) no ha explicado el fallo. Reintenta la publicación; si se repite, revisa las credenciales del canal en Ajustes.', 'convoca-publisher' );

		return array(
			'success' => false,
			'error'   => Respuestas::mensaje( $resp_body, $defecto ),
		);
	}

	/**
	 * Parte multipart del texto alternativo (`alt_text`) en la subida de la imagen.
	 *
	 * Sin alt (o en blanco) no se manda la parte: X no admite el campo vacío (publisher#156).
	 *
	 * @param string $boundary Separador del multipart.
	 * @param string $alt      Texto alternativo.
	 */
	private static function parte_alt( string $boundary, string $alt ): string {
		if ( '' === trim( $alt ) ) {
			return '';
		}

		return "--{$boundary}\r\n"
			. "Content-Disposition: form-data; name=\"alt_text\"\r\n\r\n"
			. $alt . "\r\n";
	}

	private function upload_media( string $image_url, string $bearer, string $alt = '' ): string {
		// La imagen viene de un campo del editor: sin validar, la URL podía apuntar a la red
		// interna (publisher#112, mismo caso que Mastodon).
		if ( ! wp_http_validate_url( $image_url ) ) {
			return '';
		}

		$image_data = wp_safe_remote_get( $image_url, array( 'timeout' => 15 ) );
		if ( is_wp_error( $image_data ) || wp_remote_retrieve_response_code( $image_data ) !== 200 ) {
			return '';
		}

		$boundary = wp_generate_password( 24, false );
		$body     = "--{$boundary}\r\n"
				. "Content-Disposition: form-data; name=\"media\"; filename=\"image.jpg\"\r\n"
				. "Content-Type: image/jpeg\r\n\r\n"
				. wp_remote_retrieve_body( $image_data ) . "\r\n"
				. self::parte_alt( $boundary, $alt )
				. "--{$boundary}--";

		// v2: la subida v1.1 exige OAuth 1.0a y un Bearer de aplicación no puede usarla
		// (publisher#113). `/2/media/upload` acepta el token de usuario con `media.write`.
		$response = wp_remote_post(
			'https://api.twitter.com/2/media/upload',
			array(
				'headers' => array(
					'Authorization' => "Bearer {$bearer}",
					'Content-Type'  => "multipart/form-data; boundary={$boundary}",
				),
				'body'    => $body,
				'timeout' => 30,
			)
		);

		if ( is_wp_error( $response ) ) {
			return '';
		}

		$result = json_decode( wp_remote_retrieve_body( $response ), true );

		return (string) ( $result['data']['id'] ?? $result['media_id_string'] ?? '' );
	}

	public function get_settings_fields(): array {
		return array(
			'convoca_publisher_twitter_bearer_token' => array(
				'title'       => __( 'Bearer Token (OAuth 2.0)', 'convoca-publisher' ),
				'type'        => 'password',
				'description' => __( 'Token OAuth 2.0 **de usuario** (no de aplicación) con permisos tweet.read, tweet.write y media.write: publicar y subir imágenes con un token de aplicación no funciona.', 'convoca-publisher' ),
			),
			'convoca_publisher_twitter_template'     => array(
				'title'       => __( 'Plantilla del tweet', 'convoca-publisher' ),
				'type'        => 'text',
				'description' => __( '{title}, {excerpt}, {url}, {hashtags}. Máximo 280 caracteres total. Por defecto: {title} {url}', 'convoca-publisher' ),
			),
		);
	}

	public function validate_settings( array $settings ): array {
		if ( empty( $settings['convoca_publisher_twitter_bearer_token'] ) ) {
			return array( __( 'El Bearer Token de Twitter es obligatorio.', 'convoca-publisher' ) );
		}
		return array();
	}

	public function verify_connection(): array {
		$bearer = Ajustes::texto( 'convoca_publisher_twitter_bearer_token' );

		if ( empty( $bearer ) ) {
			return array(
				'success' => false,
				'message' => __( 'Bearer Token de Twitter no configurado.', 'convoca-publisher' ),
			);
		}

		$resp = wp_remote_get(
			'https://api.twitter.com/2/users/me',
			array(
				'headers' => array(
					'Authorization' => "Bearer {$bearer}",
				),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $resp ) ) {
			return array(
				'success' => false,
				'message' => __( 'Error de conexión: ', 'convoca-publisher' ) . $resp->get_error_message(),
			);
		}

		$body      = json_decode( wp_remote_retrieve_body( $resp ), true );
		$http_code = wp_remote_retrieve_response_code( $resp );

		if ( $http_code >= 200 && $http_code < 300 && isset( $body['data']['id'] ) ) {
			$username = $body['data']['username'] ?? 'desconocido';
			return array(
				'success' => true,
				'message' => sprintf(
					/* translators: %s: Twitter/X username */
					__( '✅ Conexión correcta. Usuario: @%s', 'convoca-publisher' ),
					$username
				),
			);
		}

		$error_msg = $body['title'] ?? $body['detail'] ?? __( 'X (Twitter) no ha explicado el fallo. Reintenta la publicación; si se repite, revisa las credenciales del canal en Ajustes.', 'convoca-publisher' );
		return array(
			'success' => false,
			'message' => $error_msg,
		);
	}
}
