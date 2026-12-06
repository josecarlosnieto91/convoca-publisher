<?php
/**
 * Los cuatro manejadores de la cola, sin `exit`.
 *
 * Vivían en `Admin` mezclados con la pantalla y terminaban en `wp_safe_redirect()` + `exit`, así que
 * ejecutarlos dentro de PHPUnit mataba la corrida. Aquí solo hay lógica: reciben datos ya saneados,
 * tocan la cola y **devuelven un resultado**. Quien redirige y sale es `Admin::terminar()`.
 *
 * Resultado: `array{ok: bool, aviso: string}`. Un `aviso` vacío significa «no hay nada que contar»,
 * que es distinto de un fallo: reprogramar con una fecha inválida no decía nada antes y sigue sin
 * decirlo.
 *
 * @package ConvocaPublisher
 */

namespace ConvocaPublisher;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manejadores de la cola.
 */
final class Manejador_Cola {

	/**
	 * Cuántas entradas se recuperan como mucho en una petición.
	 */
	private const TOPE_POR_PETICION = 10;

	/**
	 * Quitar un envío de la cola.
	 *
	 * @param string $ref Referencia del envío («schedule:12» o «retry:5»).
	 * @return array{ok: bool, aviso: string}
	 */
	public static function cancelar( string $ref ): array {
		if ( ! self::quitar( $ref ) ) {
			return array(
				'ok'    => false,
				'aviso' => __( 'No se ha podido quitar: ese envío ya no estaba en la cola.', 'convoca-publisher' ),
			);
		}

		return array(
			'ok'    => true,
			'aviso' => __( 'Envío quitado de la cola.', 'convoca-publisher' ),
		);
	}

	/**
	 * Reprogramar un envío.
	 *
	 * Con una fecha que no se puede leer no se toca nada y no se avisa: es lo que hacía antes.
	 *
	 * @param string $ref    Referencia del envío.
	 * @param string $dia    Día elegido en el calendario (a las 9:00 del sitio).
	 * @param string $cuando Fecha y hora completas de la lista.
	 * @return array{ok: bool, aviso: string}
	 */
	public static function reprogramar( string $ref, string $dia, string $cuando ): array {
		$sello = self::parse_when( $dia, $cuando );

		// Antes se devolvía `ok=false` con el aviso vacío: el botón no hacía nada y el usuario se
		// quedaba mirando la pantalla sin saber por qué (publisher#51).
		if ( $sello <= 0 ) {
			return array(
				'ok'    => false,
				'aviso' => __( 'La fecha no es válida: revisa el día y la hora.', 'convoca-publisher' ),
			);
		}

		// Un día pasado mandaba el envío al siguiente cron, es decir, se publicaba solo y sin que
		// nadie lo hubiera decidido. Se permite cualquier hora de hoy (arrastrar al día de hoy es
		// normal y el cron ya lo recoge) pero no un día anterior.
		$inicio_hoy = ( new \DateTimeImmutable( 'today', wp_timezone() ) )->getTimestamp();

		if ( $sello < $inicio_hoy ) {
			return array(
				'ok'    => false,
				'aviso' => __( 'Esa fecha ya ha pasado: el envío saldría en la siguiente pasada de la cola.', 'convoca-publisher' ),
			);
		}

		if ( ! self::mover( $ref, $sello ) ) {
			return array(
				'ok'    => false,
				'aviso' => __( 'No se ha podido reprogramar: ese envío ya no estaba en la cola.', 'convoca-publisher' ),
			);
		}

		return array(
			'ok'    => true,
			'aviso' => __( 'Envío reprogramado.', 'convoca-publisher' ),
		);
	}

	/**
	 * Recolocar ahora mismo, sin esperar al cron.
	 *
	 * @return array{ok: bool, aviso: string}
	 */
	public static function recolocar(): array {
		$movidos = Queue::apply_spacing();

		return array(
			'ok'    => $movidos > 0,
			'aviso' => sprintf(
				/* translators: %d: envíos recolocados */
				_n( '%d envío recolocado.', '%d envíos recolocados.', $movidos, 'convoca-publisher' ),
				$movidos
			),
		);
	}

	/**
	/**
	 * Los IDs que se atienden en esta petición.
	 *
	 * Tope por petición: cada envío habla con una API externa con 30 s de espera, así que con
	 * «todos» se podía encadenar dos centenares en una sola petición HTTP y no terminarla nunca
	 * (publisher#52). Lo que queda se coge en la siguiente pasada.
	 *
	 * @param array<int, int|string> $ids IDs pedidos.
	 * @return int[]
	 */
	public static function ids_de_una_pasada( array $ids ): array {
		$limpios = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );

