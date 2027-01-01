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

class Rest {

	private const NAMESPACE = 'convoca-publisher/v1';

	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	public static function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/test/(?P<channel>[a-z_]+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'test_channel' ),
				'permission_callback' => array( self::class, 'check_permission' ),
				'args'                => array(
					'channel' => array(
						'required' => true,
						'type'     => 'string',
					),
					'post_id' => array(
						'required' => true,
						'type'     => 'integer',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_status' ),
				'permission_callback' => array( self::class, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/publish/(?P<post_id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'publish_post' ),
				'permission_callback' => array( self::class, 'check_permission' ),
				'args'                => array(
					'dry_run'  => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'channels' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
				),
			)
		);
	}

	public static function check_permission( \WP_REST_Request $request ): bool {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		// `manage_options` deja tocar la configuración del plugin, pero no da derecho a leer y publicar
		// el contenido de cualquier entrada: un borrador privado de otro autor también se podía probar.
		// Se exige la capacidad **de esa entrada** (publisher#89).
		$post_id = (int) $request->get_param( 'post_id' );

		return 0 === $post_id || current_user_can( 'edit_post', $post_id );
	}

	public static function test_channel( \WP_REST_Request $request ): \WP_REST_Response {
		$channel_id = $request->get_param( 'channel' );
		$post_id    = $request->get_param( 'post_id' );

		$channels = convoca_publisher()->get_channels();
		if ( ! isset( $channels[ $channel_id ] ) ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'error'   => __( 'Canal no encontrado o no configurado.', 'convoca-publisher' ),
				),
				404
			);
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'error'   => __( 'Post no encontrado.', 'convoca-publisher' ),
				),
				404
			);
		}

		// Probar el canal envía **el contenido de esa entrada**: hay que poder editarla, no solo
		// administrar el plugin (publisher#89).
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'error'   => __( 'No tienes permisos sobre esta entrada.', 'convoca-publisher' ),
				),
				403
			);
		}

		$publisher = Publisher::instance();
		if ( ! $publisher ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'error'   => __( 'Publisher no inicializado.', 'convoca-publisher' ),
				),
				500
			);
		}

		// Probar un canal no puede publicar en los demás: se llama al envío aislado,
		// no al publicador completo (issue #30).
		$result = $publisher->publish_test( $post_id, $channel_id );

		return new \WP_REST_Response( $result, ! empty( $result['success'] ) ? 200 : 500 );
	}

	public static function get_status(): \WP_REST_Response {
		$channels = convoca_publisher()->get_channels();
		$data     = array();

		foreach ( $channels as $id => $ch ) {
			$data[ $id ] = array(
				'name'      => $ch->get_name(),
				'available' => $ch->is_available(),
				'settings'  => array_keys( $ch->get_settings_fields() ),
			);
		}

		$retry_stats = class_exists( Retry::class ) ? Retry::get_queue_stats() : array();

		return new \WP_REST_Response(
			array(
				'channels'    => $data,
				'retry_queue' => $retry_stats,
				'version'     => CONVOCA_PUBLISHER_VERSION,
			)
		);
	}

	/**
	 * Respuesta de la simulación (`dry_run`) de la publicación.
	 *
	 * La simulación dice lo mismo que el motor: cuentas que de verdad recibirían la entrada
	 * (desmarcadas, sin credenciales o fuera del enrutado no) y con su política (observar y
	 * manual no envían). Antes anunciaba envíos en cualquier cuenta, incluso en las que el
	 * publicador no tocaría (publisher#130).
	 *
	 * @param \WP_Post     $post           Entrada publicada.
	 * @param mixed        $channels_filter Ids de cuenta que se quieren simular, o vacío.
	 */
	private static function respuesta_simulacion( \WP_Post $post, mixed $channels_filter ): \WP_REST_Response {
		$publisher = Publisher::instance();

		if ( ! $publisher ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'error'   => __( 'Publisher no inicializado.', 'convoca-publisher' ),
				),
				500
			);
		}

		$filtro  = array_values( array_map( 'strval', (array) ( $channels_filter ?? array() ) ) );
		$results = array();

		foreach ( $publisher->preview_post( (int) $post->ID ) as $id => $result ) {
			$id = (string) $id;

			if ( array() !== $filtro && ! in_array( $id, $filtro, true ) ) {
				continue;
			}

			$cuenta             = convoca_publisher()->get_channel( $id );
			$result['channel']  = $cuenta ? $cuenta->get_name() : $id;
			$result['post_url'] = get_permalink( $post );

			$results[ $id ] = $result;
		}

		return new \WP_REST_Response(
			array(
				'success' => true,
				'dry_run' => true,
				'results' => $results,
			)
		);
	}

	public static function publish_post( \WP_REST_Request $request ): \WP_REST_Response {
		$post_id         = $request->get_param( 'post_id' );
		$dry_run         = $request->get_param( 'dry_run' );
		$channels_filter = $request->get_param( 'channels' );

		$post = get_post( $post_id );
		if ( ! $post || $post->post_status !== 'publish' ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'error'   => __( 'Post no encontrado o no publicado.', 'convoca-publisher' ),
				),
				404
			);
		}

		if ( $dry_run ) {
			return self::respuesta_simulacion( $post, $channels_filter );
		}

		$publisher = Publisher::instance();
		if ( ! $publisher ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'error'   => __( 'Publisher no inicializado.', 'convoca-publisher' ),
				),
				500
			);
		}

		if ( ! empty( $channels_filter ) ) {
			// El filtro solo elige cuentas; el envío pasa por el mismo camino que el resto:
			// políticas, límite diario, registro, historial y cola (issue #31).
			$results = $publisher->publish_to_accounts(
				$post_id,
				array_values( array_map( 'strval', (array) $channels_filter ) )
			);

			return new \WP_REST_Response(
				array(
					'success' => true,
					'results' => $results,
				)
			);
		}

		$results = $publisher->publish_post( $post_id );
		return new \WP_REST_Response(
			array(
				'success' => true,
				'results' => $results,
			)
		);
	}
}
