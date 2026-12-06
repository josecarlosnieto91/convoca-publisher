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

class Crypto {

	private const METHOD     = 'aes-256-gcm';
	private const KEY_OPTION = 'convoca_publisher_encryption_key';

	/**
	 * Opciones que se cifran al guardar y se descifran al leer.
	 *
	 * Una sola lista para las dos direcciones: antes el guardado cifraba por sufijo y la lectura
	 * solo miraba una lista fija, así que un token nuevo se quedaba cifrado y el canal recibía
	 * `convoca_publisher_enc:...` (auditoría 2026-12, publisher#63).
	 *
	 * @return string[]
	 */
	public static function opciones_secretas(): array {
		return array(
			'convoca_publisher_facebook_token',
			'convoca_publisher_linkedin_token',
			'convoca_publisher_twitter_bearer_token',
			'convoca_publisher_tiktok_token',
			'convoca_publisher_gmb_token',
			'convoca_publisher_gmb_refresh_token',
			'convoca_publisher_gmb_client_secret',
			'convoca_publisher_telegram_token',
			'convoca_publisher_mastodon_token',
			'convoca_publisher_api_bearer_token',
			'convoca_publisher_x_token',
		);
	}

	/**
	 * Limpia un mensaje de error antes de guardarlo o enseñarlo.
	 *
	 * Los mensajes vienen de la red —o de `WP_Error`, que arrastra la URL de la petición— y varios
	 * canales llevan el token dentro de la URL (`api.telegram.org/bot<token>/…`). Sacar el texto
	 * crudo a la pantalla, al correo o al historial filtra la credencial (publisher#83, #97, #98).
	 *
	 * Recorta a 300 caracteres: un volcado de la API tampoco le sirve a nadie.
	 *
	 * @param string $texto Mensaje.
	 * @return string
	 */
	public static function redactar( string $texto ): string {
		$texto = wp_strip_all_tags( $texto );

		foreach ( self::opciones_secretas() as $opcion ) {
			$valor = (string) get_option( $opcion, '' );
			$valor = self::decrypt_on_load( $valor, $opcion );

			if ( strlen( $valor ) >= 8 ) {
				$texto = str_replace( $valor, '***', $texto );
			}
		}

		// Tokens dentro de una URL aunque la opción ya no esté (colas antiguas, mensajes de otra
		// cuenta) y parámetros de token en claro.
		$texto = (string) preg_replace( '#/bot[^/\s]+#', '/bot***', $texto );
		$texto = (string) preg_replace( '#(access_token|api_key|token|secret)=[^&\s]+#i', '$1=***', $texto );

		return mb_substr( $texto, 0, 300 );
	}

	/**
	 * Cifrar un valor con AES-256-GCM.
	 */
	public static function encrypt( string $plaintext ): string {
		$key        = self::get_key();
		$iv         = random_bytes( 12 );
		$tag        = '';
		$ciphertext = openssl_encrypt( $plaintext, self::METHOD, $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );

		if ( $ciphertext === false ) {
			// Nunca guardar el token en claro: si el cifrado falla, se aborta el guardado y se ve
			// el error, en vez de dejar la credencial escrita tal cual (publisher#39).
			throw new \RuntimeException( 'No se pudo cifrar la credencial; no se guarda en claro.' );
		}

		return base64_encode( $iv . $tag . $ciphertext );
	}

	/**
	 * Descifrar un valor cifrado con AES-256-GCM.
	 */
	public static function decrypt( string $ciphertext ): string {
		$key  = self::get_key();
		$data = base64_decode( $ciphertext, true );
		if ( $data === false || strlen( $data ) < 28 ) {
			return $ciphertext;
		}

		$iv        = substr( $data, 0, 12 );
		$tag       = substr( $data, 12, 16 );
		$encrypted = substr( $data, 28 );

		$plaintext = openssl_decrypt( $encrypted, self::METHOD, $key, OPENSSL_RAW_DATA, $iv, $tag );

		if ( false === $plaintext ) {
			// Clave antigua (la que se guardaba en la base) para los valores ya escritos.
			$legacy = self::legacy_key();
			if ( '' !== $legacy ) {
				$plaintext = openssl_decrypt( $encrypted, self::METHOD, $legacy, OPENSSL_RAW_DATA, $iv, $tag );
			}
		}

		if ( false === $plaintext ) {
			// Antes se devolvía el texto cifrado y el canal lo mandaba como si fuera el token: el
			// fallo era invisible (publisher#39). Ahora se registra y se devuelve vacío, que el
			// canal trata como «sin credencial».
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnóstico de cifrado.
			error_log( 'Convoca Publisher: no se pudo descifrar una credencial (clave distinta o valor corrupto).' );

			return '';
		}

		return $plaintext;
	}

	/**
	 * Obtener o generar la clave de cifrado a partir de wp_salt().
	 */
	private static function get_key(): string {
		// Una constante en wp-config manda (permite rotar la clave sin tocar la base).
		$constante = defined( 'CONVOCA_PUBLISHER_ENCRYPTION_KEY' ) ? (string) CONVOCA_PUBLISHER_ENCRYPTION_KEY : '';

		if ( '' !== $constante ) {
			return hash( 'sha256', $constante, true );
		}

		// Derivada de wp_salt(), que vive en wp-config.php y no en la base: antes se guardaba en
		// una opción, así que un volcado de la BD bastaba para descifrar los tokens (publisher#38).
		return hash( 'sha256', wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' ) . '|convoca-publisher', true );
	}

	/**
	 * Clave antigua (la que se guardaba en la base), solo para descifrar lo ya escrito.
	 *
	 * @return string Clave o cadena vacía.
	 */
	private static function legacy_key(): string {
		$guardada = (string) get_option( self::KEY_OPTION, '' );

		if ( '' === $guardada ) {
			return '';
		}

		$decodificada = base64_decode( $guardada, true );

		return false === $decodificada ? '' : $decodificada;
	}

	/**
	 * Hook: cifrar credenciales al guardarlas en options.
	 *
	 * Orden real del filtro en WordPress: `( $value, $option, $old_value )`. El nombre va
	 * SEGUNDO; el valor anterior, tercero, y puede ser un array. Tipar el tercero como
	 * `string` tumbaba el sitio al guardar cualquier opción (regresión de 1.24.0).
	 *
	 * @param mixed $value  Valor nuevo.
	 * @param mixed $option Nombre de la opción (se valida aquí).
	 */
	public static function encrypt_on_save( mixed $value, mixed $option ): mixed {
		if ( ! is_string( $option ) ) {
			return $value;
		}

		// Solo cifrar opciones propias del plugin — no tocar '_token' de terceros.
		if ( ! in_array( $option, self::opciones_secretas(), true ) ) {
			return $value;
		}

		if ( ! is_string( $value ) ) {
			return $value;
		}

		if ( empty( $value ) ) {
			return $value;
		}

		if ( str_starts_with( $value, 'convoca_publisher_enc:' ) ) {
			return $value;
		}

		return 'convoca_publisher_enc:' . self::encrypt( $value );
	}

	/**
	 * Hook: descifrar tokens al leerlos.
	 *
	 * @param mixed  $value  Valor guardado en la opción.
	 * @param string $option Nombre de la opción (no se usa; lo exige el filtro).
	 * @return mixed Valor descifrado o el original si no está cifrado.
	 */
	public static function decrypt_on_load( $value, string $option ): mixed {
		$prefix = 'convoca_publisher_enc:';
		if ( ! is_string( $value ) || ! str_starts_with( $value, $prefix ) ) {
			return $value;
		}
		return self::decrypt( substr( $value, strlen( $prefix ) ) );
	}
}
