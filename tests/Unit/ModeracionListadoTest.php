<?php

/**
 * La pestaña de Moderación no lanza HEAD síncronos al abrirse y pagina las propuestas (H-128).
 *
 * @package ConvocaPublisher\Tests
 */

namespace ConvocaPublisher\Tests;

use ConvocaPublisher\Plugin;
use ConvocaPublisher\Profile_Store;
use ConvocaPublisher\Publisher;
use ConvocaPublisher\Vista_Registro;
use PHPUnit\Framework\TestCase;

final class ModeracionListadoTest extends TestCase
{
    private function propuesta( int $id ): object
    {
        return (object) array(
            'id'          => $id,
            'post_id'     => 5,
            'channel'     => 'facebook-facebook-pruebas',
            'payload'     => 'Mensaje ' . $id,
            'status'      => 'proposal',
            'created_at'  => '2026-12-01 10:00:00',
        );
    }

    protected function setUp(): void
    {
        \cp_test_reset();
        Plugin::reset();

        parent::setUp();

        $GLOBALS['_cp_test_options']        = array();
        $GLOBALS['_cp_test_postmeta']       = array();
        $GLOBALS['_cp_test_posts']          = array( 5 );
        $GLOBALS['_cp_test_titles'][5]      = 'Entrada de prueba';
        $GLOBALS['_cp_test_status'][5]      = 'publish';
        $GLOBALS['_cp_test_thumbnail_id']   = 10;
        $GLOBALS['_cp_test_attachment_url'] = 'https://example.test/imagen.jpg';
        $GLOBALS['_cp_test_attachment_meta'] = array( 'width' => 1080, 'height' => 1350 );
        $GLOBALS['_cp_test_mime']           = 'image/jpeg';
        $GLOBALS['_cp_test_http']           = array();
        $GLOBALS['_cp_test_db']             = array( 'rows' => array(), 'inserts' => array(), 'results' => array() );
        $GLOBALS['wpdb']                    = new \wpdb();
        $_GET                               = array();

        $cuenta = Profile_Store::create(
            'facebook',
            'Facebook — Pruebas',
            array(
                'convoca_publisher_facebook_token'        => 'TOKEN',
                'convoca_publisher_facebook_page_id'      => '123',
                'convoca_publisher_instagram_business_id' => '456',
            )
        );

        $this->assertIsArray( $cuenta );
        $this->assertSame( 'facebook-facebook-pruebas', $cuenta['id'] );

        Publisher::init( Plugin::accounts() );
    }

    protected function tearDown(): void
    {
        unset( $GLOBALS['_cp_test_thumbnail_id'], $GLOBALS['_cp_test_attachment_url'], $GLOBALS['_cp_test_attachment_meta'], $GLOBALS['_cp_test_mime'] );
        Plugin::reset();
        parent::tearDown();
    }

    private function pintar(): string
    {
        ob_start();
        Vista_Registro::moderacion();

        return (string) ob_get_clean();
    }

    public function testLaModeracionNoLlevaEstilosEnLineaNiCabecerasSinScope(): void
    {
        $GLOBALS['_cp_test_db']['results'] = array( $this->propuesta( 1 ) );

        $html = $this->pintar();

        $this->assertStringNotContainsString( 'style="', $html, 'Nada de estilos en línea (publisher#143).' );
        $this->assertStringContainsString( '<th scope="col">', $html, 'Las cabeceras de tabla llevan scope.' );
        $this->assertStringContainsString( 'wp-list-table', $html, 'La tabla de la cola de revisión usa el estilo de WordPress.' );
        $this->assertStringContainsString( '01/12/2026 10:00', $html, 'La fecha sale legible (publisher#144).' );
        $this->assertStringContainsString( 'alt="Entrada de prueba"', $html, 'La imagen de la propuesta lleva texto alternativo con el título.' );
        $this->assertStringContainsString( 'cp-propuesta__img', $html, 'Sin estilos en línea: la clase del CSS.' );
    }

    public function testAbrirModeracionNoHaceHeadPorPropuesta(): void
    {
        $GLOBALS['_cp_test_db']['results'] = array( $this->propuesta( 1 ), $this->propuesta( 2 ) );

        $html = $this->pintar();

        $heads = array_filter(
            (array) $GLOBALS['_cp_test_http'],
            static fn( array $llamada ): bool => 'HEAD' === ( $llamada['method'] ?? '' )
        );
        $this->assertSame( array(), $heads, 'El listado no comprueba la URL de la imagen: eso va al aprobar.' );
        $this->assertStringContainsString( 'data-cp-propuesta="1"', $html );
    }

    public function testLasPropuestasSePaginar(): void
    {
        $GLOBALS['_cp_test_db']['results'] = array_map(
            static fn( int $id ): object => (object) array(
                'id'         => $id,
                'post_id'    => 5,
                'channel'    => 'facebook-facebook-pruebas',
                'payload'    => 'Mensaje ' . $id,
                'status'     => 'proposal',
                'created_at' => '2026-12-01 10:00:00',
            ),
            range( 1, 25 )
        );

        $html = $this->pintar();

        $this->assertSame( 20, substr_count( $html, 'data-cp-propuesta=' ), 'Se pintan 20 propuestas por página.' );
        $this->assertStringContainsString( 'Siguiente', $html );
        $this->assertStringContainsString( 'cp-pagina=2', $html );
    }
}
