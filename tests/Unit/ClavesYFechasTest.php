<?php

namespace ConvocaPublisher\Tests\Unit;

use ConvocaPublisher\Manejador_Cola;
use ConvocaPublisher\Respuestas;
use PHPUnit\Framework\TestCase;

/**
 * Claves de resultado y fechas escritas por una persona.
 *
 * - `$cuenta[0]` sobre una clave numérica o vacía avisa y no detecta las claves internas
 *   (publisher#71, #50).
 * - `createFromFormat` normaliza en silencio: `2026-02-31` se convierte en marzo (publisher#51).
 */
final class ClavesYFechasTest extends TestCase {

	/**
	 * Entorno limpio.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		\cp_test_reset();

		$GLOBALS['_cp_test_options'] = array();
	}

	// ── #71 y #50 ───────────────────────────────────────────────────────────────────────

	/**
	 * Las claves internas se reconocen sin indexar la cadena.
	 */
	public function test_las_claves_internas_se_reconocen(): void {
		$this->assertTrue( Respuestas::es_interna( '_warnings' ) );
		$this->assertFalse( Respuestas::es_interna( 'facebook' ) );
	}

	/**
	 * Una clave numérica no revienta.
	 *
	 * `$cuenta[0]` sobre un `int` da `null` con aviso en PHP 8.
	 */
	public function test_una_clave_numerica_no_revienta(): void {
		$this->assertFalse( Respuestas::es_interna( 123 ) );
		$this->assertFalse( Respuestas::es_interna( 0 ) );
	}

	/**
	 * Y una cadena vacía tampoco.
	 */
	public function test_una_clave_vacia_no_revienta(): void {
		$this->assertFalse( Respuestas::es_interna( '' ) );
		$this->assertFalse( Respuestas::es_interna( null ) );
		$this->assertTrue( Respuestas::es_interna( '_' ) );
	}

	// ── #51 ────────────────────────────────────────────────────────────────────────────

	/**
	 * Una fecha real se convierte a sello.
	 */
	public function test_una_fecha_real(): void {
		$sello = Manejador_Cola::parse_when( '', '2030-07-15T10:00' );

		$this->assertGreaterThan( 0, $sello );
		$this->assertSame( '2030-07-15 10:00', wp_date( 'Y-m-d H:i', $sello ) );
	}

	/**
	 * El 31 de febrero **no se normaliza a marzo**: se rechaza.
	 */
	public function test_el_31_de_febrero_se_rechaza(): void {
		$this->assertSame( 0, Manejador_Cola::parse_when( '', '2030-02-31T10:00' ) );
		$this->assertSame( 0, Manejador_Cola::parse_when( '', '2030-13-01T10:00' ) );
		$this->assertSame( 0, Manejador_Cola::parse_when( '', '2030-04-31T10:00' ) );
	}

	/**
	 * Y un 29 de febrero de un año que no es bisiesto, tampoco.
	 */
	public function test_el_29_de_febrero_no_bisiesto_se_rechaza(): void {
		$this->assertSame( 0, Manejador_Cola::parse_when( '', '2030-02-29T10:00' ) );
		$this->assertGreaterThan( 0, Manejador_Cola::parse_when( '', '2032-02-29T10:00' ), '2032 sí es bisiesto' );
	}

	/**
	 * El día del calendario también se valida.
	 */
	public function test_el_dia_del_calendario_tambien(): void {
		$this->assertSame( 0, Manejador_Cola::parse_when( '2030-02-31', '' ) );
		$this->assertGreaterThan( 0, Manejador_Cola::parse_when( '2030-03-01', '' ) );
	}

	/**
	 * Una fecha ilegible sigue sin valer.
	 */
	public function test_una_fecha_ilegible(): void {
		$this->assertSame( 0, Manejador_Cola::parse_when( '', 'mañana por la tarde' ) );
		$this->assertSame( 0, Manejador_Cola::parse_when( '', '' ) );
	}

	/**
	 * Reprogramar al pasado se rechaza, y se dice por qué.
	 *
	 * Un día pasado mandaba el envío al siguiente cron: se publicaba solo.
	 */
	public function test_reprogramar_al_pasado_se_rechaza_con_aviso(): void {
		$resultado = Manejador_Cola::reprogramar( 'schedule:no-existe', '2020-01-01', '' );

		$this->assertFalse( $resultado['ok'] );
		$this->assertStringContainsString( 'ya ha pasado', $resultado['aviso'] );
	}
}
