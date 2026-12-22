<?php

/**
 * Convoca Publisher — la cola: qué sale, cuándo y en qué cuenta.
 *
 * @package    Convoca\Publisher
 *
 * @copyright  Copyright (C) 2026 Jose Carlos Nieto Ramos
 * @license    GPL-2.0-or-later
 */

namespace ConvocaPublisher;

defined( 'ABSPATH' ) || exit;

/**
 * La cola de envíos, vista como una sola cosa.
 *
 * Junta las tres fuentes que antes vivían sueltas:
 *  · los posts con hora de envío programada (`_convoca_publisher_schedule_time`), uno por
 *    cada cuenta que los va a publicar;
 *  · la cola de reintentos (tabla propia, estados `pending`, `processing` y `failed`);
 *  · lo que ya salió, con su resultado (el historial).
 *
 * Y aplica el **espaciado**: un intervalo mínimo entre envíos para no soltar cinco
 * publicaciones en el mismo minuto. Los envíos que caen dentro del intervalo se
 * recolocan solos, y la publicación programada también lo respeta (publica el más
 * antiguo y deja el resto para cuando toque).
 */
final class Queue {

	/** Opción con el intervalo mínimo entre envíos, en segundos. */
	public const INTERVAL_OPTION = 'convoca_publisher_queue_interval';

	/** Opción con la marca del último envío programado. */
	public const LAST_SENT_OPTION = 'convoca_publisher_queue_last_sent';

	/** Intervalo por defecto: media hora. */
	public const DEFAULT_INTERVAL = 1800;

	/** Meta con la hora de envío de un post. */
	public const SCHEDULE_META = '_convoca_publisher_schedule_time';

	/** Cuántos envíos programados se miran como mucho de una vez. */
	private const LIMIT = 200;

	/**
	 * Intentos que se le dan a un programado antes de dejar de insistir y pedir una mano.
	 */
	public const ATTEMPTS_META = '_convoca_publisher_schedule_attempts';

	public const HELP_META = '_convoca_publisher_needs_help';

	public const MAX_ATTEMPTS = 5;

	/**
	 * Intervalo mínimo entre envíos, en segundos (0 = sin espaciado).
	 */
	public static function interval(): int {
		$valor = (int) get_option( self::INTERVAL_OPTION, self::DEFAULT_INTERVAL );

		return max( 0, min( DAY_IN_SECONDS, $valor ) );
	}

	/**
	 * Guardar el intervalo.
	 */
	public static function save_interval( int $seconds ): int {
		$seconds = self::clamp_interval( $seconds );
		update_option( self::INTERVAL_OPTION, $seconds, false );

		return $seconds;
	}

	/**
	 * El intervalo, dentro de lo razonable (de 0 a un día).
	 *
	 * Vive aquí y no en el saneador para que el recorte sea el mismo se escriba desde donde se
	 * escriba: el saneador de la pantalla y una escritura programática tienen que coincidir.
	 */
	public static function clamp_interval( int $seconds ): int {
		return max( 0, min( DAY_IN_SECONDS, $seconds ) );
	}

	/**
	 * Envíos programados entre dos momentos.
	 *
	 * @return array<int, array{kind: string, key: string, post_id: int, title: string, account: string, account_name: string, network: string, time: int}>
	 */
	public static function scheduled_entries( int $from, int $to, ?int $limit = null ): array {
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page' => null === $limit ? self::LIMIT : max( 1, $limit ),
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'     => self::SCHEDULE_META,
						'value'   => array( $from, $to ),
						'compare' => 'BETWEEN',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		$entries = array();

		foreach ( $posts as $post_id ) {
			$post_id = (int) $post_id;
			$cuando  = (int) get_post_meta( $post_id, self::SCHEDULE_META, true );

			if ( $cuando <= 0 ) {
				continue;
			}

			foreach ( self::accounts_for_post( $post_id ) as $account ) {
				$entries[] = array(
					'kind'         => 'schedule',
					'key'          => 'schedule-' . $post_id,
					'post_id'      => $post_id,
					'title'        => (string) get_the_title( $post_id ),
					'account'      => $account->get_id(),
					'account_name' => $account->get_name(),
					'network'      => $account instanceof Channel_Profile ? $account->get_channel_id() : $account->get_id(),
					'time'         => $cuando,
				);
			}
		}

		return $entries;
	}

