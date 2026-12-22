<?php

namespace ConvocaPublisher\Tests\Unit;

use ConvocaPublisher\Publisher;
use PHPUnit\Framework\TestCase;

/**
 * Las plantillas sustituyen una vez y el extracto no arrastra filtros ajenos.
 *
 * - `str_ireplace` sustituye en secuencia: si el **título** de una entrada contiene `{url}`, se
 *   expandía en una pasada posterior y el mensaje enviado no coincidía con el título (publisher#75).
 * - `get_the_excerpt()` en el editor o en un cron aplica los filtros de excerpt de todo el sitio,
 *   fuera de su contexto (publisher#76).
 */
final class PlantillasYSustitucionTest extends TestCase {

	/**
	 * Entorno limpio.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		\cp_test_reset();

		$GLOBALS['_cp_test_options'] = array();
		$GLOBALS['_cp_test_titles']  = array();
		$GLOBALS['_cp_test_status']  = array();
	}

	/**
	 * El publicador con un extracto previsible.
	 *
	 * @return Publisher
	 */
	private function publicador(): Publisher {
		return new Publisher( array() );
	}

	/**
	 * Un título con una variable dentro **no** se expande.
	 */
	public function test_una_variable_dentro_del_titulo_no_se_expande(): void {
		$post               = new \WP_Post(
			array(
				'ID'           => 10,
				'post_title'   => 'Reunión sobre {url} y {author}',
				'post_content' => 'Contenido.',
				'post_author'  => 1,
			)
		);

		$mensaje = $this->publicador()->render_template( $post, '{title} — {url}', 'https://ejemplo.test/x' );

		$this->assertStringContainsString( 'Reunión sobre {url} y {author}', $mensaje, 'el título se copia tal cual' );
		$this->assertStringContainsString( 'https://ejemplo.test/x', $mensaje );
	}

	/**
	 * Y con `{featured_image}` tampoco: no hay forma de que un autor inyecte una variable.
	 */
	public function test_un_autor_no_puede_inyectar_variables(): void {
		$post               = new \WP_Post(
			array(
				'ID'           => 10,
				'post_title'   => 'Fiesta {featured_image}',
				'post_content' => 'Contenido.',
				'post_author'  => 1,
			)
		);

		$mensaje = $this->publicador()->render_template( $post, '{title}', 'https://ejemplo.test/x' );

		$this->assertSame( 'Fiesta {featured_image}', $mensaje );
	}

	/**
	 * Las variables de verdad se sustituyen, y sin distinguir mayúsculas.
	 */
	public function test_las_variables_se_sustituyen_sin_distinguir_mayusculas(): void {
		$post               = new \WP_Post(
			array(
				'ID'           => 10,
				'post_title'   => 'Fiesta del socio',
				'post_content' => 'Contenido.',
				'post_author'  => 1,
			)
		);

		$mensaje = $this->publicador()->render_template( $post, '{Title} en {URL}', 'https://ejemplo.test/x' );

		$this->assertStringContainsString( 'Fiesta del socio', $mensaje );
		$this->assertStringContainsString( 'https://ejemplo.test/x', $mensaje );
		$this->assertStringNotContainsString( '{Title}', $mensaje );
	}

	/**
	 * Una llave desconocida se queda como está: se ve en la vista previa y se corrige.
	 */
	public function test_una_llave_desconocida_se_queda(): void {
		$post               = new \WP_Post(
			array(
				'ID'           => 10,
				'post_title'   => 'Fiesta',
				'post_content' => 'Contenido.',
				'post_author'  => 1,
			)
		);

		$mensaje = $this->publicador()->render_template( $post, 'Hola {no_existe}', 'https://ejemplo.test/x' );

		$this->assertSame( 'Hola {no_existe}', $mensaje );
	}

	// ── #76 ────────────────────────────────────────────────────────────────────────────

	/**
	 * El AJAX de Plantillas devuelve el objeto que pinta el JS (H-127).
	 */
	public function test_el_ajax_de_plantillas_devuelve_la_vista_previa_completa(): void {
		$GLOBALS['_cp_test_titles'][77] = 'Taller de huerto';
		$GLOBALS['_cp_test_status'][77] = 'publish';
		$GLOBALS['_cp_test_posts']      = array( 77 );
		$_POST = array(
			'post_id'  => '77',
			'network'  => 'twitter',
			'template' => str_repeat( 'x', 400 ),
		);

		try {
			$this->publicador()->ajax_preview_template();
			$this->fail( 'El AJAX debía contestar con JSON.' );
		} catch ( \RuntimeException $e ) {
			$json  = substr( $e->getMessage(), strlen( 'wp_send_json called: ' ) );
			$datos = json_decode( $json, true );
		}

		$this->assertIsArray( $datos, 'El JS espera un objeto con message/count/limit/restante.' );
		$this->assertArrayHasKey( 'message', $datos );
		$this->assertArrayHasKey( 'recortado', $datos );
		$this->assertArrayHasKey( 'count', $datos );
		$this->assertArrayHasKey( 'limit', $datos );
		$this->assertArrayHasKey( 'restante', $datos );
		$this->assertTrue( $datos['recortado'], '400 caracteres no caben en X.' );
	}

	/**
	 * El extracto se lee de lo guardado, sin pasar por `get_the_excerpt`.
	 */
	public function test_el_extracto_sale_de_lo_guardado(): void {
		$post = new \WP_Post(
			array(
				'post_excerpt' => 'Entradilla guardada.',
				'post_content' => 'Contenido largo que no se usa.',
			)
		);

		$this->assertSame( 'Entradilla guardada.', Publisher::extracto( $post ) );
	}

	/**
	 * Sin extracto guardado se recorta el contenido, sin etiquetas ni shortcodes.
	 */
	public function test_sin_extracto_se_recorta_el_contenido_limpio(): void {
		$post = new \WP_Post(
			array(
				'post_excerpt' => '',
				'post_content' => '<p>Hola <strong>mundo</strong></p>[galeria ids="1,2"]',
			)
		);

		$extracto = Publisher::extracto( $post );

		$this->assertStringNotContainsString( '<p>', $extracto );
		$this->assertStringNotContainsString( '[galeria', $extracto, 'un shortcode no registrado tampoco puede colarse' );
		$this->assertStringContainsString( 'Hola', $extracto );
		$this->assertStringContainsString( 'mundo', $extracto );
	}
}
