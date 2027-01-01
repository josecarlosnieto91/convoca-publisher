<?php

/**
 * Los errores que devuelven las redes al publicar dicen en castellano qué hacer (publisher#151).
 *
 * Antes la frase de «Revisa la credencial en Canales…» solo llegaba por LinkedIn y Mastodon: los
 * canales de Meta (Facebook/Instagram), X, Telegram, TikTok y GMB devolvían el texto crudo de la
 * API («Malformed access token») a la alerta de «Compartir ahora», al aviso de reintento y a la
 * fila del Historial. Aquí se fija, canal por canal y con la respuesta HTTP simulada (sin tokens
 * reales), que el error que sale del canal ya trae la frase.
 */

namespace ConvocaPublisher\Tests;

use ConvocaPublisher\Channels\Facebook;
use ConvocaPublisher\Channels\Googlemybusiness;
use ConvocaPublisher\Channels\Telegram;
use ConvocaPublisher\Channels\Tiktok;
use ConvocaPublisher\Channels\Twitter;
use PHPUnit\Framework\TestCase;

final class ErroresDeCanalConQueHacerTest extends TestCase
{
    /** Frase que añade Respuestas::mensaje() a los fallos de credencial. */
    private const AYUDA = 'Revisa la credencial en Canales: puede haber caducado o no tener permisos.';

    protected function setUp(): void
    {
        \cp_test_reset();

        $_GET     = [];
        $_REQUEST = [];

        $GLOBALS['_cp_test_options'] = [
            'convoca_publisher_facebook_token'        => 'TOKEN-FALSO',
            'convoca_publisher_facebook_page_id'      => '123',
            'convoca_publisher_twitter_bearer_token'  => 'TOKEN-FALSO',
            'convoca_publisher_telegram_token'        => '123:ABC',
            'convoca_publisher_telegram_chat_id'      => '-100',
            'convoca_publisher_tiktok_token'          => 'TOKEN-FALSO',
            'convoca_publisher_tiktok_open_id'        => 'open-1',
            'convoca_publisher_gmb_token'             => 'TOKEN-FALSO',
            'convoca_publisher_gmb_location'          => 'accounts/1/locations/2',
        ];
    }

    /** Encola una respuesta HTTP simulada. */
    private function responder( int $codigo, array $cuerpo ): void
    {
        $GLOBALS['_cp_test_http_queue'][] = array(
            'response' => array( 'code' => $codigo ),
            'body'     => (string) json_encode( $cuerpo ),
        );
    }

    /** Comprueba que el texto conserva el motivo de la red y añade la frase de qué hacer. */
    private function assertErrorOrientado( string $texto, string $motivo ): void
    {
        $this->assertStringContainsString( $motivo, $texto, 'se conserva el motivo original de la red' );
        $this->assertStringContainsString( self::AYUDA, $texto, 'y se añade qué hacer en castellano' );
        $this->assertSame( 1, substr_count( $texto, self::AYUDA ), 'la frase sale una sola vez' );
    }

    // ── Facebook (los tres puntos de class-facebook.php) ──────────────────

    public function testFacebookMuroConErrorDeCredencialDiceQueHacer(): void
    {
        $this->responder( 400, array( 'error' => array( 'message' => 'Malformed access token', 'code' => 190 ) ) );

        $resultado = ( new Facebook() )->publish( 5, 'Hola', 'https://ejemplo.test/a' );

        $this->assertFalse( $resultado['success'] );
        $this->assertErrorOrientado( (string) $resultado['error'], 'Malformed access token' );
    }

    public function testFacebookInstagramContenedorConErrorDeCredencialDiceQueHacer(): void
    {
        $GLOBALS['_cp_test_options']['convoca_publisher_instagram_business_id'] = 'IG1';
        $this->responder( 200, array( 'id' => 'FB1' ) ); // muro
        $this->responder( 400, array( 'error' => array( 'message' => 'Malformed access token' ) ) ); // contenedor

        $resultado = ( new Facebook() )->publish( 6, 'Hola', 'https://ejemplo.test/a', 'https://example.com/i.jpg' );

        $this->assertTrue( $resultado['success'], 'el muro ya está publicado' );
        $this->assertErrorOrientado( (string) $resultado['notice'], 'Malformed access token' );
    }

