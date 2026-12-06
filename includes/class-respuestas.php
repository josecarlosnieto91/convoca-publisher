<?php
/**
 * Lo que se enseña al usuario cuando una API falla.
 *
 * El mensaje de una API es **texto ajeno**: puede ser un array, puede traer HTML, y puede traer la
 * URL con la que se llamó (con el token dentro). Se convierte en texto una sola vez, aquí, en vez de
 * confiar en que cada canal lo haga bien.
 *
 * @package Convoca\Publisher
 */

namespace ConvocaPublisher;

/**
 * Extracción y saneado de mensajes de respuesta.
 */
final class Respuestas {

	/**
	 * Un valor de la respuesta, como texto.
	 *
	 * @param mixed $valor Valor.
	 * @return string
	 */
	public static function texto( $valor ): string {
		if ( is_scalar( $valor ) ) {
			return trim( (string) $valor );
		}

		return '';
	}


	/**
	 * Si una clave del resultado es interna y no una cuenta.
	 *
	 * Los resultados por cuenta llevan claves internas que empiezan por `_` (`_warnings`). Se
	 * comprobaba con `$cuenta[0]`, que revienta si la clave es un entero —los ids de cuenta pueden
	 * acabar siendo numéricos— o una cadena vacía (publisher#71, #50).
	 *
	 * @param mixed $clave Clave del array de resultados.
	 * @return bool
	 */
	public static function es_interna( $clave ): bool {
		return str_starts_with( (string) $clave, '_' );
	}

	/**
	 * El mensaje de error de una respuesta, ya limpio.
	 *
	 * Se prueban las claves que usan los proveedores en el orden en que las usan. Si no hay ninguna
	 * utilizable, se devuelve el texto por defecto — que es el que dice al usuario qué hacer.
	 *
	 * @param mixed  $cuerpo  Cuerpo decodificado (array) o el mensaje suelto (string).
	 * @param string $defecto Texto si no hay nada aprovechable.
	 * @return string
	 */
	public static function mensaje( $cuerpo, string $defecto = '' ): string {
		if ( is_string( $cuerpo ) ) {
			$texto = trim( $cuerpo );
		} elseif ( is_array( $cuerpo ) ) {
			$texto = self::buscar( $cuerpo );
		} else {
			$texto = '';
		}

		if ( '' === $texto ) {
			return $defecto;
		}

		// `wp_strip_all_tags` y no `sanitize_text_field`: el mensaje puede venir con `<` y `>` de una
		// comparación («value must be < 100») y no son etiquetas. Y aun así se escapa al pintarlo.
		$texto = wp_strip_all_tags( $texto );

		// Y nunca sale una credencial, la haya puesto el canal o el proveedor.
		return Secrets::redact( $texto );
	}

	/**
	 * Busca el mensaje en el cuerpo, recorriendo las claves habituales.
	 *
	 * @param array<mixed> $cuerpo Cuerpo.
	 * @return string
	 */
	private static function buscar( array $cuerpo ): string {
		$rutas = array(
			array( 'error', 'message' ),
			array( 'error', 'error_user_msg' ),
			array( 'error_description' ),
			array( 'error' ),
			array( 'message' ),
			array( 'description' ),
			array( 'detail' ),
		);

		foreach ( $rutas as $ruta ) {
			$valor = $cuerpo;

			foreach ( $ruta as $clave ) {
				if ( ! is_array( $valor ) || ! array_key_exists( $clave, $valor ) ) {
					continue 2;
				}

				$valor = $valor[ $clave ];
			}

			// Un `error` que es a su vez un objeto (`{message, type}`) ya se ha recorrido arriba; si
			// sigue siendo un array aquí, no hay texto que enseñar.
			$texto = self::texto( $valor );

			if ( '' !== $texto ) {
				return $texto;
			}
		}

		return '';
	}
}
