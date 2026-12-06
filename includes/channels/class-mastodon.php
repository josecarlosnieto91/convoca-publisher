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

defined( 'ABSPATH' ) || exit;

class Mastodon implements ChannelInterface {

	public function get_id(): string {
		return 'mastodon';
	}

	public function get_name(): string {
		return __( 'Mastodon', 'convoca-publisher' );
	}

	public function is_available(): bool {
		return ! empty( get_option( 'convoca_publisher_mastodon_token', '' ) ) && ! empty( get_option( 'convoca_publisher_mastodon_server', '' ) );
	}

	public function publish( int $post_id, string $message, string $url, string $image_url = '' ): array {
		$token      = get_option( 'convoca_publisher_mastodon_token', '' );
		$server     = rtrim( (string) get_option( 'convoca_publisher_mastodon_server', '' ), '/' );
		$visibility = (string) get_option( 'convoca_publisher_mastodon_visibility', 'public' );

		if ( empty( $token ) || empty( $server ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Token o servidor de Mastodon no configurados.', 'convoca-publisher' ),
			);
		}

		// El servidor se escribe a mano en Ajustes y decide a dónde van TODAS las peticiones con el
		// token: sin validar, un valor apuntando a la red interna convertía el canal en un SSRF
		// (publisher#117). Se exige HTTPS y destino público.
		if ( ! \ConvocaPublisher\Platform_Rules::url_segura( $server ) ) {
			return array(
				'success' => false,
				'error'   => __( 'El servidor de Mastodon no es una URL HTTPS pública válida.', 'convoca-publisher' ),
			);
		}

		// Mastodon solo admite estos cuatro valores (publisher#118).
		if ( ! in_array( $visibility, array( 'public', 'unlisted', 'private', 'direct' ), true ) ) {
			$visibility = 'public';
		}

		$text  = html_entity_decode( $message );
		$falta = \ConvocaPublisher\Platform_Rules::url_if_missing( $message, $url );
		if ( '' !== $falta ) {
			$text .= "\n\n" . $falta;
		}

		$body = array(
			'status'     => mb_substr( $text, 0, 500 ),
			'visibility' => $visibility,
		);

		// La imagen llega de un campo del editor: `wp_http_validate_url` rechaza esquemas raros,
		// puertos no estándar y destinos privados o de bucle local (auditoría 2026-12, publisher#112).
		if ( ! empty( $image_url ) && ! wp_http_validate_url( $image_url ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- aviso de seguridad.
			error_log( 'Convoca Publisher: imagen descartada por URL no permitida en Mastodon.' );
			$image_url = '';
		}

		if ( ! empty( $image_url ) ) {
			$image_data = wp_safe_remote_get( $image_url, array( 'timeout' => 15 ) );
			if ( ! is_wp_error( $image_data ) && wp_remote_retrieve_response_code( $image_data ) === 200 ) {
				$boundary   = wp_generate_password( 24, false );
				$media_body = "--{$boundary}\r\n"
					. 'Content-Disposition: form-data; name="file"; filename="image.jpg"' . "\r\n"
					. "Content-Type: image/jpeg\r\n\r\n"
					. wp_remote_retrieve_body( $image_data ) . "\r\n"
					. "--{$boundary}--";

				$media_resp = wp_remote_post(
					"{$server}/api/v2/media",
					array(
						'headers' => array(
							'Authorization' => "Bearer {$token}",
							'Content-Type'  => "multipart/form-data; boundary={$boundary}",
						),
						'body'    => $media_body,
						'timeout' => 30,
					)
				);

				if ( ! is_wp_error( $media_resp ) ) {
					$media_data = json_decode( wp_remote_retrieve_body( $media_resp ), true );
					if ( ! empty( $media_data['id'] ) ) {
						$body['media_ids'] = array( $media_data['id'] );
					}
				}
			}
		}

		$response = wp_remote_post(
			"{$server}/api/v1/statuses",
			array(
				'headers' => array(
					'Authorization'   => "Bearer {$token}",
					'Content-Type'    => 'application/json',
					'Idempotency-Key' => wp_generate_password( 32, false ),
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

		$resp_body = json_decode( wp_remote_retrieve_body( $response ), true );
		$http_code = wp_remote_retrieve_response_code( $response );

		if ( $http_code >= 200 && $http_code < 300 && isset( $resp_body['id'] ) ) {
			return array(
				'success' => true,
				'post_id' => $resp_body['id'],
				'url'     => $resp_body['url'] ?? '',
			);
		}

		$error = $resp_body['error'] ?? __( 'Mastodon no ha explicado el fallo. Reintenta la publicacion; si se repite, revisa las credenciales del canal en Ajustes.', 'convoca-publisher' );
		return array(
			'success' => false,
			'error'   => $error,
		);
	}

	public function get_settings_fields(): array {
		return array(
			'convoca_publisher_mastodon_server'     => array(
				'title'       => __( 'Servidor', 'convoca-publisher' ),
				'type'        => 'text',
				'description' => __( 'Ej: https://mastodon.social', 'convoca-publisher' ),
			),
			'convoca_publisher_mastodon_token'      => array(
				'title'       => __( 'Access Token', 'convoca-publisher' ),
				'type'        => 'password',
				'description' => __( 'Token de acceso de Mastodon (Desarrollo → Nuevo token → write:statuses).', 'convoca-publisher' ),
			),
			'convoca_publisher_mastodon_visibility' => array(
				'title'       => __( 'Visibilidad', 'convoca-publisher' ),
				'type'        => 'text',
				'description' => __( 'public, unlisted, private, direct (por defecto public).', 'convoca-publisher' ),
			),
			'convoca_publisher_mastodon_template'   => array(
				'title'       => __( 'Plantilla del mensaje', 'convoca-publisher' ),
				'type'        => 'text',
				'description' => __( '{title}, {excerpt}, {url}, {hashtags}. Máximo 500 caracteres. Por defecto: {title} — {url} {hashtags}', 'convoca-publisher' ),
			),
		);
	}

	public function validate_settings( array $settings ): array {
		$errors = array();
		if ( empty( $settings['convoca_publisher_mastodon_token'] ) ) {
			$errors[] = __( 'El token de Mastodon es obligatorio.', 'convoca-publisher' );
		}
		if ( empty( $settings['convoca_publisher_mastodon_server'] ) ) {
			$errors[] = __( 'El servidor de Mastodon es obligatorio.', 'convoca-publisher' );
		}
		return $errors;
	}

	public function verify_connection(): array {
		$token  = get_option( 'convoca_publisher_mastodon_token', '' );
		$server = rtrim( get_option( 'convoca_publisher_mastodon_server', '' ), '/' );

		if ( empty( $token ) || empty( $server ) ) {
			return array(
				'success' => false,
				'message' => __( 'Token o servidor de Mastodon no configurados.', 'convoca-publisher' ),
			);
		}

		$resp = wp_remote_get(
			"{$server}/api/v1/accounts/verify_credentials",
			array(
				'headers' => array(
					'Authorization' => "Bearer {$token}",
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

		if ( $http_code >= 200 && $http_code < 300 && isset( $body['id'] ) ) {
			$acct = $body['acct'] ?? $body['username'] ?? 'desconocido';
			return array(
				'success' => true,
				'message' => sprintf(
					/* translators: %s: Mastodon account handle */
					__( '✅ Conexión correcta. Cuenta: @%s', 'convoca-publisher' ),
					$acct
				),
			);
		}

		$error_msg = $body['error'] ?? __( 'Mastodon no ha explicado el fallo. Reintenta la publicacion; si se repite, revisa las credenciales del canal en Ajustes.', 'convoca-publisher' );
		return array(
			'success' => false,
			'message' => $error_msg,
		);
	}
}
