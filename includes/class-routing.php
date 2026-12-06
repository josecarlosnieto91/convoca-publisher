<?php

/**
 * Enrutado de entradas a cuentas por categoría y etiqueta.
 *
 * @package ConvocaPublisher
 */

namespace ConvocaPublisher;

defined( 'ABSPATH' ) || exit;

/**
 * Decide qué cuentas reciben una entrada.
 *
 * Sin reglas guardadas se mantiene el comportamiento histórico: todas las cuentas.
 * Con reglas, solo las cuentas de las categorías/etiquetas que coinciden; una entrada
 * que no coincide con ninguna no se propone a nadie, que es lo que evita publicar
 * noticias del centro social en las cuentas de un proyecto.
 */
final class Routing {

	public const OPTION = 'convoca_publisher_routing';

	/**
	 * Reglas guardadas: clave `cat_12` o `tag_34` => ids de cuenta.
	 *
	 * @return array<string, string[]>
	 */
	public static function rules(): array {
		$raw = get_option( self::OPTION, array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$rules = array();
		foreach ( $raw as $key => $accounts ) {
			if ( ! is_string( $key ) || ! preg_match( '/^(cat|tag)_[0-9]+$/', $key ) ) {
				continue;
			}

			// Los IDs de cuenta del plugin son texto libre (`facebook`, `l1`, …), así que solo se
			// descartan los valores que no pueden serlo; que la cuenta exista o no se comprueba contra
			// las cuentas reales, no contra su forma (publisher#92).
			$ids = array();
			foreach ( (array) $accounts as $cuenta ) {
				if ( ! is_scalar( $cuenta ) ) {
					continue;
				}

				$id = trim( (string) $cuenta );

				if ( '' !== $id && '0' !== $id ) {
					$ids[] = $id;
				}
			}
			$ids = array_values( array_unique( $ids ) );
			if ( array() !== $ids ) {
				$rules[ $key ] = $ids;
			}
		}

		return $rules;
	}

	/**
	 * Claves de categoría y etiqueta de una entrada.
	 *
	 * @return string[]
	 */
	public static function post_keys( int $post_id ): array {
		$keys = array();

		foreach ( (array) wp_get_post_categories( $post_id, array( 'fields' => 'ids' ) ) as $term_id ) {
			$keys[] = 'cat_' . (int) $term_id;
		}

		foreach ( (array) wp_get_post_tags( $post_id, array( 'fields' => 'ids' ) ) as $term_id ) {
			$keys[] = 'tag_' . (int) $term_id;
		}

		return array_values( array_unique( $keys ) );
	}

	/**
	 * Filtra las cuentas que reciben la entrada.
	 *
	 * @param array<string, object> $accounts Cuentas disponibles.
	 * @return array<string, object>
	 */
	public static function filter_accounts( int $post_id, array $accounts ): array {
		$rules = self::rules();

		if ( array() === $rules ) {
			return $accounts;
		}

		$keys    = self::post_keys( $post_id );
		$allowed = array();

		foreach ( $rules as $key => $account_ids ) {
			if ( in_array( $key, $keys, true ) ) {
				$allowed = array_merge( $allowed, $account_ids );
			}
		}

		if ( array() === $allowed ) {
			return array();
		}

		return array_intersect_key( $accounts, array_flip( array_unique( $allowed ) ) );
	}

	/**
	 * Explicación para el editor cuando una entrada no va a ninguna cuenta.
	 */
	public static function no_match_note( int $post_id ): string {
		$rules = self::rules();

		if ( array() === $rules ) {
			return '';
		}

		$keys  = self::post_keys( $post_id );
		$cruce = array_intersect( array_keys( $rules ), $keys );

		if ( array() === $cruce ) {
			return __( 'Esta entrada no coincide con ninguna regla de categoría o etiqueta: no se propone a ninguna cuenta.', 'convoca-publisher' );
		}

		// Coincide con una regla: si aun así no hay destino, el motivo no es la entrada. Antes salía
		// el mismo texto de «no coincide», que mandaba al editor a revisar la categoría cuando el
		// problema estaba en una cuenta que ya no existe (publisher#92).
		$existentes = array();
		foreach ( convoca_publisher()->get_channels() as $cuenta ) {
			$existentes[ $cuenta->get_id() ] = true;
		}

		$apuntadas = array();
		foreach ( $cruce as $clave ) {
			$apuntadas = array_merge( $apuntadas, (array) $rules[ $clave ] );
		}

		$muertas   = array_diff( array_unique( $apuntadas ), array_keys( $existentes ) );
		$sin_clave = array_diff( array_unique( $apuntadas ), $muertas );

		if ( array() === $sin_clave ) {
			return __( 'La regla de esta categoría o etiqueta apunta a cuentas que ya no existen: revisa el enrutado en los ajustes.', 'convoca-publisher' );
		}

		return __( 'Las cuentas de esta regla no tienen las credenciales puestas: no se propone ninguna.', 'convoca-publisher' );
	}
}
