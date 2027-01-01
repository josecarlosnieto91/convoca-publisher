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

class Facebook implements ChannelInterface {

	public function get_id(): string {
		return 'facebook';
	}

	public function get_name(): string {
		return __( 'Facebook / Instagram', 'convoca-publisher' );
	}

	public function is_available(): bool {
		$token   = $this->get_token();
		$page_id = $this->get_page_id();
		return ! empty( $token ) && ! empty( $page_id );
	}

	public function publish( int $post_id, string $message, string $url, string $image_url = '' ): array {
		$token   = $this->get_token();
		$page_id = $this->get_page_id();

		if ( empty( $token ) || empty( $page_id ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Token o Page ID no configurados.', 'convoca-publisher' ),
			);
		}

		// Idempotencia por entrada y página: si el muro ya se publicó, reintentar (porque falló
		// Instagram o porque el cron repitió) no puede volver a llamar a `/feed`. Antes se
		// duplicaba la publicación (auditoría 2026-12, publisher#94).
		$clave_muro = '_convoca_publisher_fb_' . md5( (string) $page_id ) . '_post_id';
		$muro_id    = (string) get_post_meta( $post_id, $clave_muro, true );

		$api_url = 'https://graph.facebook.com/v22.0/' . rawurlencode( $page_id ) . '/feed';

		$data = array(
			'message'      => $message,
			'link'         => $url,
			'access_token' => $token,
		);

		// La imagen la descargan Meta y Google desde SUS servidores: si la URL apunta a la red
		// interna, es un SSRF indirecto y además el enlace no le sirve a nadie (publisher#100).
		if ( ! empty( $image_url ) && \ConvocaPublisher\Platform_Rules::url_segura( $image_url ) ) {
			$data['picture'] = $image_url;
		}

		if ( '' === $muro_id ) {
			$response = wp_remote_post(
				$api_url,
				array(
					'body'    => $data,
					'timeout' => 30,
				)
			);

			if ( is_wp_error( $response ) ) {
				return array(
					'success' => false,
					'error'   => \ConvocaPublisher\Crypto::redactar( (string) $response->get_error_message() ),
				);
			}

			$body      = json_decode( wp_remote_retrieve_body( $response ), true );
			$http_code = wp_remote_retrieve_response_code( $response );

			if ( $http_code < 200 || $http_code >= 300 || ! isset( $body['id'] ) ) {
				// El motivo de Meta se pasa por Respuestas::mensaje(): si es de credencial, añade
				// en castellano qué hacer (publisher#151).
				return array(
					'success' => false,
					'error'   => Respuestas::mensaje(
						$body,
						__( 'Meta no ha explicado el fallo. Reintenta la publicación; si se repite, revisa las credenciales del canal en Ajustes.', 'convoca-publisher' )
					),
				);
			}

			$muro_id = (string) $body['id'];
			update_post_meta( $post_id, $clave_muro, $muro_id );
		} else {
			$body = array( 'id' => $muro_id );
		}

		// El muro ya está publicado. Instagram va DESPUÉS y por su cuenta: si falla, esto
		// sigue siendo un envío correcto —reintentarlo duplicaría la publicación en
		// Facebook— y lo que se hace es contarlo.
		$redes = 'facebook';
		$aviso = '';

		$ya_instagram = '' !== (string) get_post_meta( $post_id, '_convoca_publisher_ig_post_id', true );

		if ( $this->instagram_linked() && $ya_instagram ) {
			// Ya se publicó en Instagram en un intento anterior: no se repite.
			$redes .= '+instagram';
		} elseif ( $this->instagram_linked() ) {
			$instagram = $this->publish_instagram( $message, $image_url );

			if ( ! empty( $instagram['success'] ) ) {
				update_post_meta( $post_id, '_convoca_publisher_ig_post_id', '1' );
				$redes .= '+instagram';
			} else {
				$aviso = sprintf(
					/* translators: %s: motivo por el que no se pudo publicar en Instagram */
					__( 'Instagram: %s', 'convoca-publisher' ),
					(string) ( $instagram['error'] ?? '' )
				);
			}
		}

		return array(
			'success'  => true,
			// El contrato de la interfaz pide texto: la API devuelve un id que puede ser numérico (publisher#122).
			'post_id'  => (string) ( is_array( $body ) ? ( $body['id'] ?? '' ) : '' ),
			'networks' => $redes,
			'notice'   => $aviso,
		);
	}

