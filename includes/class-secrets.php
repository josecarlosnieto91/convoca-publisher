<?php

/**
 * Convoca Publisher — limpieza de secretos en mensajes.
 *
 * @package    Convoca\Publisher
 * @subpackage Includes
 * @license    GPL-2.0-or-later
 */

namespace ConvocaPublisher;

defined( 'ABSPATH' ) || exit;

/**
 * Quita credenciales de los textos que se registran o se muestran.
 *
 * Telegram lleva el token en la propia ruta (`/bot<token>/sendPhoto`) y los errores de
 * `wp_remote_*` suelen arrastrar la URL completa: sin limpiar, el secreto acaba en el registro y
 * en la pantalla (auditoría 2026-12, publisher#114).
 */
class Secrets {

	/**
	 * Sustituye por `***` cualquier credencial guardada que aparezca en el texto.
	 *
	 * @param string $texto Texto a limpiar.
	 * @return string
	 */
	public static function redact( string $texto ): string {
		foreach ( Crypto::opciones_secretas() as $opcion ) {
			$valor = (string) get_option( $opcion, '' );

			if ( strlen( $valor ) >= 8 ) {
				$texto = str_replace( $valor, '***', $texto );
			}
		}

		// Tokens con forma de los de Telegram, aunque no estén en los ajustes (cuentas, pruebas).
		$texto = (string) preg_replace( '/bot[0-9]{6,}:[A-Za-z0-9_-]{20,}/', 'bot***:***', $texto );

		// Cabeceras `Authorization: Bearer …` que alguna API devuelve dentro del mensaje de error.
		$texto = (string) preg_replace( '/(Bearer)\s+[A-Za-z0-9._~+\/-]+/i', '$1 ***', $texto );

		// `api_key=` y `refresh_token=` en una URL, igual que `access_token=`.
		$texto = (string) preg_replace( '/((?:api_key|refresh_token|client_secret)=)[^&\s]+/i', '$1***', $texto );

		// Y cualquier `access_token=` que se cuele en una URL.
		return (string) preg_replace( '/(access_token=)[^&\\s]+/', '$1***', $texto );
	}
}
