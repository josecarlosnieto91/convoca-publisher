<?php

namespace ConvocaPublisher\Tests;

use ConvocaPublisher\Vista_Cola;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * La semana se calcula sobre un día que existe de verdad.
 *
 * `queue_week_start()` acotaba el día a 31, y `2026-02-31` desborda a marzo: en la vista de febrero el
 * título decía «Semana del 2 de marzo». No era explotable, pero el calendario mentía justo en el mes
 * que se estaba mirando.
 *
 * Auditoría 2026-12 (publisher#108).
 */
class SemanaDelCalendarioTest extends TestCase {

	/**
	 * Calcula la semana como lo hace la vista.
	 *
	 * @param int $anio Año.
	 * @param int $mes  Mes.
	 * @param int $dia  Día.
	 * @return \DateTimeImmutable
	 */
	private function semana( int $anio, int $mes, int $dia ): \DateTimeImmutable {
		$metodo = new ReflectionMethod( Vista_Cola::class, 'queue_week_start' );

		return $metodo->invoke( null, $anio, $mes, $dia );
	}

	/**
	 * Un 31 de febrero no salta a marzo: se queda en el último día de febrero.
	 */
	public function test_el_31_de_febrero_se_queda_en_febrero(): void {
		$inicio = $this->semana( 2026, 2, 31 );

		// La semana del 28 de febrero empieza el 23 y termina en marzo: lo que se comprueba es que el
		// día de referencia es el 28 y no el 3 de marzo, que es adonde desbordaba antes.
		$this->assertSame( '2026-02-23', $inicio->format( 'Y-m-d' ) );
		$this->assertTrue(
			$inicio <= new \DateTimeImmutable( '2026-02-28 23:59:59' ) && $inicio->modify( '+6 days' ) >= new \DateTimeImmutable( '2026-02-28 00:00:00' ),
			'la semana tiene que contener el último día de febrero'
		);
	}

	/**
	 * Un 30 de febrero tampoco.
	 */
	public function test_el_30_de_febrero_tampoco_salta(): void {
		$inicio = $this->semana( 2026, 2, 30 );

		$this->assertSame( '2026-02', $inicio->format( 'Y-m' ) );
	}

	/**
	 * Un día normal no se toca: la semana del 15 de julio es la que es.
	 */
	public function test_un_dia_normal_se_respeta(): void {
		// 15 de julio de 2026 es miércoles; su semana empieza el lunes 13.
		$this->assertSame( '2026-07-13', $this->semana( 2026, 7, 15 )->format( 'Y-m-d' ) );
	}

	/**
	 * El día 1 tiene que seguir funcionando (es el caso en que antes se acotaba a la baja).
	 */
	public function test_el_dia_uno_funciona(): void {
		$this->assertSame( '2026-06-29', $this->semana( 2026, 7, 1 )->format( 'Y-m-d' ) );
	}

	/**
	 * Y un 29 de febrero de año bisiesto.
	 */
	public function test_el_29_de_febrero_de_un_bisiesto(): void {
		$inicio = $this->semana( 2028, 2, 29 );

		$this->assertSame( '2028-02', $inicio->format( 'Y-m' ) );
	}
}