	/**
	 * Publica en Instagram: primero el contenedor de medios, después la publicación.
	 *
	 * Instagram exige imagen en toda publicación, así que sin imagen destacada no se
	 * intenta: se dice por qué en vez de mandar una petición que Meta va a rechazar.
	 *
	 * Los pies de foto se recortan al valor de reserva del plugin (2000) porque el límite
	 * exacto de Meta no aparece en la documentación consultada (2026-09-11) y prefiero
	 * quedarme corto que perder la publicación.
	 *
	 * @param string $message   Texto ya montado.
	 * @param string $image_url Imagen destacada (vacío = no hay).
	 * @return array{success: bool, error?: string}
	 */
	private function publish_instagram( string $message, string $image_url ): array {
		$ig_id = (string) Ajustes::texto( 'convoca_publisher_instagram_business_id' );
		$token = $this->get_token();

		if ( '' === $ig_id ) {
			return array(
				'success' => false,
				'error'   => __( 'falta el ID de la cuenta', 'convoca-publisher' ),
			);
		}

		if ( '' === $image_url ) {
			return array(
				'success' => false,
				'error'   => __( 'la entrada no tiene imagen destacada, y Instagram no admite publicaciones sin imagen', 'convoca-publisher' ),
			);
		}

		// Meta descarga la imagen desde SUS servidores: una URL que no sea pública y HTTPS no vale
		// (publisher#100).
		if ( ! \ConvocaPublisher\Platform_Rules::url_segura( $image_url ) ) {
			return array(
				'success' => false,
				'error'   => __( 'la imagen destacada no es una URL pública por HTTPS: Instagram no puede descargarla', 'convoca-publisher' ),
			);
		}

		$limite     = \ConvocaPublisher\Platform_Rules::limit( 'instagram' );
		$pie        = mb_substr( $message, 0, $limite );
		$contenedor = wp_remote_post(
			'https://graph.facebook.com/v22.0/' . rawurlencode( (string) $ig_id ) . '/media',
			array(
				'timeout' => 30,
				'body'    => array(
					'image_url'    => $image_url,
					'caption'      => $pie,
					'access_token' => $token,
				),
			)
		);

		if ( is_wp_error( $contenedor ) ) {
			return array(
				'success' => false,
				'error'   => $contenedor->get_error_message(),
			);
		}

		$cuerpo = json_decode( wp_remote_retrieve_body( $contenedor ), true );
		$codigo = wp_remote_retrieve_response_code( $contenedor );
		$id     = (string) ( $cuerpo['id'] ?? '' );

		if ( $codigo < 200 || $codigo >= 300 || '' === $id ) {
			return array(
				'success' => false,
				'error'   => Respuestas::mensaje( $cuerpo, __( 'Meta no confirmó la publicación', 'convoca-publisher' ) ),
			);
		}

		$publicacion = wp_remote_post(
			'https://graph.facebook.com/v22.0/' . rawurlencode( (string) $ig_id ) . '/media_publish',
			array(
				'timeout' => 30,
				'body'    => array(
					'creation_id'  => $id,
					'access_token' => $token,
				),
			)
		);

		if ( is_wp_error( $publicacion ) ) {
			return array(
				'success' => false,
				'error'   => $publicacion->get_error_message(),
			);
		}

		$respuesta = json_decode( wp_remote_retrieve_body( $publicacion ), true );
		$estado    = wp_remote_retrieve_response_code( $publicacion );

		if ( $estado < 200 || $estado >= 300 || empty( $respuesta['id'] ) ) {
			return array(
				'success' => false,
				'error'   => Respuestas::mensaje( $respuesta, __( 'Meta no confirmó la publicación', 'convoca-publisher' ) ),
			);
		}

		return array( 'success' => true );
	}

	public function get_settings_fields(): array {
		return array(
			'convoca_publisher_facebook_token'        => array(
				'title'       => __( 'Token de Acceso (Page Access Token)', 'convoca-publisher' ),
				'type'        => 'password',
				'description' => __( 'Token de página de Facebook con permisos pages_manage_posts y pages_read_engagement.', 'convoca-publisher' ),
			),
			'convoca_publisher_facebook_page_id'      => array(
				'title'       => __( 'ID de la Página de Facebook', 'convoca-publisher' ),
				'type'        => 'text',
				'description' => __( 'ID numérico de tu página de Facebook.', 'convoca-publisher' ),
			),
			'convoca_publisher_instagram_business_id' => array(
				'title'       => __( 'ID de Instagram Business (opcional)', 'convoca-publisher' ),
				'type'        => 'text',
				'description' => __( 'ID de la cuenta profesional de Instagram vinculada a la Página. Con esto se comprueba el permiso y la cuota, Se publica en ella con la API (contenedor y publicación) además del muro de la Página. Instagram exige imagen: sin imagen destacada, esa publicación se salta y se dice en el historial.', 'convoca-publisher' ),
			),
			// Plantilla de mensaje específica para este canal
			'convoca_publisher_facebook_template'     => array(
				'title'       => __( 'Plantilla del mensaje', 'convoca-publisher' ),
				'type'        => 'text',
				'description' => __( '{title}, {excerpt}, {url}, {hashtags}, {date}, {author}. Por defecto: {title} — {url} {hashtags}', 'convoca-publisher' ),
			),
		);
	}

	public function validate_settings( array $settings ): array {
		$errors = array();
		if ( empty( $settings['convoca_publisher_facebook_token'] ) ) {
			$errors[] = __( 'El token de Facebook es obligatorio.', 'convoca-publisher' );
		}
		if ( empty( $settings['convoca_publisher_facebook_page_id'] ) ) {
			$errors[] = __( 'El ID de página de Facebook es obligatorio.', 'convoca-publisher' );
		}
		return $errors;
	}

