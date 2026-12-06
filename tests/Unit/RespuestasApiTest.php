<?php

namespace ConvocaPublisher\Tests;

use ConvocaPublisher\Channels\Googlemybusiness;
use ConvocaPublisher\Channels\Telegram;
use PHPUnit\Framework\TestCase;

/**
 * Las respuestas de las API se miran antes de indexarlas.
 *
 * - `post_id` es texto en el contrato de la interfaz, y las API devuelven números (publisher#122).
 * - Un `details[].reason` que no sea un texto lanzaba «Array to string conversion» al convertirlo
 *   (publisher#110).
 *
 * Los dobles están en `tests/stubs.php`: `wp_remote_post` devuelve lo que haya en
 * `$GLOBALS['__ap_http_response']`.
 */
class RespuestasApiTest extends TestCase {

	/**
	 * Entorno limpio.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['_cp_test_http_queue'] = array();
		$GLOBALS['_cp_test_options']    = array();
	}

	/**
	 * Limpieza.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['_cp_test_http_queue'] = array();

		parent::tearDown();
	}

	/**
	 * Prepara una respuesta HTTP.
	 *
	 * @param int    $codigo Código.
	 * @param string $cuerpo Cuerpo.
	 * @return void
	 */
	private function responder( int $codigo, string $cuerpo ): void {
		$GLOBALS['_cp_test_http_queue'][] = array(
			'response' => array( 'code' => $codigo ),
			'body'     => $cuerpo,
		);
	}

	// ── #122 ─────────────────────────────────────────────────────────────────────────────

	/**
	 * Un `message_id` numérico sale como texto, que es lo que promete la interfaz.
	 */
	public function test_telegram_devuelve_el_post_id_como_texto(): void {
		$GLOBALS['_cp_test_options']['convoca_publisher_telegram_token']   = 'token-de-prueba';
		$GLOBALS['_cp_test_options']['convoca_publisher_telegram_chat_id'] = '-100123';

		$this->responder( 200, (string) wp_json_encode( array( 'ok' => true, 'result' => array( 'message_id' => 4242 ) ) ) );

		$resultado = ( new Telegram() )->publish( 1, 'Hola', 'https://ejemplo.test/' );

		$this->assertTrue( $resultado['success'] );
		$this->assertIsString( $resultado['post_id'], 'el contrato pide texto' );
		$this->assertSame( '4242', $resultado['post_id'] );
	}

	/**
	 * Un cuerpo que no es JSON no revienta: dice que no.
	 */
	public function test_telegram_con_cuerpo_no_json_dice_que_no(): void {
		$GLOBALS['_cp_test_options']['convoca_publisher_telegram_token']   = 'token-de-prueba';
		$GLOBALS['_cp_test_options']['convoca_publisher_telegram_chat_id'] = '-100123';

		$this->responder( 500, '<html>error del servidor</html>' );

		$resultado = ( new Telegram() )->publish( 1, 'Hola', 'https://ejemplo.test/' );

		$this->assertFalse( $resultado['success'] );
		$this->assertNotEmpty( $resultado['error'], 'y tiene que decir por qué' );
	}

	// ── #110 ─────────────────────────────────────────────────────────────────────────────

	/**
	 * Un `details` con un texto suelto no lanza aviso y se aprovecha como detalle.
	 */
	public function test_google_tolera_details_con_texto(): void {
		$mensaje = Googlemybusiness::api_error(
			array(
				'error' => array(
					'message' => 'Request contains an invalid argument.',
					'status'  => 'INVALID_ARGUMENT',
					'details' => array( 'algo suelto', array( 'reason' => 'BAD_FIELD', 'field' => 'summary' ) ),
				),
			),
			400
		);

		$this->assertStringContainsString( 'algo suelto', $mensaje );
		$this->assertStringContainsString( 'BAD_FIELD', $mensaje );
		$this->assertStringContainsString( 'summary', $mensaje );
		$this->assertStringContainsString( 'HTTP 400', $mensaje );
	}

	/**
	 * Y con `reason` y `field` anidados no convierte un array a texto.
	 */
	public function test_google_no_convierte_arrays_a_texto(): void {
		$mensaje = Googlemybusiness::api_error(
			array(
				'error' => array(
					'message' => array( 'no soy un texto' ),
					'details' => array(
						array(
							'reason' => array( 'anidado' ),
							'field'  => array( 'también' ),
						),
					),
				),
			),
			400
		);

		$this->assertStringContainsString( 'HTTP 400', $mensaje );
		$this->assertStringNotContainsString( 'Array', $mensaje );
	}
}
