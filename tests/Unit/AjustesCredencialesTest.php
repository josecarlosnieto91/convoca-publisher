<?php

namespace ConvocaPublisher\Tests\Unit;

use ConvocaPublisher\Admin;
use ConvocaPublisher\Ajustes;
use ConvocaPublisher\Channels\Linkedin;
use ConvocaPublisher\Channels\Tiktok;
use PHPUnit\Framework\TestCase;

/**
 * Las credenciales se leen, se limpian y se validan en un solo sitio.
 *
 * - `get_option()` devuelve `mixed` y una función `: string` no lo garantiza (publisher#106).
 * - `sanitize_text_field` está hecho para texto visible y **altera** credenciales (publisher#56).
 * - `validate_settings` solo miraba que no estuviera vacío (publisher#125).
 * - El token de TikTok se medía con umbrales mágicos de 20 a 512 caracteres (publisher#124).
 */
final class AjustesCredencialesTest extends TestCase {

	/**
	 * Entorno limpio.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['_cp_test_options'] = array();
	}

	// ── #106 ────────────────────────────────────────────────────────────────────────────

	/**
	 * Lo que hay guardado, como texto.
	 */
	public function test_texto_devuelve_la_opcion_como_texto(): void {
		$GLOBALS['_cp_test_options']['convoca_publisher_probar'] = 'valor';

		$this->assertSame( 'valor', Ajustes::texto( 'convoca_publisher_probar' ) );
	}

	/**
	 * Un array guardado por error no revienta una función tipada `: string`.
	 */
	public function test_texto_no_devuelve_un_array(): void {
		$GLOBALS['_cp_test_options']['convoca_publisher_probar'] = array( 'a', 'b' );

		$this->assertSame( '', Ajustes::texto( 'convoca_publisher_probar' ) );
		$this->assertSame( 'por-defecto', Ajustes::texto( 'convoca_publisher_probar', 'por-defecto' ) );
	}

	// ── #56 ────────────────────────────────────────────────────────────────────────────

	/**
	 * Lo que un token puede llevar no se toca: `<`, `>`, `+`, `/`, `=` y comillas.
	 */
	public function test_una_credencial_conserva_los_caracteres_validos(): void {
		$token = 'abc+def/ghi=123<>"\'jkl';

		$this->assertSame( $token, Ajustes::credencial( $token ) );
	}

	/**
	 * El formulario de una cuenta no puede pasar la credencial por texto visible (H-123).
	 */
	public function test_el_formulario_de_cuenta_conserva_el_token_tal_cual(): void {
		$campos = array(
			'convoca_publisher_telegram_token'   => array( 'type' => 'password' ),
			'convoca_publisher_telegram_chat_id' => array( 'type' => 'text' ),
		);
		$valor  = 'abc' . '<def>ghi% jkl  mn';
		$salida = Admin::ajustes_del_formulario(
			$campos,
			array(
				'convoca_publisher_telegram_token'   => $valor,
				'convoca_publisher_telegram_chat_id' => '-100',
			)
		);

		$this->assertSame( $valor, $salida['convoca_publisher_telegram_token'], 'La credencial no se corrompe al guardar.' );
	}

	/**
	 * Un secreto vacío conserva el anterior.
	 */
	public function test_el_formulario_de_cuenta_conserva_el_secreto_vacio(): void {
		$campos = array(
			'convoca_publisher_telegram_token' => array( 'type' => 'password' ),
		);

		$salida = Admin::ajustes_del_formulario(
			$campos,
			array( 'convoca_publisher_telegram_token' => '' ),
			array( 'convoca_publisher_telegram_token' => 'anterior-de-prueba' )
		);

		$this->assertSame( 'anterior-de-prueba', $salida['convoca_publisher_telegram_token'] );
	}

	/**
	 * Guardar una cuenta valida con el canal: un valor con espacios se rechaza antes (H-123).
	 */
	public function test_el_formulario_de_cuenta_valida_con_el_canal(): void {
		$errores = Admin::validar_ajustes(
			'linkedin',
			array(
				'convoca_publisher_linkedin_token' => 'tok en',
				'convoca_publisher_linkedin_urn'   => 'organization:123',
			)
		);

		$this->assertCount( 2, $errores, 'El canal dice qué campos no valen.' );
	}