	public function get_token(): string {
		return Ajustes::texto( 'convoca_publisher_facebook_token' );
	}

	private function get_page_id(): string {
		return Ajustes::texto( 'convoca_publisher_facebook_page_id' );
	}

	private function instagram_linked(): bool {
		return ! empty( Ajustes::texto( 'convoca_publisher_instagram_business_id' ) );
	}

	/**
	 * Estado de la cuenta de Instagram vinculada a la Página.
	 *
	 * Se le pregunta a la **Página** por su cuenta de Instagram vinculada, no a la cuenta por su
	 * cuota de publicación: el campo `content_publishing_limit` ya no existe en la API y Meta
	 * responde «(#100) Tried accessing nonexisting field», con lo que la comprobación avisaba de
	 * un fallo que no existía y tapaba el estado real.
	 *
	 * La respuesta de la Página es además la fuente fiable del **ID** de la cuenta, que es lo que
	 * necesita la publicación: si el ID configurado no es ese, se dice AQUÍ, con el correcto, en
	 * vez de descubrirlo con una publicación perdida.
	 *
	 * @return string Una frase para la pantalla, ya traducida.
	 */
	private function instagram_state(): string {
		$page_id = $this->get_page_id();

		// El token en la cabecera, no en la URL: en la query acaba en los logs de proxy y
		// del servidor (H-124, igual que en `verify_connection()`).
		$resp = wp_remote_get(
			'https://graph.facebook.com/v22.0/' . rawurlencode( (string) $page_id ) . '?fields=instagram_business_account{username}',
			array(
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'Bearer ' . $this->get_token() ),
			)
		);

		if ( is_wp_error( $resp ) ) {
			return sprintf(
				/* translators: %s: error message */
				__( '❌ Instagram: no se pudo preguntar a Meta (%s)', 'convoca-publisher' ),
				$resp->get_error_message()
			);
		}

		$body = json_decode( wp_remote_retrieve_body( $resp ), true );
		$code = wp_remote_retrieve_response_code( $resp );

		if ( $code < 200 || $code >= 300 ) {
			return sprintf(
				/* translators: %s: error message from Meta */
				__( '❌ Instagram: Meta respondió con un error (%s)', 'convoca-publisher' ),
				$body['error']['message'] ?? $code
			);
		}

		$cuenta = $body['instagram_business_account'] ?? array();

		if ( empty( $cuenta['id'] ) ) {
			return __( '⚠️ Instagram: la página no tiene ninguna cuenta de Instagram vinculada.', 'convoca-publisher' );
		}

		$real     = (string) $cuenta['id'];
		$usuario  = (string) ( $cuenta['username'] ?? '' );
		$guardado = (string) Ajustes::texto( 'convoca_publisher_instagram_business_id' );

		if ( '' !== $guardado && $guardado !== $real ) {
			return sprintf(
				/* translators: 1: configured account ID, 2: correct account ID */
				__( '❌ Instagram: el ID configurado (%1$s) no es el de la cuenta vinculada a la página. El correcto es %2$s.', 'convoca-publisher' ),
				$guardado,
				$real
			);
		}

		return sprintf(
			/* translators: 1: Instagram username, 2: Instagram account ID */
			__( '✅ Instagram: cuenta vinculada @%1$s (%2$s). Se publica por la API: primero el contenedor y luego la publicación, además del muro de la Página.', 'convoca-publisher' ),
			'' !== $usuario ? $usuario : __( 'sin nombre de usuario', 'convoca-publisher' ),
			$real
		);
	}

	public function verify_connection(): array {
		$token   = $this->get_token();
		$page_id = $this->get_page_id();

		if ( empty( $token ) || empty( $page_id ) ) {
			return array(
				'success' => false,
				'message' => __( 'Token o Page ID no configurados.', 'convoca-publisher' ),
			);
		}

		// El token va en la cabecera, no en la URL: en la query acaba en logs de proxy y se rompe
		// con caracteres reservados (auditoría 2026-12, publisher#93).
		$resp = wp_remote_get(
			'https://graph.facebook.com/v22.0/' . rawurlencode( (string) $page_id ) . '?fields=name',
			array(
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'Bearer ' . $token ),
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

		if ( $http_code >= 200 && $http_code < 300 && isset( $body['name'] ) ) {
			$msg = sprintf(
				/* translators: %s: Facebook page name */
				__( '✅ Conexión correcta. Página: %s', 'convoca-publisher' ),
				$body['name']
			);
			if ( $this->instagram_linked() ) {
				// No basta con que el campo tenga algo: se le pregunta a Meta. Si el ID no
				// responde o el token no trae `instagram_content_publish`, hay que saberlo AQUÍ
				// y no descubrirlo con una publicación perdida.
				$msg .= ' | ' . $this->instagram_state();
			}

			return array(
				'success' => true,
				'message' => $msg,
			);
		}

		$error_msg = $body['error']['message'] ?? __( 'Meta no ha explicado el fallo. Reintenta la publicación; si se repite, revisa las credenciales del canal en Ajustes.', 'convoca-publisher' );
		return array(
			'success' => false,
			'message' => $error_msg,
		);
	}
}