	/**
	 * Programados que ya deberían haber salido y no han salido.
	 *
	 * Es el hueco que no cubre el reintento normal: el cron no llegó a intentarlo (WordPress
	 * lo dispara el tráfico y en un sitio tranquilo puede tardar), el sitio estuvo caído o el
	 * espaciado los dejó atrás. Un programado que ya pasó de hora y sigue sin publicarse
	 * aparece aquí, que es donde alguien puede verlo.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function overdue( int $limit = 20, ?int $now = null ): array {
		$now ??= time();
		// Una entrada puede tener varias cuentas (varias filas), así que se pide un margen; lo que no
		// se hace es traer hasta el tope global para devolver veinte (publisher#90).
		$tarde  = self::scheduled_entries( 0, max( 0, $now - MINUTE_IN_SECONDS ), max( 1, $limit ) * 5 );
		$vistos = array();

		foreach ( $tarde as $entrada ) {
			$post_id = (int) $entrada['post_id'];

			// Una fila por entrada (no por cuenta): la decisión de «esto se quedó atrás» es de
			// la entrada, y desde aquí se le da salida a todas sus cuentas de una vez.
			if ( isset( $vistos[ $post_id ] ) || (int) $entrada['time'] > $now - MINUTE_IN_SECONDS ) {
				continue;
			}

			if ( get_post_meta( $post_id, '_convoca_publisher_published', true ) ) {
				continue;
			}

			$vistos[ $post_id ]  = true;
			$entrada['attempts'] = self::attempts( $post_id );
			$atrasados[]         = $entrada;
		}

		return array_slice( $atrasados ?? array(), 0, $limit );
	}

	/**
	 * Los que ya agotaron los intentos: no se insiste más, y se pide una mano.
	 *
	 * @return int[]
	 */
	public static function needs_help( int $limit = 200 ): array {
		$ids = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => max( 1, $limit ),
				'fields'         => 'ids',
			)
		);

		$ids = array_map( 'intval', $ids );

		// Se comprueba aquí y no en la consulta: la marca es lo que decide, y así no depende de cómo
		// la interprete la consulta que se monte en cada sitio. Pero se precarga la meta de todos los
		// IDs de una vez: antes era un `get_post_meta` por cada uno de los cincuenta (publisher#91).
		if ( array() !== $ids ) {
			update_meta_cache( 'post', $ids );
		}

		return array_values(
			array_filter(
				$ids,
				static fn( int $post_id ): bool => '' !== (string) get_post_meta( $post_id, self::HELP_META, true )
			)
		);
	}

	public static function attempts( int $post_id ): int {
		return (int) get_post_meta( $post_id, self::ATTEMPTS_META, true );
	}

	/**
	 * Un intento más. Devuelve los que lleva.
	 */
	public static function count_attempt( int $post_id ): int {
		$intentos = self::attempts( $post_id ) + 1;
		update_post_meta( $post_id, self::ATTEMPTS_META, $intentos );

		return $intentos;
	}

	/**
	 * Dejar de insistir: se quita la marca (para que el cron no vuelva cada cuarto de hora)
	 * pero queda anotado para que la cola lo enseñe.
	 */
	public static function give_up( int $post_id ): void {
		delete_post_meta( $post_id, self::SCHEDULE_META );
		update_post_meta( $post_id, self::HELP_META, time() );
	}

	/**
	 * Vuelta a la normalidad: sin intentos acumulados y sin marca de auxilio.
	 */
	public static function forget_attempts( int $post_id ): void {
		delete_post_meta( $post_id, self::ATTEMPTS_META );
		delete_post_meta( $post_id, self::HELP_META );
	}

	/**
	 * Cuentas que van a publicar una entrada.
	 *
	 * Lo usan la cola (para saber qué va a salir) y el publicador (para saber a quién
	 * enviar): es la misma regla, en un solo sitio.
	 *
	 * @param array<string, Channels\ChannelInterface>|null $accounts Cuentas a filtrar.
	 *                                                               Por defecto, las del sitio.
	 *
	 * @return array<string, Channels\ChannelInterface>
	 */
	public static function accounts_for_post( int $post_id, ?array $accounts = null ): array {
		$desactivadas = (array) get_post_meta( $post_id, '_convoca_publisher_disabled_channels', true );

		// La misma regla para la cola y para el publicador: desmarcada en el editor o sin
		// credenciales, esa cuenta no recibe la entrada.
		$cuentas = array_filter(
			$accounts ?? convoca_publisher()->get_channels(),
			static fn( object $account ): bool => ! in_array( $account->get_id(), $desactivadas, true )
				&& $account->is_available()
		);

		/**
		 * Cuentas que quedan tras el enrutado.
		 *
		 * @var array<string, Channels\ChannelInterface> $filtradas
		 */
		$filtradas = Routing::filter_accounts( $post_id, $cuentas );

		return $filtradas;
	}

	/**
	 * Límite diario por cuenta (0 = sin límite).
	 */
	public static function daily_limit(): int {
		return max( 0, (int) get_option( 'convoca_publisher_daily_limit', 0 ) );
	}

	/**
	 * ¿Esta cuenta ha llegado ya al límite de hoy?
	 *
	 * El historial es la fuente: una fila correcta por envío, contando solo hoy y
	 * excluyendo las pruebas para no bloquear por una comprobación manual.
	 */
	public static function daily_limit_reached( string $account_id ): bool {
		$limit = self::daily_limit();
		if ( $limit <= 0 ) {
			return false;
		}

		$hoy   = (string) current_time( 'Y-m-d' );
		$count = 0;

		foreach ( (array) get_option( 'convoca_publisher_publish_log', array() ) as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['success'] ) || ! empty( $entry['test'] ) ) {
				continue;
			}
			if ( (string) ( $entry['channel'] ?? '' ) !== $account_id ) {
				continue;
			}
			if ( str_starts_with( (string) ( $entry['time'] ?? '' ), $hoy ) ) {
				++$count;
			}
		}

		return $count >= $limit;
	}

	/**
	 * Envíos que esperan turno o que fallaron (cola de reintentos).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	/**
	 * Condición de la consulta de reintentos: estados y, si se piden, rango de fechas.
	 *
	 * @param int $desde Desde (0 = sin tope).
	 * @param int $hasta Hasta (0 = sin tope).
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	private static function filtro_rango( int $desde, int $hasta ): array {
		$where = 'status IN (%s, %s, %s)';
		$args  = array( Retry::STATUS_PENDING, Retry::STATUS_PROCESSING, Retry::STATUS_FAILED );

		if ( $desde > 0 ) {
			$where .= ' AND next_attempt >= %s';
			$args[] = gmdate( 'Y-m-d H:i:s', $desde );
		}

		if ( $hasta > 0 ) {
			$where .= ' AND next_attempt <= %s';
			$args[] = gmdate( 'Y-m-d H:i:s', $hasta );
		}

		return array( $where, $args );
	}

	/**
	 * Entradas de reintento, con sus datos de presentación.
	 *
	 * @param int $limit Cuántas como mucho.
	 * @param int $desde Desde cuándo (0 = sin tope).
	 * @param int $hasta Hasta cuándo (0 = sin tope).
	 * @return array<int, array<string, mixed>>
	 */
	public static function retry_entries( int $limit = 100, int $desde = 0, int $hasta = 0 ): array {
		global $wpdb;

		$tabla = Retry::table_name();

		// El rango va en el SQL: antes se traían 100 filas y se descartaban en PHP, y en un sitio
		// con cola larga el día que se miraba podía no estar entre ellas (publisher#104).
		[ $where, $args ] = self::filtro_rango( $desde, $hasta );

		$args[] = $limit;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $where son fragmentos propios, los valores van a prepare().
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tabla} WHERE {$where} ORDER BY next_attempt ASC, id ASC LIMIT %d", ...$args ) );

		// Una consulta para los títulos de todas las entradas, no una por fila.
		_prime_post_caches( array_map( 'intval', array_column( (array) $rows, 'post_id' ) ), false, false );

		$entries = array();

		foreach ( (array) $rows as $row ) {
			$when    = ! empty( $row->next_attempt ) ? (int) strtotime( (string) $row->next_attempt . ' UTC' ) : 0;
			$account = convoca_publisher()->get_channel( (string) $row->channel );

			$entries[] = array(
				'kind'         => 'retry',
				'id'           => (int) $row->id,
				'post_id'      => (int) $row->post_id,
				'title'        => (string) get_the_title( (int) $row->post_id ),
				'account'      => (string) $row->channel,
				'account_name' => $account ? $account->get_name() : (string) $row->channel,
				'network'      => $account instanceof Channel_Profile ? $account->get_channel_id() : (string) $row->channel,
				'status'       => (string) $row->status,
				'attempts'     => (int) $row->attempts,
				'error'        => (string) ( $row->error_text ?? '' ),
				'time'         => $when,
			);
		}

		return $entries;
	}

	/**
	 * Lo que ya salió (con su resultado), del historial.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function sent_entries( int $limit = 50 ): array {
		$log     = (array) get_option( 'convoca_publisher_publish_log', array() );
		$entries = array();

		foreach ( array_reverse( $log ) as $entry ) {
			if ( count( $entries ) >= $limit ) {
				break;
			}

			// Las filas de validación no son envíos: son avisos del propio plugin («no hay
			// imagen destacada»). En una lista de «lo último que salió» se leerían como un
			// fallo de la red, y no lo son.
			if ( 'VALIDACIÓN' === (string) ( $entry['channel'] ?? '' ) ) {
				continue;
			}

			$entries[] = array(
				'title'     => (string) ( $entry['title'] ?? '' ),
				'account'   => (string) ( $entry['channel'] ?? '' ),
				'success'   => ! empty( $entry['success'] ),
				'time'      => (string) ( $entry['time'] ?? '' ),
				'detail'    => (string) ( $entry['response'] ?? '' ),
				'permalink' => (string) ( $entry['permalink'] ?? ( ! empty( $entry['post_id'] ) ? get_permalink( (int) $entry['post_id'] ) : '' ) ),
			);
		}

		return $entries;
	}

	/**
	 * Recolocar los envíos para que guarden el intervalo mínimo.
	 *
	 * Función pura (sin tocar la base de datos): recibe la lista ya ordenada o no, la
	 * ordena por hora y adelanta lo que caiga dentro del intervalo del envío anterior.
	 * Es la regla que hace que no salgan cinco publicaciones seguidas, y por eso se
	 * prueba sola.
	 *
	 * @param array<int, array<string, mixed>> $entries
	 *
	 * @return array<int, array<string, mixed>> Las mismas entradas, con `time` recolocado
	 *                                          y `moved` a `true` si se movió.
	 */
	public static function spaced( array $entries, int $interval ): array {
		usort( $entries, static fn( array $a, array $b ): int => ( $a['time'] ?? 0 ) <=> ( $b['time'] ?? 0 ) );

		$anterior = null;
		$por_post = array();

		foreach ( $entries as $i => $entry ) {
			$when = (int) ( $entry['time'] ?? 0 );

			// Un programado con varias cuentas es un solo envío: todas sus filas comparten
			// hora y se mueven juntas, sin contarse como envíos distintos (H-032).
			if ( 'schedule' === ( $entry['kind'] ?? '' ) && isset( $entry['post_id'] ) ) {
				$clave = (int) $entry['post_id'];

				if ( isset( $por_post[ $clave ] ) ) {
					$entry['time']  = $por_post[ $clave ]['time'];
					$entry['moved'] = $por_post[ $clave ]['moved'];
					$entries[ $i ]  = $entry;
					continue;
				}
			} else {
				$clave = null;
			}

			$entry['moved'] = false;

			if ( null !== $anterior && $interval > 0 && $when < $anterior + $interval ) {
				$when           = $anterior + $interval;
				$entry['time']  = $when;
				$entry['moved'] = true;
			}

			$anterior      = $when;
			$entries[ $i ] = $entry;

			if ( null !== $clave ) {
				$por_post[ $clave ] = array(
					'time'  => $when,
					'moved' => $entry['moved'],
				);
			}
		}

		return $entries;
	}

	/**
	 * Recolocar y guardar: los posts movidos cambian su hora, y los reintentos también.
	 *
	 * @return int Cuántos envíos se han recolocado.
	 */
	public static function apply_spacing(): int {
		$interval = self::interval();

		if ( $interval <= 0 ) {
			return 0;
		}

		$ahora   = time();
		$entries = array_merge(
			self::scheduled_entries( $ahora - DAY_IN_SECONDS, $ahora + ( 90 * DAY_IN_SECONDS ) ),
			self::retry_entries()
		);

		$movidos = 0;
		$posts   = array();

		foreach ( self::spaced( $entries, $interval ) as $entry ) {
			if ( empty( $entry['moved'] ) ) {
				continue;
			}

			if ( 'schedule' === $entry['kind'] ) {
				$post_id = (int) $entry['post_id'];

				// El meta es del post, no de la cuenta: se escribe y se cuenta una vez aunque
				// el post tenga varias cuentas (H-032).
				if ( isset( $posts[ $post_id ] ) ) {
					continue;
				}

				$posts[ $post_id ] = true;
				++$movidos;
				update_post_meta( $post_id, self::SCHEDULE_META, (int) $entry['time'] );
				continue;
			}

			++$movidos;

			self::reschedule_retry( (int) $entry['id'], (int) $entry['time'] );
		}

		return $movidos;
	}

	/**
	 * ¿Se puede publicar algo programado ahora mismo, según el espaciado?
	 *
	 * Si el último envío programado fue hace menos que el intervalo, toca esperar.
	 */
	public static function can_publish_now( ?int $now = null ): bool {
		$interval = self::interval();

		if ( $interval <= 0 ) {
			return true;
		}

		$ultimo = (int) get_option( self::LAST_SENT_OPTION, 0 );

		if ( $ultimo <= 0 ) {
			return true;
		}

		return ( $now ?? time() ) >= $ultimo + $interval;
	}

	/**
	 * Anotar que se acaba de publicar algo programado.
	 */
	public static function mark_published( ?int $when = null ): void {
		update_option( self::LAST_SENT_OPTION, $when ?? time(), false );
	}

	/**
	 * Cambiar la hora de envío de un post.
	 */
	public static function reschedule_schedule( int $post_id, int $when ): bool {
		if ( $post_id <= 0 || $when <= 0 ) {
			return false;
		}

		update_post_meta( $post_id, self::SCHEDULE_META, $when );

		return true;
	}

	/**
	 * Quitar de la cola el envío programado de un post (la entrada se queda como está).
	 */
	public static function cancel_schedule( int $post_id ): bool {
		return (bool) delete_post_meta( $post_id, self::SCHEDULE_META );
	}

	/**
	 * Cambiar la hora de un reintento.
	 */
	public static function reschedule_retry( int $id, int $when ): bool {
		global $wpdb;

		return (bool) $wpdb->update(
			Retry::table_name(),
			array( 'next_attempt' => gmdate( 'Y-m-d H:i:s', $when ) ),
			array( 'id' => $id )
		);
	}

	/**
	 * Quitar un reintento de la cola.
	 */
	public static function cancel_retry( int $id ): bool {
		global $wpdb;

		return (bool) $wpdb->delete( Retry::table_name(), array( 'id' => $id ) );
	}
}
