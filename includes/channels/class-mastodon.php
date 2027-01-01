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

class Mastodon implements ChannelInterface {

	public function get_id(): string {
		return 'mastodon';
	}

	public function get_name(): string {
		return __( 'Mastodon', 'convoca-publisher' );
	}

	public function is_available(): bool {
		return ! empty( Ajustes::texto( 'convoca_publisher_mastodon_token' ) ) && ! empty( Ajustes::texto( 'convoca_publisher_mastodon_server' ) );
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
		$token      = Ajustes::texto( 'convoca_publisher_mastodon_token' );
		$server     = rtrim( (string) Ajustes::texto( 'convoca_publisher_mastodon_server' ), '/' );
		$visibility = Ajustes::texto( 'convoca_publisher_mastodon_visibility', 'public' );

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

		$aviso_imagen = '';

		if ( ! empty( $image_url ) ) {
			$subida = self::subir_imagen( $server, $token, $image_url, $this->image_alt );

			if ( '' !== (string) $subida['id'] ) {
				$body['media_ids'] = array( $subida['id'] );
			} else {
				// Antes el fallo era mudo y el estado salía sin foto sin decir nada (publisher#116).
				$aviso_imagen = (string) $subida['aviso'];
			}
		}

		$response = wp_remote_post(
			"{$server}/api/v1/statuses",
			array(
				'headers' => array(
					'Authorization'   => "Bearer {$token}",
					'Content-Type'    => 'application/json',
					// Estable por entrada y cuenta: una clave nueva en cada llamada hacía que un
					// reintento publicara OTRA VEZ en vez de recuperar el estado ya creado
					// (publisher#115).
					'Idempotency-Key' => md5( $post_id . '|' . $server . '|' . (string) $body['status'] ),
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
			$exito = array(
				'success' => true,
				'post_id' => (string) $resp_body['id'],
				'url'     => $resp_body['url'] ?? '',
			);

			if ( '' !== $aviso_imagen ) {
				$exito['notice'] = $aviso_imagen;
			}

			return $exito;
		}

		$error = Respuestas::mensaje(
			$resp_body,
			__( 'Mastodon no ha explicado el fallo. Reintenta la publicación; si se repite, revisa las credenciales del canal en Ajustes.', 'convoca-publisher' )
		);
		return array(
			'success' => false,
			'error'   => $error,
		);
	}

	/**
	 * Tipo MIME y extensión de la imagen descargada.
	 *
	 * Antes se mandaba siempre como `image.jpg` / `image/jpeg`, aunque fuera un PNG o un WebP:
	 * Mastodon lo rechazaba y no se enteraba nadie (publisher#116).
	 *
	 * @param array<string, mixed> $bajada    Respuesta de la descarga.
	 * @param string               $image_url URL original.
	 * @return array{mime: string, extension: string}
	 */
	private static function tipo_de_imagen( array $bajada, string $image_url ): array {
		$cabecera = wp_remote_retrieve_header( $bajada, 'content-type' );
		$cabecera = is_array( $cabecera ) ? (string) reset( $cabecera ) : (string) $cabecera;
		$tipo     = '' !== $cabecera ? strtolower( trim( explode( ';', $cabecera )[0] ) ) : '';

		$permitidos = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' );

		if ( ! in_array( $tipo, $permitidos, true ) ) {
			$info = wp_getimagesize( $image_url );
			$tipo = is_array( $info ) && ! empty( $info['mime'] ) ? (string) $info['mime'] : 'image/jpeg';
		}

		$extensiones = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
		);

		return array(
			'mime'      => $tipo,
			'extension' => $extensiones[ $tipo ] ?? 'jpg',
		);
	}

	/**
	 * Cuerpo `multipart/form-data` de la subida.
	 *
	 * Con texto alternativo, Mastodon lo lee de la parte `description` (publisher#156).
	 *
	 * @param string               $boundary Frontera.
	 * @param array{mime: string, extension: string} $tipos Tipo y extensión.
	 * @param string               $cuerpo   Bytes de la imagen.
	 * @param string               $alt      Texto alternativo (vacío = no se manda).
	 * @return string
	 */
	private static function cuerpo_multipart( string $boundary, array $tipos, string $cuerpo, string $alt = '' ): string {
		$descripcion = '';

		if ( '' !== trim( $alt ) ) {
			$descripcion = "--{$boundary}\r\n"
				. 'Content-Disposition: form-data; name="description"' . "\r\n\r\n"
				. $alt . "\r\n";
		}

		return "--{$boundary}\r\n"
			. 'Content-Disposition: form-data; name="file"; filename="imagen.' . $tipos['extension'] . '"' . "\r\n"
			. "Content-Type: {$tipos['mime']}\r\n\r\n"
			. $cuerpo . "\r\n"
			. $descripcion
			. "--{$boundary}--";
	}

	/**
	 * Sube la imagen a Mastodon con su tipo real.
	 *
	 * @param string $server    Servidor.
	 * @param string $token     Token.
	 * @param string $image_url URL de la imagen.
	 * @param string $alt       Texto alternativo de la imagen (vacío = sin descripción).
	 * @return array{id: string, aviso: string}
	 */
	private static function subir_imagen( string $server, string $token, string $image_url, string $alt = '' ): array {
		$bajada = wp_safe_remote_get( $image_url, array( 'timeout' => 15 ) );

		if ( is_wp_error( $bajada ) || 200 !== (int) wp_remote_retrieve_response_code( $bajada ) ) {
			return array(
				'id'    => '',
				'aviso' => __( 'No se pudo descargar la imagen destacada: el estado sale sin foto.', 'convoca-publisher' ),
			);
		}

		$cuerpo   = (string) wp_remote_retrieve_body( $bajada );
		$tipos    = self::tipo_de_imagen( $bajada, $image_url );
		$boundary = wp_generate_password( 24, false );

		$respuesta = wp_remote_post(
			"{$server}/api/v2/media",
			array(
				'headers' => array(
					'Authorization' => "Bearer {$token}",
					'Content-Type'  => "multipart/form-data; boundary={$boundary}",
				),
				'body'    => self::cuerpo_multipart( $boundary, $tipos, $cuerpo, $alt ),
				'timeout' => 30,
			)
		);

		if ( is_wp_error( $respuesta ) ) {
			return array(
				'id'    => '',
				'aviso' => __( 'Mastodon no aceptó la imagen: el estado sale sin foto.', 'convoca-publisher' ),
			);
		}

		$datos = json_decode( (string) wp_remote_retrieve_body( $respuesta ), true );
		$id    = isset( $datos['id'] ) ? (string) $datos['id'] : '';

		return array(
			'id'    => $id,
			'aviso' => '' === $id ? __( 'Mastodon no devolvió la imagen subida: el estado sale sin foto.', 'convoca-publisher' ) : '',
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
		$token  = Ajustes::texto( 'convoca_publisher_mastodon_token' );
		$server = rtrim( Ajustes::texto( 'convoca_publisher_mastodon_server' ), '/' );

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

		$error_msg = $body['error'] ?? __( 'Mastodon no ha explicado el fallo. Reintenta la publicación; si se repite, revisa las credenciales del canal en Ajustes.', 'convoca-publisher' );
		return array(
			'success' => false,
			'message' => $error_msg,
		);
	}
}
