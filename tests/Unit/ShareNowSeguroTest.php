<?php

/**
 * «Compartir ahora»: solo entradas publicadas, permiso de publicar, POST con nonce,
 * sin saltarse observar/moderación y sin duplicar al segundo clic (H-033).
 *
 * @package ConvocaPublisher\Tests
 */

namespace ConvocaPublisher\Tests;

use ConvocaPublisher\Admin;
use ConvocaPublisher\Metabox;
use ConvocaPublisher\Plugin;
use ConvocaPublisher\Policy;
use ConvocaPublisher\Profile_Store;
use ConvocaPublisher\Publisher;
use ConvocaPublisher\Tests\Support\FakeChannel;
use PHPUnit\Framework\TestCase;

final class ShareNowSeguroTest extends TestCase
{
    /** @var array<string, FakeChannel> */
    private array $canales = array();

    private string $cuenta = '';

    protected function setUp(): void
    {
        \cp_test_reset();
        Plugin::reset();

        parent::setUp();

        $GLOBALS['_cp_test_options']   = array();
        $GLOBALS['_cp_test_postmeta']  = array();
        $GLOBALS['_cp_test_posts']     = array( 77 );
        $GLOBALS['_cp_test_titles']    = array( 77 => 'Asamblea de socios' );
        $GLOBALS['_cp_test_status']    = array( 77 => 'publish' );
        $GLOBALS['_cp_test_missing']   = array();
        $GLOBALS['_cp_test_caps']      = array();
        $GLOBALS['_cp_test_can_manage'] = true;
        $GLOBALS['_cp_test_db']        = array( 'rows' => array(), 'inserts' => array(), 'results' => array() );
        $GLOBALS['_cp_test_http']      = array();
        $GLOBALS['wpdb']               = new \wpdb();
        $GLOBALS['wpdb']->insert_id    = 0;
        $_GET                          = array();
        $_POST                         = array();

        $perfil = Profile_Store::create(
            'telegram',
            'Telegram — Pruebas',
            array(
                'convoca_publisher_telegram_token'   => 'TOKEN',
                'convoca_publisher_telegram_chat_id' => '-100',
            )
        );

        $this->assertIsArray( $perfil );
        $this->cuenta = (string) $perfil['id'];
        $canal        = new FakeChannel( $this->cuenta, 'telegram', 'Telegram — Pruebas' );

        $this->canales = array( $this->cuenta => $canal );
        Publisher::init( $this->canales );
    }

    protected function tearDown(): void
    {
        unset( $GLOBALS['_cp_test_caps'] );
        Plugin::reset();
        parent::tearDown();
    }

    private function post( string $estado = 'publish' ): \WP_Post
    {
        $GLOBALS['_cp_test_status'][77] = $estado;

        $post             = new \WP_Post( (object) array() );
        $post->ID          = 77;
        $post->post_type   = 'post';
        $post->post_status = $estado;
        $post->post_title  = 'Asamblea de socios';

        return $post;
    }

    // ── Listado de entradas ──────────────────────────────────────────────

    public function testElListadoNoOfreceCompartirUnBorrador(): void
    {
        $acciones = Admin::row_action( array(), $this->post( 'draft' ) );

        $this->assertArrayNotHasKey( 'convoca_compartir', $acciones );
    }

    public function testElListadoNoOfreceCompartirSinCapacidadDePublicar(): void
    {
        $GLOBALS['_cp_test_caps'] = array( 'edit_post' => true, 'publish_posts' => false );

        $acciones = Admin::row_action( array(), $this->post() );

        $this->assertArrayNotHasKey( 'convoca_compartir', $acciones );
    }

    public function testElListadoUsaUnFormularioPostConNonce(): void
    {
        $acciones = Admin::row_action( array(), $this->post() );
        $html     = $acciones['convoca_compartir'] ?? '';

        $this->assertStringContainsString( 'method="post"', $html, 'Compartir no puede ir por GET.' );
        $this->assertStringContainsString( 'admin-post.php', $html );
        $this->assertStringContainsString( 'name="action" value="convoca_publisher_share_now"', $html );
        $this->assertStringContainsString( 'name="post" value="77"', $html );
        $this->assertStringContainsString( 'name="_wpnonce"', $html );
        $this->assertStringContainsString( 'Compartir ahora', $html );
    }

    // ── Manejador del listado ────────────────────────────────────────────

