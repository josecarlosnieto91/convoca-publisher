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

class Linkedin implements ChannelInterface {

	public function get_id(): string {
		return 'linkedin';
	}

	public function get_name(): string {
		return __( 'LinkedIn', 'convoca-publisher' );
	}

	public function is_available(): bool {
		return ! empty( Ajustes::texto( 'convoca_publisher_linkedin_token' ) ) && ! empty( Ajustes::texto( 'convoca_publisher_linkedin_urn' ) );
	}

	public function publish( int $post_id, string $message, string $url, string $image_url = '', string $image_alt = '' ): array {
		$token = Ajustes::texto( 'convoca_publisher_linkedin_token' );
		$urn   = Ajustes::texto( 'convoca_publisher_linkedin_urn' );

		if ( empty( $token ) || empty( $urn ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Token o URN de LinkedIn no configurados.', 'convoca-publisher' ),
			);
		}

		$body = array(
			'author'          => $urn,
			'lifecycleState'  => 'PUBLISHED',
			'specificContent' => array(
				'com.linkedin.ugc.ShareContent' => array(
					'shareCommentary'    => array(
						'text' => mb_substr( $message, 0, 3000 ), // por caracteres, no por bytes (publisher#120).
					),
					'shareMediaCategory' => 'ARTICLE',
				),
			),
			'visibility'      => array(
				'com.linkedin.ugc.MemberNetworkVisibility' => 'PUBLIC',
			),
		);

		// `originalUrl` solo si es una URL pública: un valor cualquiera hace que LinkedIn rechace
		// la publicación entera (publisher#121).
		if ( \ConvocaPublisher\Platform_Rules::url_segura( $url ) ) {
			$body['specificContent']['com.linkedin.ugc.ShareContent']['media'][] = array(
				'status'      => 'READY',
				'description' => array(
					'text' => mb_substr( wp_trim_words( $message, 30 ), 0, 256 ),
				),
				'originalUrl' => $url,
			);
		}

		$response = wp_remote_post(
			'https://api.linkedin.com/v2/ugcPosts',
			array(
				'headers' => array(
					'Authorization'             => "Bearer {$token}",
					'Content-Type'              => 'application/json',
					'X-Restli-Protocol-Version' => '2.0.0',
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
		$body_resp = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $http_code >= 200 && $http_code < 300 ) {
			$activity = $body_resp['id'] ?? '';
			return array(
				'success' => true,
				'post_id' => $activity,
			);
		}

		// El mensaje lo escribe LinkedIn: puede ser un array o traer HTML. Se extrae como texto una
		// sola vez y sale redactado, porque la URL de la llamada lleva el token (publisher#123).
		$error = Respuestas::mensaje(
			$body_resp,
			__( 'LinkedIn no ha explicado el fallo. Reintenta la publicacion; si se repite, revisa las credenciales del canal en Ajustes.', 'convoca-publisher' )
		);
		return array(
			'success' => false,
			'error'   => $error,
		);
	}

	public function get_settings_fields(): array {
		return array(
			'convoca_publisher_linkedin_token'    => array(
				'title'       => __( 'Access Token (OAuth 2.0)', 'convoca-publisher' ),
				'type'        => 'password',
				'description' => __( 'Token de LinkedIn con permisos w_organization_social o w_member_social.', 'convoca-publisher' ),
			),
			'convoca_publisher_linkedin_urn'      => array(
				'title'       => __( 'URN de perfil/página', 'convoca-publisher' ),
				'type'        => 'text',
				'description' => __( 'Ej: urn:li:person:abc123 o urn:li:organization:xyz456', 'convoca-publisher' ),
			),
			'convoca_publisher_linkedin_template' => array(
				'title'       => __( 'Plantilla del mensaje', 'convoca-publisher' ),
				'type'        => 'text',
				'description' => __( '{title}, {excerpt}, {url}, {hashtags}, {date}, {author}. LinkedIn usa ARTICLE format.', 'convoca-publisher' ),
			),
		);
	}

	public function validate_settings( array $settings ): array {
		// Antes solo se miraba que no estuvieran vacíos: un token con un espacio en medio, o una URN
		// copiada sin `urn:li:`, se guardaban tan contentos y el fallo salía después, en el primer
		// envío, con un mensaje de LinkedIn que no dice qué campo está mal (publisher#125).
		return Ajustes::errores(
			$settings,
			array(
				'convoca_publisher_linkedin_token' => __( 'El token de LinkedIn', 'convoca-publisher' ),
				'convoca_publisher_linkedin_urn'   => __( 'La URN de LinkedIn', 'convoca-publisher' ),
			)
		);
	}

	public function verify_connection(): array {
		$token = Ajustes::texto( 'convoca_publisher_linkedin_token' );

		if ( empty( $token ) ) {
			return array(
				'success' => false,
				'message' => __( 'Token de LinkedIn no configurado.', 'convoca-publisher' ),
			);
		}

		$resp = wp_remote_get(
			'https://api.linkedin.com/v2/me',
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

		if ( $http_code >= 200 && $http_code < 300 && isset( $body['sub'] ) ) {
			$name = $body['localizedLastName'] ?? $body['sub'] ?? '';
			return array(
				'success' => true,
				'message' => sprintf(
					/* translators: %s: LinkedIn user/profile name */
					__( '✅ Conexión correcta. Perfil: %s', 'convoca-publisher' ),
					$name
				),
			);
		}

		$error_msg = $body['message'] ?? $body['error_description'] ?? __( 'LinkedIn no ha explicado el fallo. Reintenta la publicacion; si se repite, revisa las credenciales del canal en Ajustes.', 'convoca-publisher' );
		return array(
			'success' => false,
			'message' => $error_msg,
		);
	}
}