	/**
	 * Los caracteres de control y los espacios de los extremos sí se quitan.
	 */
	public function test_una_credencial_pierde_controles_y_extremos(): void {
		$this->assertSame( 'token-bueno', Ajustes::credencial( "  token-bueno\n" ) );
		// El tabulador se **quita**, no se cambia por un guion: inventar caracteres en una credencial
		// es peor que quitarlos, porque el resultado parece legítimo y no lo es.
		$this->assertSame( 'tokenbueno', Ajustes::credencial( "token\tbueno" ) );
		$this->assertSame( '', Ajustes::credencial( array( 'no soy texto' ) ) );
	}

	/**
	 * Y no colapsa los espacios de en medio como haría `sanitize_text_field`: eso lo dirá el
	 * validador, que es quien tiene que decidir si un espacio invalida el token.
	 */
	public function test_una_credencial_no_colapsa_los_espacios_internos(): void {
		$this->assertSame( 'con espacio', Ajustes::credencial( 'con espacio' ) );
	}

	// ── #125 y #124 ────────────────────────────────────────────────────────────────────

	/**
	 * Los motivos por los que una credencial no puede serlo.
	 */
	public function test_los_motivos_de_una_credencial_invalida(): void {
		$this->assertSame( 'está vacío', Ajustes::motivo_invalido( 'convoca_publisher_x_token', '' ) );
		$this->assertStringContainsString( 'espacios', Ajustes::motivo_invalido( 'convoca_publisher_x_token', 'a b' ) );
		$this->assertStringContainsString( 'demasiado largo', Ajustes::motivo_invalido( 'convoca_publisher_x_token', str_repeat( 'a', 5000 ) ) );
	}

	/**
	 * La URN de LinkedIn tiene forma fija y se comprueba.
	 */
	public function test_la_urn_de_linkedin_se_comprueba(): void {
		$this->assertSame( '', Ajustes::motivo_invalido( 'convoca_publisher_linkedin_urn', 'urn:li:organization:123' ) );
		$this->assertStringContainsString( 'urn:li:', Ajustes::motivo_invalido( 'convoca_publisher_linkedin_urn', 'organization:123' ) );
	}

	/**
	 * Y un token sin forma fija se acepta a cualquier longitud razonable.
	 *
	 * Antes, TikTok rechazaba cualquier token de más de 512 caracteres: los JWT de verdad pasan de
	 * 700 cuando el proveedor añade claims.
	 */
	public function test_un_token_largo_se_acepta(): void {
		$jwt = str_repeat( 'eyJhbGciOi.eyJzdWIiOi.', 40 );

		$this->assertGreaterThan( 512, strlen( $jwt ) );
		$this->assertSame( '', Ajustes::motivo_invalido( 'convoca_publisher_tiktok_token', $jwt ) );
	}

	/**
	 * LinkedIn dice qué campo está mal, no solo que falta algo.
	 */
	public function test_linkedin_explica_que_campo_esta_mal(): void {
		$errores = ( new Linkedin() )->validate_settings(
			array(
				'convoca_publisher_linkedin_token' => 'tok en',
				'convoca_publisher_linkedin_urn'   => 'organization:123',
			)
		);

		$this->assertCount( 2, $errores );
		$this->assertStringContainsString( 'El token de LinkedIn', $errores[0] );
		$this->assertStringContainsString( 'urn:li:', $errores[1] );
	}

	/**
	 * Con los datos bien, LinkedIn no se queja.
	 */
	public function test_linkedin_con_datos_buenos_no_se_queja(): void {
		$errores = ( new Linkedin() )->validate_settings(
			array(
				'convoca_publisher_linkedin_token' => 'tok3n.s1n.espacios',
				'convoca_publisher_linkedin_urn'   => 'urn:li:organization:123',
			)
		);

		$this->assertSame( array(), $errores );
	}

	/**
	 * TikTok deja de rechazar un token largo.
	 */
	public function test_tiktok_acepta_un_token_largo(): void {
		$GLOBALS['_cp_test_options']['convoca_publisher_tiktok_token']   = str_repeat( 'a', 700 );
		$GLOBALS['_cp_test_options']['convoca_publisher_tiktok_open_id'] = str_repeat( 'b', 40 );

		$GLOBALS['_cp_test_http_queue'] = array(
			array(
				'response' => array( 'code' => 200 ),
				'body'     => (string) wp_json_encode( array( 'data' => array( 'user' => array( 'open_id' => str_repeat( 'b', 40 ) ) ) ) ),
			),
		);

		$resultado = ( new Tiktok() )->verify_connection();

		$this->assertStringNotContainsString( 'longitud', (string) ( $resultado['message'] ?? '' ) );
	}
}
