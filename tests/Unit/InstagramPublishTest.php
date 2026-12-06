<?php

/**
 * Publicar en Instagram desde el canal de Facebook/Instagram.
 *
 * Lo que se fija aquí:
 *  · Instagram se publica de verdad (contenedor, y luego publicación), no se anuncia.
 *  · Sin imagen no se intenta: Instagram no admite publicaciones sin imagen.
 *  · Si Instagram falla, el envío NO es un fallo: el muro ya está publicado y reintentarlo
 *    lo duplicaría en Facebook. Se cuenta el motivo y se sigue.
 */

namespace ConvocaPublisher\Tests;

use ConvocaPublisher\Channels\Facebook;
use PHPUnit\Framework\TestCase;

final class InstagramPublishTest extends TestCase
{
    protected function setUp(): void
    {
        \cp_test_reset();

        $_GET     = [];
        $_REQUEST = [];

        $GLOBALS['_cp_test_options'] = [
            'convoca_publisher_facebook_token'   => 'TOKEN',
            'convoca_publisher_facebook_page_id' => '123',
        ];
    }

    /** Encola una respuesta simulada de Meta (las peticiones salen en orden). */
    private function encolar(array $cuerpo, int $codigo = 200): void
    {
        $GLOBALS['_cp_test_http_queue'][] = [
            'body'     => (string) json_encode($cuerpo),
            'response' => ['code' => $codigo],
        ];
    }

    /** Las llamadas cuya URL acaba en ese trozo (para no confundir /media con /media_publish). */
    private function llamadas(string $sufijo): array
    {
        return array_values(array_filter(
            $GLOBALS['_cp_test_http'],
            static fn(array $llamada): bool => str_ends_with($llamada['url'], $sufijo)
        ));
    }

    /**
     * Reintentar no duplica el muro: el segundo intento no vuelve a llamar a `/feed`.
     *
     * Auditoría 2026-12 (publisher#94): si Instagram fallaba, el envío daba éxito y un reintento
     * publicaba otra vez en Facebook.
     */
    public function testReintentarNoDuplicaElMuro(): void
    {
        $this->encolar(['id' => 'FB1']);

        $canal     = new Facebook();
        $primero   = $canal->publish(7, 'Hola', 'https://ejemplo.test/a');
        $segundo   = $canal->publish(7, 'Hola', 'https://ejemplo.test/a');

        $this->assertSame('FB1', $primero['post_id']);
        $this->assertSame('FB1', $segundo['post_id'], 'el id se reutiliza');

        $muros = $this->llamadas('/feed');
        $this->assertCount(1, $muros, 'solo se publica una vez en el muro');
    }

    /**
     * Si Instagram falló, el reintento lo vuelve a intentar sin repetir el muro.
     */
    public function testElReintentoVuelveAProbarInstagramSinRepetirElMuro(): void
    {
        $GLOBALS['_cp_test_options']['convoca_publisher_instagram_business_id'] = 'IG_ID';
        $this->encolar(['id' => 'FB1']);             // muro
        $this->encolar(['error' => ['message' => 'no']], 400); // contenedor falla

        $canal   = new Facebook();
        $primero = $canal->publish(7, 'Hola', 'https://ejemplo.test/a', 'https://ejemplo.test/i.jpg');

        $this->assertTrue($primero['success']);
        $this->assertNotEmpty($primero['notice'], 'el fallo de Instagram se cuenta');

        $this->encolar(['id' => 'CONT1']);  // contenedor, ahora bien
        $this->encolar(['id' => 'IG1']);    // publicación

        $segundo = $canal->publish(7, 'Hola', 'https://ejemplo.test/a', 'https://ejemplo.test/i.jpg');

        $this->assertSame('facebook+instagram', $segundo['networks'] ?? '', 'Instagram se reintenta y sale');
        $this->assertCount(1, $this->llamadas('/feed'), 'el muro no se repite');
    }

    public function testPublicaEnInstagramConContenedorYPublicacion(): void
    {
        $GLOBALS['_cp_test_options']['convoca_publisher_instagram_business_id'] = 'IG_ID';
        $this->encolar(['id' => 'FB1']);    // el muro
        $this->encolar(['id' => 'CONT1']);  // el contenedor
        $this->encolar(['id' => 'IG1']);    // la publicación

        $resultado = (new Facebook())->publish(7, 'Hola', 'https://ejemplo.test/a', 'https://ejemplo.test/i.jpg');

        $this->assertTrue($resultado['success']);
        $this->assertSame('facebook+instagram', $resultado['networks'], 'Solo se dice Instagram si se publicó en Instagram.');
        $this->assertSame('', $resultado['notice']);

        $contenedor = $this->llamadas('/media');
        $this->assertNotSame([], $contenedor, 'Se crea el contenedor.');
        $this->assertSame('https://ejemplo.test/i.jpg', $contenedor[0]['args']['body']['image_url'], 'Con la imagen destacada.');
        $this->assertSame('Hola', $contenedor[0]['args']['body']['caption'], 'Y con el mensaje.');

        $publicacion = $this->llamadas('/media_publish');
        $this->assertNotSame([], $publicacion, 'Y se publica el contenedor.');
        $this->assertSame('CONT1', $publicacion[0]['args']['body']['creation_id'], 'Con el identificador que devolvió Meta.');
    }

    public function testSinImagenNoSeIntentaYSeDicePorQue(): void
    {
        $GLOBALS['_cp_test_options']['convoca_publisher_instagram_business_id'] = 'IG_ID';
        $this->encolar(['id' => 'FB1']);

        $resultado = (new Facebook())->publish(7, 'Hola', 'https://ejemplo.test/a', '');

        $this->assertTrue($resultado['success'], 'El muro se publicó.');
        $this->assertSame('facebook', $resultado['networks'], 'Y no se dice Instagram, porque allí no se publicó nada.');
        $this->assertStringContainsString('imagen', $resultado['notice'], 'Se explica el motivo.');
        $this->assertSame([], $this->llamadas('/media'), 'Ni se llama a Instagram: sería una petición que Meta rechaza.');
    }

    public function testSiInstagramFallaElEnvioNoSeDaPorFallido(): void
    {
        $GLOBALS['_cp_test_options']['convoca_publisher_instagram_business_id'] = 'IG_ID';
        $this->encolar(['id' => 'FB1']);
        $this->encolar(['error' => ['message' => 'La cuenta no admite publicaciones']], 400);

        $resultado = (new Facebook())->publish(7, 'Hola', 'https://ejemplo.test/a', 'https://ejemplo.test/i.jpg');

        $this->assertTrue($resultado['success'], 'El muro está publicado: darlo por fallido lo duplicaría al reintentar.');
        $this->assertSame('facebook', $resultado['networks'], 'Y no se dice Instagram.');
        $this->assertStringContainsString('La cuenta no admite publicaciones', $resultado['notice'], 'Se cuenta lo que dijo Meta.');
    }

    public function testSinCuentaDeInstagramElCanalSoloPublicaEnFacebook(): void
    {
        $this->encolar(['id' => 'FB1']);

        $resultado = (new Facebook())->publish(7, 'Hola', 'https://ejemplo.test/a', 'https://ejemplo.test/i.jpg');

        $this->assertTrue($resultado['success']);
        $this->assertSame('facebook', $resultado['networks']);
        $this->assertSame('', $resultado['notice'], 'Sin cuenta configurada no hay nada que contar.');
        $this->assertSame([], $this->llamadas('/media'));
    }
}