    public function testFacebookInstagramPublicacionConErrorDeCredencialDiceQueHacer(): void
    {
        $GLOBALS['_cp_test_options']['convoca_publisher_instagram_business_id'] = 'IG1';
        $this->responder( 200, array( 'id' => 'FB2' ) );       // muro
        $this->responder( 200, array( 'id' => 'CONT1' ) );     // contenedor
        $this->responder( 400, array( 'error' => array( 'message' => 'Malformed access token' ) ) ); // publicación

        $resultado = ( new Facebook() )->publish( 6, 'Hola', 'https://ejemplo.test/a', 'https://example.com/i.jpg' );

        $this->assertTrue( $resultado['success'] );
        $this->assertErrorOrientado( (string) $resultado['notice'], 'Malformed access token' );
    }

    public function testFacebookSinMotivoDeMetaUsaElTextoDelPlugin(): void
    {
        $this->responder( 500, array() );

        $resultado = ( new Facebook() )->publish( 5, 'Hola', 'https://ejemplo.test/a' );

        $this->assertFalse( $resultado['success'] );
        $this->assertStringContainsString( 'Meta no ha explicado el fallo', (string) $resultado['error'] );
        $this->assertStringNotContainsString( self::AYUDA, (string) $resultado['error'], 'un 500 sin motivo no es un fallo de credencial' );
    }

    // ── X (Twitter) ──────────────────────────────────────────────────────

    public function testTwitterConErrorDeCredencialDiceQueHacer(): void
    {
        $this->responder(
            401,
            array( 'title' => 'Unauthorized', 'type' => 'about:blank', 'detail' => 'Unauthorized', 'status' => 401 )
        );

        $resultado = ( new Twitter() )->publish( 5, 'Hola', 'https://ejemplo.test/a' );

        $this->assertFalse( $resultado['success'] );
        $this->assertErrorOrientado( (string) $resultado['error'], 'Unauthorized' );
    }

    public function testTwitterConSoloTitleDiceQueHacer(): void
    {
        $this->responder( 401, array( 'title' => 'Unauthorized' ) );

        $resultado = ( new Twitter() )->publish( 5, 'Hola', 'https://ejemplo.test/a' );

        $this->assertFalse( $resultado['success'] );
        $this->assertErrorOrientado( (string) $resultado['error'], 'Unauthorized' );
    }

    // ── Telegram ─────────────────────────────────────────────────────────

    public function testTelegramConErrorDeCredencialDiceQueHacer(): void
    {
        $this->responder( 401, array( 'ok' => false, 'error_code' => 401, 'description' => 'Unauthorized' ) );

        $resultado = ( new Telegram() )->publish( 5, 'Hola', 'https://ejemplo.test/a' );

        $this->assertFalse( $resultado['success'] );
        $this->assertErrorOrientado( (string) $resultado['error'], 'Unauthorized' );
    }

    public function testTelegramSigueRedactandoElTokenEnElMensaje(): void
    {
        $this->responder(
            400,
            array( 'ok' => false, 'description' => 'BAD REQUEST a https://api.telegram.org/bot123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZabcdef/sendMessage' )
        );

        $resultado = ( new Telegram() )->publish( 5, 'Hola', 'https://ejemplo.test/a' );

        $this->assertFalse( $resultado['success'] );
        $this->assertStringNotContainsString( 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdef', (string) $resultado['error'] );
    }

    // ── TikTok ───────────────────────────────────────────────────────────

    public function testTikTokConErrorDeCredencialEnMessageDiceQueHacer(): void
    {
        $this->responder( 401, array( 'code' => 40100, 'message' => 'access_token is invalid or has expired' ) );

        $resultado = ( new Tiktok() )->publish( 5, 'Hola', 'https://ejemplo.test/a', 'https://example.com/v.mp4' );

        $this->assertFalse( $resultado['success'] );
        $this->assertErrorOrientado( (string) $resultado['error'], 'access_token is invalid or has expired' );
    }

    public function testTikTokConErrorAnidadoEnDataDiceQueHacer(): void
    {
        $this->responder( 403, array( 'data' => array( 'error' => array( 'message' => 'access_token expired' ) ) ) );

        $resultado = ( new Tiktok() )->publish( 5, 'Hola', 'https://ejemplo.test/a', 'https://example.com/v.mp4' );

        $this->assertFalse( $resultado['success'] );
        $this->assertErrorOrientado( (string) $resultado['error'], 'access_token expired' );
    }

    // ── Google My Business ───────────────────────────────────────────────

    public function testGmbConErrorDeCredencialDiceQueHacer(): void
    {
        $this->responder(
            403,
            array( 'error' => array( 'message' => 'The caller does not have permission', 'status' => 'PERMISSION_DENIED' ) )
        );

        $resultado = ( new Googlemybusiness() )->publish( 5, 'Hola', 'https://ejemplo.test/a' );

        $this->assertFalse( $resultado['success'] );
        $this->assertErrorOrientado( (string) $resultado['error'], 'The caller does not have permission' );
    }
}
