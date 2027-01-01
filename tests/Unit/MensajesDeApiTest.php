<?php

namespace ConvocaPublisher\Tests\Unit;

use ConvocaPublisher\Channels\Linkedin;
use ConvocaPublisher\Respuestas;
use PHPUnit\Framework\TestCase;

/**
 * Los mensajes de las API se convierten en texto una sola vez.
 *
 * - `$body_resp['message']` se devolvía sin comprobar el tipo: si venía un array, se concatenaba
 *   antes de `esc_html` y salía «Array» con un aviso de PHP (publisher#123).
 * - Un mensaje de error puede traer la URL de la llamada, con el token dentro (ya visto en #72).
 */
final class MensajesDeApiTest extends TestCase {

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
	 * Un mensaje normal se devuelve tal cual.
	 */
	public function test_un_mensaje_normal(): void {
		$this->assertSame(
			'Invalid value',
			Respuestas::mensaje( array( 'message' => 'Invalid value' ) )
		);
	}

	/**
	 * El mensaje anidado en `error` (Meta, Google) se encuentra, y si es de credencial se
	 * añade la frase en castellano con el siguiente paso (publisher#151).
	 */
	public function test_el_mensaje_anidado_en_error(): void {
		$texto = Respuestas::mensaje( array( 'error' => array( 'message' => 'Invalid OAuth access token.', 'code' => 190 ) ) );

		$this->assertStringContainsString( 'Invalid OAuth access token.', $texto );
		$this->assertStringContainsString( 'Revisa la credencial en Canales', $texto, 'Los fallos de credencial traen qué hacer.' );
	}

	/**
	 * Y `error_description` (LinkedIn, Google).
	 */
	public function test_el_mensaje_en_error_description(): void {
		$texto = Respuestas::mensaje( array( 'error_description' => 'invalid_grant' ) );

		$this->assertStringContainsString( 'invalid_grant', $texto );
		$this->assertStringContainsString( 'Revisa la credencial en Canales', $texto );
	}

	/**
	 * Un error de datos no se disfraza de credencial.
	 */
	public function test_un_error_que_no_es_de_credencial_no_lleva_la_frase(): void {
		$texto = Respuestas::mensaje( array( 'message' => 'Invalid value' ) );

		$this->assertStringNotContainsString( 'Revisa la credencial', $texto );
	}

	/**
	 * Un mensaje que es un array no sale como «Array».
	 */
	public function test_un_mensaje_que_es_array_no_se_concatena(): void {
		$texto = Respuestas::mensaje( array( 'message' => array( 'no', 'soy', 'texto' ) ), 'sin detalle' );

		$this->assertSame( 'sin detalle', $texto );
		$this->assertStringNotContainsString( 'Array', $texto );
	}

	/**
	 * Un cuerpo que no es array ni texto devuelve el defecto.
	 */
	public function test_un_cuerpo_que_no_es_nada_util(): void {
		$this->assertSame( 'sin detalle', Respuestas::mensaje( null, 'sin detalle' ) );
		$this->assertSame( 'sin detalle', Respuestas::mensaje( 42, 'sin detalle' ) );
	}

	/**
	 * Las etiquetas HTML se quitan, pero los `<` de una comparación se quedan.
	 */
	public function test_las_etiquetas_se_quitan_y_los_comparadores_se_quedan(): void {
		$this->assertSame(
			'value must be < 100',
			Respuestas::mensaje( array( 'message' => 'value must be < 100' ) )
		);

		$this->assertSame(
			'error real',
			Respuestas::mensaje( array( 'message' => '<b>error</b> <script>alert(1)</script>real' ) )
		);
	}

	/**
	 * Y un token en la URL del mensaje no sale.
	 */
	public function test_un_token_dentro_del_mensaje_no_sale(): void {
		$texto = Respuestas::mensaje(
			array( 'message' => 'POST https://api.linkedin.com/v2/ugcPosts?access_token=SECRETO123 falló' )
		);

		$this->assertStringNotContainsString( 'SECRETO123', $texto );
	}

	/**
	 * LinkedIn devuelve el mensaje ya saneado (el caso que citaba el informe).
	 */
	public function test_linkedin_devuelve_texto_saneado(): void {
		$GLOBALS['_cp_test_options']['convoca_publisher_linkedin_token'] = 'token-de-prueba';
		$GLOBALS['_cp_test_options']['convoca_publisher_linkedin_urn']   = 'urn:li:organization:1';

		$GLOBALS['_cp_test_http_queue'] = array(
			array(
				'response' => array( 'code' => 400 ),
				'body'     => (string) wp_json_encode( array( 'message' => array( 'raro' ), 'status' => 400 ) ),
			),
		);

		$resultado = ( new Linkedin() )->publish( 1, 'Hola', 'https://ejemplo.test/' );

		$this->assertFalse( $resultado['success'] );
		$this->assertIsString( $resultado['error'] );
		$this->assertStringNotContainsString( 'Array', $resultado['error'] );
		$this->assertNotSame( '', $resultado['error'], 'y dice algo útil' );
	}
}
