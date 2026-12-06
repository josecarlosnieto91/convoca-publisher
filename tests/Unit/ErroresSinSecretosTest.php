<?php

namespace ConvocaPublisher\Tests\Unit;

use ConvocaPublisher\Historial;
use ConvocaPublisher\Secrets;
use PHPUnit\Framework\TestCase;

/**
 * Los mensajes de error de las API no se guardan ni se mandan en claro.
 *
 * - Una URL con `?access_token=…` dentro de un mensaje de error acababa en la opción del historial,
 *   en el metabox y en el correo a los administradores (publisher#72).
 * - Y sin tope: una traza de 40 KB entraba entera en una opción (publisher#73).
 */
final class ErroresSinSecretosTest extends TestCase {

	/**
	 * Entorno limpio.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['_cp_test_options'] = array();
	}

	/**
	 * Una URL con token se redacta.
	 */
	public function test_una_url_con_access_token_se_redacta(): void {
		$texto = Secrets::redact( 'Error 401 en https://api.ejemplo.test/v1/post?access_token=SECRETO123&id=7' );

		$this->assertStringNotContainsString( 'SECRETO123', $texto );
		$this->assertStringContainsString( 'access_token=***', $texto );
		$this->assertStringContainsString( 'id=7', $texto, 'lo que no es secreto se queda, para poder depurar' );
	}

	/**
	 * Una cabecera `Bearer` también.
	 */
	public function test_una_cabecera_bearer_se_redacta(): void {
		$texto = Secrets::redact( 'Rechazado. Authorization: Bearer eyJhbGciOiJIUzI1NiJ9.abc.def' );

		$this->assertStringNotContainsString( 'eyJhbGciOiJIUzI1NiJ9', $texto );
		$this->assertStringContainsString( 'Bearer ***', $texto );
	}

	/**
	 * Y `api_key=` en una URL.
	 */
	public function test_una_api_key_se_redacta(): void {
		$texto = Secrets::redact( 'GET https://api.ejemplo.test/?api_key=CLAVE_LARGA_1234&x=1' );

		$this->assertStringNotContainsString( 'CLAVE_LARGA_1234', $texto );
	}

	/**
	 * Un token guardado en los ajustes no aparece aunque venga suelto.
	 */
	public function test_un_token_de_los_ajustes_se_redacta(): void {
		$GLOBALS['_cp_test_options']['convoca_publisher_telegram_token'] = '123456789:AAH-abcdefghijklmnopqrstuvwxyz';

		$texto = Secrets::redact( 'falló con 123456789:AAH-abcdefghijklmnopqrstuvwxyz al enviar' );

		$this->assertStringNotContainsString( 'AAH-abcdefghijklmnopqrstuvwxyz', $texto );
	}

	// ── #72 y #73, en el punto de escritura ─────────────────────────────────────────────

	/**
	 * Lo que se guarda en el historial ya viene redactado.
	 */
	public function test_el_historial_guarda_el_error_redactado(): void {
		Historial::anadir(
			array(
				'post_id'  => 1,
				'title'    => 'Una entrada',
				'channel'  => 'telegram',
				'success'  => false,
				'error'    => 'Error en https://api.test/send?access_token=SECRETO999',
			)
		);

		$entradas = Historial::leer();

		$this->assertCount( 1, $entradas );
		$this->assertStringNotContainsString( 'SECRETO999', (string) $entradas[0]['error'] );
	}

	/**
	 * Y los textos enormes se recortan.
	 */
	public function test_el_historial_recorta_los_textos_enormes(): void {
		Historial::anadir(
			array(
				'post_id' => 1,
				'title'   => 'Una entrada',
				'channel' => 'telegram',
				'success' => false,
				'error'   => str_repeat( 'x', 5000 ),
			)
		);

		$entradas = Historial::leer();

		$this->assertLessThan( 600, strlen( (string) $entradas[0]['error'] ) );
		$this->assertStringEndsWith( '…', (string) $entradas[0]['error'], 'y se ve que está recortado' );
	}

	/**
	 * Un mensaje normal no se toca.
	 */
	public function test_un_mensaje_normal_se_queda_igual(): void {
		Historial::anadir(
			array(
				'post_id' => 1,
				'title'   => 'Una entrada',
				'channel' => 'telegram',
				'success' => true,
				'error'   => 'Rechazado por moderación.',
			)
		);

		$entradas = Historial::leer();

		$this->assertSame( 'Rechazado por moderación.', $entradas[0]['error'] );
	}
}
