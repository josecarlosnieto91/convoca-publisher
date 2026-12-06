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
	 * Pila de contextos de cuenta (el último es el que manda).
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static array $pila = array();

	/**
	 * Una opción, siempre como texto.
	 *
	 * `get_option()` devuelve `mixed` y una función con `: string` devolviéndolo es una promesa que
	 * PHP no cumple: si alguien guardó un array, salta `TypeError` en mitad de un envío
	 * (publisher#106).
	 *
	 * Si hay un contexto de cuenta abierto (`Ajustes::con()`), ese valor manda: es la credencial de
	 * la cuenta que se está publicando, no la del sitio (publisher#126).
	 *
	 * @param string $clave   Nombre de la opción.
	 * @param string $defecto Valor si no hay nada usable.
	 * @return string
	 */
	public static function texto( string $clave, string $defecto = '' ): string {
		$valor = self::$pila ? ( self::$pila[ count( self::$pila ) - 1 ][ $clave ] ?? null ) : null;

		if ( null === $valor ) {
			$valor = get_option( $clave, $defecto );
		}

		if ( is_scalar( $valor ) ) {
			return (string) $valor;
		}

		return $defecto;
	}


	/**
	 * Ajustes de una cuenta, mientras dure una operación.
	 *
	 * Antes, el perfil inyectaba sus valores con `pre_option_<opción>`: un filtro **global** de
	 * WordPress. Cualquier código que corriera dentro del callback veía esos ajustes como si fueran
	 * los del sitio, y la corrección dependía de que nadie más enganchara el mismo filtro con más
	 * prioridad. Un canal nuevo no tenía forma de saber que sus credenciales venían de ahí
	 * (publisher#126).
	 *
	 * Ahora es una pila del plugin: `Ajustes::texto()` mira arriba del todo y, si no, la opción del
	 * sitio. El contexto se quita pase lo que pase.
	 *
	 * @param array<string, mixed> $valores Valores por nombre de opción.
	 * @param callable             $callback Lo que se ejecuta con esos valores puestos.
	 * @return mixed Lo que devuelva la llamada.
	 */
	public static function con( array $valores, callable $callback ): mixed {
		self::$pila[] = $valores;

		try {
			return $callback();
		} finally {
			array_pop( self::$pila );
		}
	}

	/**
	 * Cuántos contextos hay puestos.
	 *
	 * @return int
	 */
	public static function contextos_abiertos(): int {
		return count( self::$pila );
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
