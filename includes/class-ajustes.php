<?php
/**
 * Las credenciales de los canales, en un solo sitio.
 *
 * Antes cada canal leía sus opciones por su cuenta con `get_option()` y las validaba a su manera:
 * unos con `(string)`, otros sin cast, y el registro de opciones usaba `sanitize_text_field` para
 * tokens, que está pensado para texto visible y **altera** credenciales con `<`, `>` o espacios.
 *
 * @package Convoca\Publisher
 */

namespace ConvocaPublisher;

/**
 * Lectura y validación de las opciones de credenciales.
 */
final class Ajustes {

	/**
	 * Una opción, siempre como texto.
	 *
	 * `get_option()` devuelve `mixed` y una función con `: string` devolviéndolo es una promesa que
	 * PHP no cumple: si alguien guardó un array, salta `TypeError` en mitad de un envío
	 * (publisher#106).
	 *
	 * @param string $clave   Nombre de la opción.
	 * @param string $defecto Valor si no hay nada usable.
	 * @return string
	 */
	public static function texto( string $clave, string $defecto = '' ): string {
		$valor = get_option( $clave, $defecto );

		if ( is_scalar( $valor ) ) {
			return (string) $valor;
		}

		return $defecto;
	}

	/**
	 * Limpia una credencial sin cambiar su significado.
	 *
	 * `sanitize_text_field` está hecho para texto que se enseña: colapsa espacios, recorta y quita
	 * etiquetas. Un token puede llevar cualquier cosa imprimible, y cambiarle un byte es convertirlo
	 * en una credencial inválida que el usuario ve guardada (publisher#56).
	 *
	 * Lo que sí se quita: los caracteres de control, que no forman parte de ningún token, y el
	 * espacio sobrante de los extremos —que es lo que deja pegado un copiar y pegar.
	 *
	 * @param mixed $valor Valor recibido.
	 * @return string
	 */
	public static function credencial( $valor ): string {
		if ( ! is_scalar( $valor ) ) {
			return '';
		}

		$limpio = (string) $valor;

		// `\p{C}` son los caracteres de control y los invisibles: no son parte de un token.
		$limpio = (string) preg_replace( '/\p{C}/u', '', $limpio );

		return trim( $limpio );
	}

	/**
	 * Comprueba el formato de una credencial.
	 *
	 * No se valida contra el proveedor: eso lo dice la llamada de prueba del canal. Se descartan los
	 * valores que **no pueden** ser un token, para no gastar una petición y para no guardar algo que
	 * no va a funcionar nunca.
	 *
	 * @param string $clave Nombre de la opción (decide qué se espera).
	 * @param string $valor Valor ya limpiado.
	 * @return string Vacío si está bien; si no, el motivo.
	 */
	public static function motivo_invalido( string $clave, string $valor ): string {
		if ( '' === $valor ) {
			return __( 'está vacío', 'convoca-publisher' );
		}

		if ( str_contains( $valor, ' ' ) ) {
			return __( 'tiene espacios en medio; un token no los lleva', 'convoca-publisher' );
		}

		if ( strlen( $valor ) > 4096 ) {
			/* translators: %d: número de caracteres */
			return sprintf( __( 'es demasiado largo (%d caracteres)', 'convoca-publisher' ), strlen( $valor ) );
		}

		// La URN de LinkedIn es lo único con una forma fija y comprobable.
		if ( 'convoca_publisher_linkedin_urn' === $clave && ! str_starts_with( $valor, 'urn:li:' ) ) {
			return __( 'no empieza por urn:li:', 'convoca-publisher' );
		}

		return '';
	}

	/**
	 * Los motivos por los que una credencial no vale, ya redactados.
	 *
	 * @param array<string, mixed> $ajustes Valores por nombre de opción.
	 * @param array<string, string> $etiquetas Nombre de opción => cómo se llama en el panel.
	 * @return string[]
	 */
	public static function errores( array $ajustes, array $etiquetas ): array {
		$errores = array();

		foreach ( $etiquetas as $clave => $etiqueta ) {
			$motivo = self::motivo_invalido( $clave, self::credencial( $ajustes[ $clave ] ?? '' ) );

			if ( '' !== $motivo ) {
				$errores[] = sprintf( '%s %s.', $etiqueta, $motivo );
			}
		}

		return $errores;
	}
}
