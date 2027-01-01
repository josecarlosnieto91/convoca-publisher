<?php

/**
 * Vista del historial: filtros y qué se puede reintentar.
 *
 * Pieza pura: entra la lista de filas del historial y sale lo que se pinta. Sin consultar
 * opciones ni tocar la base de datos, para poder probarla sin WordPress delante.
 *
 * Una fila del historial es un array con, como poco:
 *   success (bool), channel (id de la cuenta que envió), post_id (int), title (string), time.
 *
 * @package ConvocaPublisher
 */

namespace ConvocaPublisher\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Filtros y utilidades del historial de publicaciones.
 */
class Log_View {

	/**
	 * Canales que no son envíos y por tanto no se reintentan (filas del propio plugin:
	 * validaciones, avisos internos).
	 */
	private const NOT_A_CHANNEL = array( 'VALIDACIÓN', 'VALIDACION', 'SISTEMA' );

	/**
	 * Filtra las filas del historial.
	 *
	 * Los filtros vacíos no filtran. Un filtro de red que no corresponde a ninguna fila
	 * deja la lista vacía, que es lo que se espera al pedir algo que no hay.
	 *
	 * @param array<int, mixed>    $entries Filas del historial (lo que haya guardado: se comprueba).
	 * @param array<string, mixed> $filters network, account, status, networks.
	 * @return array<int, mixed>
	 */
	public static function filter( array $entries, array $filters ): array {
		$network = (string) ( $filters['network'] ?? '' );
		$account = (string) ( $filters['account'] ?? '' );
		$status  = (string) ( $filters['status'] ?? '' );

		$out = array();

		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) || ! self::is_entry( $entry ) ) {
				continue;
			}

			if ( '' !== $status && self::status( $entry ) !== $status ) {
				continue;
			}

			if ( '' !== $account && (string) ( $entry['channel'] ?? '' ) !== $account ) {
				continue;
			}

			if ( '' !== $network && self::network_of( (string) ( $entry['channel'] ?? '' ), (array) ( $filters['networks'] ?? array() ) ) !== $network ) {
				continue;
			}

			$out[] = $entry;
		}

		return $out;
	}

	/**
	 * ¿Es una fila del historial o basura pegada en la opción?
	 *
	 * Se exige un canal: sin él no hay envío que enseñar, ni cuenta que resolver, ni nada
	 * que reintentar.
	 *
	 * @param array<string, mixed> $entry Fila del historial.
	 */
	/**
	 * Una página del historial.
	 *
	 * El historial se guarda del más viejo al más nuevo y la pantalla enseña lo último primero, así
	 * que la vuelta se da aquí: quien pide la página 1 recibe las últimas filas.
	 *
	 * @param array<int, array<string, mixed>> $entries  Filas ya filtradas.
	 * @param int                              $page      Página pedida (1..n).
	 * @param int                              $per_page  Filas por página.
	 * @return array{entries: array<int, array<string, mixed>>, page: int, pages: int, total: int}
	 */
	public static function page( array $entries, int $page = 1, int $per_page = 25 ): array {
		$total   = count( $entries );
		$paginas = max( 1, (int) ceil( $total / max( 1, $per_page ) ) );
		$pagina  = max( 1, min( $page, $paginas ) );

		return array(
			'entries' => array_slice( array_reverse( $entries ), ( $pagina - 1 ) * $per_page, $per_page ),
			'page'    => $pagina,
			'pages'   => $paginas,
			'total'   => $total,
		);
	}

	/**
	 * Comprueba si una entrada del registro tiene la forma esperada.
	 *
	 * @param array<string, mixed> $entry Entrada a validar.
	 */
	public static function is_entry( array $entry ): bool {
		$channel = (string) ( $entry['channel'] ?? '' );

		if ( '' === $channel ) {
			return false;
		}

		// Los avisos del propio plugin no son envíos: ni cuentan, ni se filtran por red,
		// ni se reintentan. Salen del historial en cuanto se escribía una entrada sin
		// imagen destacada, y teñían de rojo un envío que había salido bien.
		return ! in_array( $channel, self::NOT_A_CHANNEL, true );
	}

	/**
	 * Estado de una fila, en una palabra.
	 *
	 * @param array<string, mixed> $entry Fila del historial.
	 */
	public static function status( array $entry ): string {
		if ( ! empty( $entry['observed'] ) ) {
			return 'observado';
		}

		return ! empty( $entry['success'] ) ? 'ok' : 'fail';
	}

	/**
	 * Red a la que pertenece una fila.
	 *
	 * El historial guarda el **id de la cuenta**, no la red. La correspondencia se pasa en
	 * `$filters['networks']` (id de cuenta => id de red) porque quien llama es el único que
	 * conoce el catálogo de cuentas del sitio. Si no aparece, se usa el propio id: una cuenta
	 * borrada sigue teniendo historial, y ese historial no debe desaparecer de la vista.
	 *
	 * @param string                $channel Id de la cuenta.
	 * @param array<string, string> $networks id de cuenta => id de red.
	 */
	public static function network_of( string $channel, array $networks ): string {
		return isset( $networks[ $channel ] ) ? (string) $networks[ $channel ] : $channel;
	}

	/**
	 * Lo que se puede ofrecer en los desplegables: solo lo que hay en el historial.
	 *
	 * @param array<int, mixed>     $entries Filas del historial.
	 * @param array<string, string> $networks id de cuenta => id de red.
	 * @return array{networks: list<string>, accounts: array<string, string>, statuses: array<string, int>, total: int}
	 */
	public static function facets( array $entries, array $networks = array() ): array {
		$nets     = array();
		$accounts = array();
		$statuses = array(
			'ok'        => 0,
			'fail'      => 0,
			'observado' => 0,
		);
		$total    = 0;

		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) || ! self::is_entry( $entry ) ) {
				continue;
			}

			++$total;

			$channel = (string) $entry['channel'];
			$estado  = self::status( $entry );

			$statuses[ $estado ] = ( $statuses[ $estado ] ?? 0 ) + 1;

			if ( in_array( $channel, self::NOT_A_CHANNEL, true ) ) {
				continue; // Avisos del propio plugin: cuentan, pero no son red ni cuenta.
			}

			$accounts[ $channel ]                            = self::label( $channel, $networks );
			$nets[ self::network_of( $channel, $networks ) ] = true;
		}

		ksort( $nets );

		return array(
			'networks' => array_keys( $nets ),
			'accounts' => $accounts,
			'statuses' => $statuses,
			'total'    => $total,
		);
	}

	/**
	 * ¿Se puede volver a intentar esta fila?
	 *
	 * Solo los envíos que fallaron, de una entrada que siga existiendo y con una cuenta
	 * identificada. Los avisos internos del plugin no son envíos y no se reintentan.
	 *
	 * @param array<string, mixed> $entry Fila del historial.
	 */
	public static function retryable( array $entry ): bool {
		if ( empty( $entry['success'] ) === false || ! empty( $entry['observed'] ) || ! self::is_entry( $entry ) ) {
			return false; // Ya salió, se observó sin enviar, o no es un envío.
		}

		return ( (int) ( $entry['post_id'] ?? 0 ) ) > 0;
	}

	/**
	 * Nombre para enseñar de una cuenta, con su red si se conoce.
	 *
	 * @param string                $channel       Id de la cuenta.
	 * @param array<string, string> $networks      id de cuenta => id de red.
	 * @param array<string, string> $names         id de cuenta => nombre visible.
	 * @param array<string, string> $network_names id de red => nombre visible de la red.
	 */
	public static function label( string $channel, array $networks = array(), array $names = array(), array $network_names = array() ): string {
		if ( '' === $channel ) {
			return '';
		}

		$nombre      = $names[ $channel ] ?? $channel;
		$red         = $networks[ $channel ] ?? '';
		$red_visible = '' === $red ? '' : ( $network_names[ $red ] ?? $red );

		if ( '' === $red_visible || $nombre === $red_visible || $nombre === $red ) {
			return $nombre;
		}

		return $red_visible . ' · ' . $nombre;
	}

	/**
	 * Fecha y hora legibles, en el formato del resto del plugin (`d/m/Y H:i`).
	 *
	 * El historial guarda la hora local del sitio sin desfase (`current_time( 'mysql' )`): se
	 * interpreta en la zona del sitio, no en la del servidor.
	 *
	 * @param string $time Marca de tiempo tal y como está guardada.
	 */
	public static function fecha_legible( string $time ): string {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}/', trim( $time ) ) ) {
			// Ya viene legible (o no es una fecha): no se toca.
			return $time;
		}

		try {
			$fecha = new \DateTimeImmutable( $time, wp_timezone() );
		} catch ( \Exception $e ) {
			unset( $e );

			return $time;
		}

		return (string) wp_date( 'd/m/Y H:i', $fecha->getTimestamp() );
	}

	/**
	 * Nombre visible de la cuenta y de su red a partir del id guardado en el historial.
	 *
	 * El id de la cuenta solo queda como texto si ya no existe (cuenta borrada): nunca como
	 * nombre cuando hay nombre (publisher#144).
	 *
	 * @param string $channel Id de la cuenta.
	 */
	public static function etiqueta_cuenta( string $channel ): string {
		$redes          = array();
		$nombres        = array();
		$nombres_de_red = array();

		foreach ( \ConvocaPublisher\Plugin::accounts() as $id => $cuenta ) {
			$redes[ (string) $id ]   = $cuenta->get_channel_id();
			$nombres[ (string) $id ] = $cuenta->get_name();
		}

		foreach ( \ConvocaPublisher\Plugin::networks() as $id_red => $red_canal ) {
			$nombres_de_red[ (string) $id_red ] = $red_canal->get_name();
		}

		return self::label( $channel, $redes, $nombres, $nombres_de_red );
	}
}
