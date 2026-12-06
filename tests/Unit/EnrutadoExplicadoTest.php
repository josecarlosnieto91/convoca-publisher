<?php

/**
 * Enrutado: qué se guarda y qué se explica cuando una entrada se queda sin destino.
 *
 * @package ConvocaPublisher\Tests
 */

namespace ConvocaPublisher\Tests\Unit;

use ConvocaPublisher\Routing;
use PHPUnit\Framework\TestCase;

/**
 * publisher#92 — los ids de cuenta borrados no pueden dejar una entrada sin destino en silencio.
 */
final class EnrutadoExplicadoTest extends TestCase {

	/**
	 * Entorno limpio.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		\cp_test_reset();

		$GLOBALS['_cp_test_options']    = array();
		$GLOBALS['_cp_test_categories'] = array();
		$GLOBALS['_cp_test_tags']       = array();
	}

	/**
	 * Los IDs se guardan como texto limpio; no se descarta un id por su forma.
	 */
	public function test_los_ids_se_guardan_como_texto(): void {
		$GLOBALS['_cp_test_options'][ Routing::OPTION ] = array(
			'cat_3' => array( 'facebook', '  l1  ', '', '0', array( 'no' ), 'facebook' ),
		);

		$reglas = Routing::rules();

		$this->assertSame( array( 'facebook', 'l1' ), $reglas['cat_3'] ?? null );
	}

	/**
	 * Sin reglas no hay nada que explicar.
	 */
	public function test_sin_reglas_no_hay_aviso(): void {
		$this->assertSame( '', Routing::no_match_note( 5 ) );
	}

	/**
	 * Si la entrada no toca ninguna regla, se dice eso.
	 */
	public function test_si_no_coincide_con_ninguna_regla_lo_dice(): void {
		$GLOBALS['_cp_test_categories'][5] = array( 1 );
		$GLOBALS['_cp_test_options'][ Routing::OPTION ] = array( 'cat_9' => array( 'facebook' ) );

		$this->assertStringContainsString( 'no coincide con ninguna regla', Routing::no_match_note( 5 ) );
	}

	/**
	 * Si coincide pero la cuenta ya no existe, el aviso manda al enrutado, no a la categoría.
	 *
	 * Antes salía «no coincide con ninguna regla», que es falso y manda al editor a revisar la
	 * categoría cuando el problema está en una cuenta que se borró.
	 */
	public function test_si_la_cuenta_ya_no_existe_lo_dice(): void {
		$GLOBALS['_cp_test_categories'][5] = array( 3 );
		$GLOBALS['_cp_test_options'][ Routing::OPTION ] = array( 'cat_3' => array( 'cuenta-borrada' ) );

		$aviso = Routing::no_match_note( 5 );

		$this->assertStringContainsString( 'cuentas que ya no existen', $aviso );
		$this->assertStringNotContainsString( 'no coincide', $aviso, 'la entrada sí coincide: lo que falta es la cuenta' );
	}
}
