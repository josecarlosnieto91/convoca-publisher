<?php

/**
 * Convoca Publisher
 *
 * @package    Convoca\Publisher
 * @subpackage Historial
 */

namespace ConvocaPublisher;

defined( 'ABSPATH' ) || exit;

/**
 * Historial de envíos: la lista que se ve en la pantalla de registro.
 *
 * Vive aparte de `Publisher` porque es un almacén, no lógica de publicación: la clase ya pasaba
 * del umbral de tamaño y esto le añadía un método y cuarenta líneas más.
 */
final class Historial {

	/**
	 * Opción donde vive la lista.
	 */
	private const OPCION = 'convoca_publisher_publish_log';

	/**
	 * Cuántas entradas se conservan.
	 */
	private const MAXIMO = 200;

	/**
	 * Cuánto texto se guarda de un mensaje de error.
	 */
	private const LARGO_MAXIMO_TEXTO = 500;

	/**
	 * Añade una entrada al historial.
	 *
	 * Leer, añadir y escribir no es atómico, y dos envíos a la vez se pisaban: el segundo partía de
	 * la lista de antes del primero y la entrada del primero desaparecía (publisher#70, #86).
	 * `add_option()` sí es atómica —es un INSERT con clave única—, así que hace de cerrojo.
	 *
	 * @param array<string, mixed> $entrada Entrada.
	 * @return bool Si se guardó.
	 */
	public static function anadir( array $entrada ): bool {
		if ( ! self::tomar_cerrojo() ) {
			return false;
		}

		try {
			$entradas   = get_option( self::OPCION, array() );
			$entradas   = is_array( $entradas ) ? $entradas : array();
			$entradas[] = self::limpiar( $entrada );

			if ( count( $entradas ) > self::MAXIMO ) {
				$entradas = array_slice( $entradas, -self::MAXIMO );
			}

			update_option( self::OPCION, $entradas, false );
		} finally {
			delete_option( self::clave_cerrojo() );
		}

		return true;
	}


	/**
	 * Lo que se guarda del envío, sin credenciales y con un tope.
	 *
	 * Los mensajes de error de las API a veces traen la URL con la que se llamó (`…?access_token=…`)
	 * o la cabecera `Authorization`. Se guardaban tal cual, se enseñaban en el metabox y se mandaban
	 * por correo en claro (publisher#72). Y sin tope: una traza de 40 KB entraba entera en una opción
	 * (`autoload = false`, pero se lee en cada carga del historial) (publisher#73).
	 *
	 * @param array<string, mixed> $entrada Entrada.
	 * @return array<string, mixed>
	 */
	private static function limpiar( array $entrada ): array {
		foreach ( array( 'error', 'response', 'message', 'mensaje' ) as $clave ) {
			if ( ! isset( $entrada[ $clave ] ) || ! is_scalar( $entrada[ $clave ] ) ) {
				continue;
			}

			$texto = Secrets::redact( (string) $entrada[ $clave ] );

			if ( strlen( $texto ) > self::LARGO_MAXIMO_TEXTO ) {
				$texto = substr( $texto, 0, self::LARGO_MAXIMO_TEXTO ) . '…';
			}

			$entrada[ $clave ] = $texto;
		}

		return $entrada;
	}

	/**
	 * Las entradas guardadas, de la más antigua a la más reciente.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function leer(): array {
		$entradas = get_option( self::OPCION, array() );

		return is_array( $entradas ) ? $entradas : array();
	}

	/**
	 * Cerrojo del historial, con reintento corto y caducidad para no quedarse colgado.
	 *
	 * @return bool
	 */
	private static function tomar_cerrojo(): bool {
		$clave = self::clave_cerrojo();

		// En una closure: PHPStan memoriza el resultado de `add_option()` y si no, cree que la
		// segunda llamada devuelve lo mismo que la primera.
		$tomar = static fn(): bool => add_option( $clave, time(), '', false );

		for ( $intento = 0; $intento < 2; $intento++ ) {
			if ( $tomar() ) {
				return true;
			}

			// Cerrojo huérfano (murió el proceso que lo tomó): se libera y se reintenta.
			if ( (int) get_option( $clave, 0 ) < time() - 10 ) {
				delete_option( $clave );
				continue;
			}

			// Otro está escribiendo ahora mismo: un respiro antes del segundo intento.
			usleep( 100000 );
		}

		return $tomar();
	}

	/**
	 * Nombre del cerrojo.
	 *
	 * @return string
	 */
	private static function clave_cerrojo(): string {
		return self::OPCION . '_lock';
	}
}