		return array_slice( $limpios, 0, self::TOPE_POR_PETICION );
	}

	/**
	 * Dar salida a mano a lo atrasado (una entrada o todas).
	 *
	 * @param bool $todos   Si se intentan todos los atrasados.
	 * @param int  $post_id Entrada concreta cuando no son todos.
	 * @return array{ok: bool, aviso: string}
	 */
	public static function forzar_atrasados( bool $todos, int $post_id ): array {
		$ids = $todos
			? array_map(
				static fn( array $fila ): int => (int) $fila['post_id'],
				array_merge(
					Queue::overdue(),
					array_map( static fn( int $id ): array => array( 'post_id' => $id ), Queue::needs_help() )
				)
			)
			: array( $post_id );

		$ids    = self::ids_de_una_pasada( $ids );
		$hechos = 0;

		foreach ( $ids as $id ) {
			$publicador = Publisher::instance();

			if ( ! $publicador ) {
				continue;
			}

			$resultado = $publicador->publish_to_accounts( (int) $id, array(), true, true );
			$salio     = false;

			foreach ( $resultado as $cuenta => $envio ) {
				if ( ! Respuestas::es_interna( $cuenta ) && ! empty( $envio['success'] ) ) {
					$salio = true;
				}
			}

			if ( $salio ) {
				Queue::forget_attempts( (int) $id );
				delete_post_meta( (int) $id, Queue::SCHEDULE_META );
				++$hechos;
				continue;
			}

			if ( Queue::count_attempt( (int) $id ) >= Queue::MAX_ATTEMPTS ) {
				Queue::give_up( (int) $id );
				Notifications::ask_for_help( (int) $id, Queue::MAX_ATTEMPTS );
			}
		}

		$aviso = sprintf(
			/* translators: %d: envíos que han salido */
			_n( '%d envío recuperado.', '%d envíos recuperados.', $hechos, 'convoca-publisher' ),
			$hechos
		);

		if ( $todos && count( $ids ) >= self::TOPE_POR_PETICION ) {
			$aviso .= ' ' . __( 'Vuelve a pulsar para seguir con los siguientes.', 'convoca-publisher' );
		}

		return array(
			'ok'    => $hechos > 0,
			'aviso' => $aviso,
		);
	}

	/**
	 * Del formulario a un sello de tiempo del sitio.
	 *
	 * Dos formas de decir cuándo: el día desde el que se suelta un envío en el calendario
	 * (`$dia`, a las 9:00, que es lo que se puede elegir arrastrando) o una fecha y hora
	 * completas (`$cuando`, de la lista de la cola). Todo en la zona horaria del sitio.
	 *
	 * @param string $dia    Día del calendario.
	 * @param string $cuando Fecha y hora completas.
	 * @return int Sello de tiempo, o 0 si no se entiende ninguna de las dos.
	 */
	public static function parse_when( string $dia, string $cuando ): int {
		$tz = wp_timezone();

		if ( '' !== $cuando ) {
			return self::a_sello( 'Y-m-d\TH:i', $cuando, $tz );
		}

		if ( '' !== $dia ) {
			return self::a_sello( 'Y-m-d H:i', $dia . ' 09:00', $tz );
		}

		return 0;
	}

	/**
	 * Una fecha escrita por una persona, a sello de tiempo.
	 *
	 * `createFromFormat` **normaliza en silencio**: `2026-02-31T10:00` se convierte en el 3 de marzo
	 * sin avisar, y el usuario ve un envío que sale un día que no ha elegido. Se compara con lo
	 * escrito y, si no coincide, la fecha no vale (publisher#51).
	 *
	 * @param string                  $formato Formato.
	 * @param string                  $texto   Texto recibido.
	 * @param \DateTimeZone $tz      Zona del sitio.
	 * @return int Sello de tiempo, o 0 si no es una fecha real.
	 */
	private static function a_sello( string $formato, string $texto, \DateTimeZone $tz ): int {
		$fecha = \DateTimeImmutable::createFromFormat( '!' . $formato, $texto, $tz );

		if ( ! $fecha instanceof \DateTimeImmutable ) {
			return 0;
		}

		$errores = \DateTimeImmutable::getLastErrors();

		if ( is_array( $errores ) && ( $errores['warning_count'] > 0 || $errores['error_count'] > 0 ) ) {
			return 0;
		}

		// La comparación es la que caza el 31 de febrero: `createFromFormat` no da error, da marzo.
		if ( $fecha->format( $formato ) !== $texto ) {
			return 0;
		}

		return $fecha->getTimestamp();
	}

	/**
	 * Referencia de un envío: tipo e identificador.
	 *
	 * @param string $ref «schedule:12» o «retry:5».
	 * @return array{0: string, 1: int} Tipo e identificador (0 si no hay).
	 */
	private static function partes( string $ref ): array {
		[$kind, $id] = array_pad( explode( ':', $ref, 2 ), 2, '' );

		return array( (string) $kind, (int) $id );
	}

	/**
	 * Mueve un envío a otra hora.
	 *
	 * @param string $ref  Referencia del envío.
	 * @param int    $when Sello de destino.
	 */
	private static function mover( string $ref, int $when ): bool {
		[$kind, $id] = self::partes( $ref );

		if ( $id <= 0 ) {
			return false;
		}

		return 'retry' === $kind ? Queue::reschedule_retry( $id, $when ) : Queue::reschedule_schedule( $id, $when );
	}

	/**
	 * Quita un envío de la cola.
	 *
	 * @param string $ref Referencia del envío.
	 */
	private static function quitar( string $ref ): bool {
		[$kind, $id] = self::partes( $ref );

		if ( $id <= 0 ) {
			return false;
		}

		return 'retry' === $kind ? Queue::cancel_retry( $id ) : Queue::cancel_schedule( $id );
	}
}
