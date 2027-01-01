<?php

/**
 * Canal de pruebas: publicar en uno y solo en uno.
 *
 * Lo que se fija aquí: que probar la integración no pueda publicar sin querer en las redes
 * reales, y que un canal que no existe no publique en ninguno (mejor no hacer nada que
 * hacerlo donde no toca).
 */

namespace ConvocaPublisher\Tests;

use ConvocaPublisher\Publisher;
use ConvocaPublisher\Tests\Support\FakeChannel;
use PHPUnit\Framework\TestCase;

final class TestPublishChannelTest extends TestCase
{
    protected function setUp(): void
    {
        \cp_test_reset();

        $_GET     = [];
        $_REQUEST = [];

        $GLOBALS['_cp_test_options'] = [];
    }

    public function testPublicaSoloEnElCanalElegido(): void
    {
        $pruebas = new FakeChannel('tg-pruebas', 'telegram', 'Telegram de pruebas');
        $real    = new FakeChannel('fb-real', 'facebook', 'Facebook — Página');

        Publisher::init(['tg-pruebas' => $pruebas, 'fb-real' => $real]);

        $resultado = Publisher::instance()->publish_test(7, 'tg-pruebas');

        $this->assertTrue($resultado['success'], 'La prueba salió bien.');
        $this->assertCount(1, $pruebas->sent, 'Se mandó al canal de pruebas.');
        $this->assertSame([], $real->sent, 'Y a la red real, nada.');
    }

    public function testUnCanalQueNoExisteNoPublicaEnNinguno(): void
    {
        $real = new FakeChannel('fb-real', 'facebook', 'Facebook — Página');

        Publisher::init(['fb-real' => $real]);

        $resultado = Publisher::instance()->publish_test(7, 'no-existe');

        $this->assertFalse($resultado['success'], 'Se dice que ese canal no está.');
        $this->assertSame([], $real->sent, 'Y no se publica en otro por fallback.');
    }

    public function testLoQueSeMandaLlevaElMensajeDeEsaEntrada(): void
    {
        $GLOBALS['_cp_test_titles'][7] = 'Taller de huerto';
        $pruebas                       = new FakeChannel('tg-pruebas', 'telegram');

        Publisher::init(['tg-pruebas' => $pruebas]);

        Publisher::instance()->publish_test(7, 'tg-pruebas');

        $this->assertStringContainsString('Taller de huerto', $pruebas->sent[0]['message'], 'El mensaje es el de la entrada, con sus variables sustituidas.');
        $this->assertStringContainsString('http', $pruebas->sent[0]['url'], 'Y va su enlace.');
    }

    public function testLaSimulacionNoPublicaEnNingunaCuenta(): void
    {
        $pruebas = new FakeChannel('tg-pruebas', 'telegram');
        $real    = new FakeChannel('fb-real', 'facebook');

        Publisher::init(['tg-pruebas' => $pruebas, 'fb-real' => $real]);

        $resultados = Publisher::instance()->preview_post(7);

        $this->assertNotEmpty($resultados);
        foreach ($resultados as $resultado) {
            $this->assertTrue($resultado['dry_run']);
        }
        $this->assertSame([], $pruebas->sent);
        $this->assertSame([], $real->sent, 'simular no puede publicar en una cuenta real');
    }


    public function testLaSimulacionMarcaLasCuentasManualesSinEnviar(): void
    {
        $GLOBALS['_cp_test_options']['convoca_publisher_account_policy'] = ['fb-real' => 'manual'];
        $real = new FakeChannel('fb-real', 'facebook');

        Publisher::init(['fb-real' => $real]);

        $resultados = Publisher::instance()->preview_post(7);

        $this->assertFalse($resultados['fb-real']['success']);
        $this->assertSame('manual', $resultados['fb-real']['skipped']);
        $this->assertTrue($resultados['fb-real']['dry_run']);
        $this->assertSame([], $real->sent);
    }



    public function testDosTrabajadoresSoloPublicanUnaVez(): void
    {
        $canal = new class implements \ConvocaPublisher\Channels\ChannelInterface {
            public int $calls = 0;
            public array $segunda = [];

            public function get_id(): string { return 'lock'; }
            public function get_channel_id(): string { return 'telegram'; }
            public function get_name(): string { return 'Telegram'; }
            public function is_available(): bool { return true; }

            public function publish(int $post_id, string $message, string $url, string $image_url = '', string $image_alt = ''): array
            {
                ++$this->calls;
                if (1 === $this->calls) {
                    $this->segunda = Publisher::instance()->publish_to_accounts($post_id, ['lock']);
                }
                return ['success' => true, 'post_id' => 'ok'];
            }

            public function get_settings_fields(): array { return []; }
            public function validate_settings(array $settings): array { return $settings; }
            public function verify_connection(): array { return ['success' => true, 'message' => 'ok']; }
        };

        Publisher::init(['lock' => $canal]);
        Publisher::instance()->publish_post(5);

        $this->assertSame(1, $canal->calls, 'la red recibe una sola llamada');
        $this->assertSame('en_curso', $canal->segunda['lock']['skipped'] ?? null, 'el segundo trabajador no espera ni duplica');
    }

}