    public function testCompartirAhoraRechazaUnBorrador(): void
    {
        $this->post( 'draft' );
        $_POST['post'] = '77';

        try {
            Admin::handle_share_now();
            $this->fail( 'Un borrador no se puede compartir.' );
        } catch ( \RuntimeException $e ) {
            $this->assertStringContainsString( 'wp_die', $e->getMessage() );
        }

        $this->assertSame( array(), $this->canales[ $this->cuenta ]->sent );
    }

    public function testCompartirAhoraNoLeeLaEntradaPorGet(): void
    {
        $this->post();
        $_GET['post'] = '77';

        try {
            Admin::handle_share_now();
            $this->fail( 'La acción va por POST, no por URL.' );
        } catch ( \RuntimeException $e ) {
            $this->assertStringContainsString( 'wp_die', $e->getMessage() );
        }

        $this->assertSame( array(), $this->canales[ $this->cuenta ]->sent );
    }

    public function testCompartirAhoraExigeCapacidadDePublicar(): void
    {
        $this->post();
        $GLOBALS['_cp_test_caps'] = array( 'edit_post' => true, 'publish_posts' => false );
        $_POST['post'] = '77';

        try {
            Admin::handle_share_now();
            $this->fail( 'Sin publish_posts no se comparte.' );
        } catch ( \RuntimeException $e ) {
            $this->assertStringContainsString( 'wp_die', $e->getMessage() );
        }

        $this->assertSame( array(), $this->canales[ $this->cuenta ]->sent );
    }

    public function testCompartirAhoraNoDuplicaAlSegundoClic(): void
    {
        $this->post();

        $primero = Admin::share_now( 77 );
        $segundo = Admin::share_now( 77 );

        $this->assertArrayHasKey( $this->cuenta, $primero );
        $this->assertSame( array(), $segundo, 'Ya salió: el segundo clic no republica.' );
        $this->assertCount( 1, $this->canales[ $this->cuenta ]->sent );
    }

    public function testCompartirAhoraRespetaLaModeracion(): void
    {
        $this->post();
        update_option( Policy::MODE_OPTION, Policy::MODE_QUEUE );
        update_option( Policy::POLICY_OPTION, array( '*' => Policy::REVIEW ) );
        add_filter( 'convoca_publisher_redes_pro', static fn(): bool => true );

        $resultado = Admin::share_now( 77 );

        $this->assertSame( array(), $this->canales[ $this->cuenta ]->sent, 'La cuenta en revisar no publica directo.' );
        $this->assertTrue( ! empty( $resultado[ $this->cuenta ]['pending_review'] ) );

        $inserts = $GLOBALS['_cp_test_db']['inserts'] ?? array();
        $this->assertNotEmpty( $inserts );
        $this->assertSame( 'proposal', end( $inserts )['data']['status'] );
    }

    // ── Editor ───────────────────────────────────────────────────────────

    public function testAjaxShareRechazaUnBorrador(): void
    {
        $this->post( 'draft' );
        $_POST = array(
            'post_id' => 77,
            'cuenta'  => $this->cuenta,
        );

        try {
            Metabox::ajax_share();
            $this->fail( 'Un borrador no se comparte.' );
        } catch ( \RuntimeException $e ) {
            $this->assertFalse( $GLOBALS['_cp_test_json']['ok'] );
            $this->assertSame( 403, $GLOBALS['_cp_test_json']['status'] );
        }

        $this->assertSame( array(), $this->canales[ $this->cuenta ]->sent );
    }

    public function testAjaxShareNoDuplicaAlSegundoClic(): void
    {
        $this->post();
        $_POST = array(
            'post_id' => 77,
            'cuenta'  => $this->cuenta,
        );

        foreach ( array( 1, 2 ) as $intento ) {
            try {
                Metabox::ajax_share();
                $this->fail( 'Debe contestar con JSON.' );
            } catch ( \RuntimeException $e ) {
                $this->assertStringContainsString( 'wp_send_json', $e->getMessage(), 'Intento ' . $intento );
            }
        }

        $this->assertCount( 1, $this->canales[ $this->cuenta ]->sent, 'El segundo clic no republica.' );
    }

    // ── Política del publicador ──────────────────────────────────────────

    public function testForceNoSaltaObservar(): void
    {
        update_option( Policy::MODE_OPTION, Policy::MODE_AUTO );
        update_option( Policy::POLICY_OPTION, array( '*' => Policy::OBSERVE ) );

        $resultado = ( new Publisher( $this->canales ) )->publish_to_accounts( 77, array( $this->cuenta ), true, true );

        $this->assertSame( array(), $this->canales[ $this->cuenta ]->sent, 'Observar no se salta ni con force.' );
        $this->assertTrue( ! empty( $resultado[ $this->cuenta ]['observed'] ) );
    }
}
