<?php

/**
 * Los canales de publicación: qué hacen sin credenciales, qué hacen cuando la red responde y qué
 * hacen cuando la red falla.
 *
 * Estaban entre el 26 % y el 42 % de cobertura. No es que no se probaran: se probaban los canales
 * de mentira (`FakeChannel`), que nunca entran en el código real de cada red. Aquí se ejercita el
 * `publish()` de verdad de cada canal contra el doble de HTTP del arnés, con la respuesta buena y
 * con la respuesta mala, que es donde de verdad se rompe una publicación.
 */

namespace ConvocaPublisher\Tests\Unit;

use ConvocaPublisher\Channels\Facebook;
use ConvocaPublisher\Channels\GoogleMyBusiness;
use ConvocaPublisher\Channels\LinkedIn;
use ConvocaPublisher\Channels\Mastodon;
use ConvocaPublisher\Channels\Telegram;
use ConvocaPublisher\Channels\TikTok;
use ConvocaPublisher\Channels\Twitter;
use PHPUnit\Framework\TestCase;

final class CanalesRealesTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['_cp_test_options'] = [];
        $GLOBALS['_cp_test_http_queue'] = [];
        // Cada prueba, su estado: sin esto, el id de muro que guarda una prueba se cuela en la
        // siguiente (publicación idempotente, publisher#94) y la red «falla» sin llamarse.
        $GLOBALS['_cp_test_postmeta'] = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['_cp_test_options'], $GLOBALS['_cp_test_http_queue']);
    }

    /**
     * Credenciales mínimas de cada red: sin ellas el canal ni lo intenta.
     *
     * @return array<string, array<string, string>>
     */
    private function credenciales(): array
    {
        return [
            'linkedin' => ['convoca_publisher_linkedin_token' => 'tok', 'convoca_publisher_linkedin_urn' => 'urn:li:person:1'],
            // Formato real de la API (`accounts/{id}/locations/{id}`): con un `loc-1` la ruta
            // quedaría mal formada y ahora se rechaza antes de llamar (publisher#95).
            'googlemybusiness' => ['convoca_publisher_gmb_token' => 'tok', 'convoca_publisher_gmb_location' => 'accounts/1/locations/2'],
            'mastodon' => ['convoca_publisher_mastodon_token' => 'tok', 'convoca_publisher_mastodon_server' => 'https://mastodon.example'],
            'telegram' => ['convoca_publisher_telegram_token' => '123:ABC', 'convoca_publisher_telegram_chat_id' => '-100'],
            'tiktok' => ['convoca_publisher_tiktok_token' => 'tok', 'convoca_publisher_tiktok_open_id' => 'open-1'],
            'twitter' => ['convoca_publisher_twitter_bearer_token' => 'tok'],
            'facebook' => ['convoca_publisher_facebook_token' => 'tok', 'convoca_publisher_facebook_page_id' => 'pag-1'],
        ];
    }

    /**
     * @return array<string, array{0: object}>
     */
    public static function canales(): array
    {
        return [
            'linkedin' => [new LinkedIn()],
            'gmb' => [new GoogleMyBusiness()],
            'mastodon' => [new Mastodon()],
            'telegram' => [new Telegram()],
            'tiktok' => [new TikTok()],
            'twitter' => [new Twitter()],
            'facebook' => [new Facebook()],
        ];
    }

    /**
     * @dataProvider canales
     */
    public function test_sin_credenciales_el_canal_no_esta_disponible(object $canal): void
    {
        $this->assertFalse($canal->is_available(), 'sin credenciales no puede estar disponible');
    }

    /**
     * @dataProvider canales
     */
    public function test_con_credenciales_el_canal_esta_disponible(object $canal): void
    {
        foreach ($this->credenciales()[$canal->get_id()] as $opcion => $valor) {
            $GLOBALS['_cp_test_options'][$opcion] = $valor;
        }

        $this->assertTrue($canal->is_available(), 'con credenciales tiene que estar disponible');
    }

    /**
     * @dataProvider canales
     */
    public function test_con_credenciales_y_red_que_responde_publica(object $canal): void
    {
        foreach ($this->credenciales()[$canal->get_id()] as $opcion => $valor) {
            $GLOBALS['_cp_test_options'][$opcion] = $valor;
        }

        // Respuesta correcta: el doble devuelve esto la primera vez que el canal pregunte.
        // Un cuerpo que vale para todas: cada red lee una clave distinta de la respuesta
        // (Telegram `result.message_id`, TikTok `data.publish_id`, el resto `id`).
        // Cada red lee una clave distinta de la respuesta: Google My Business `name`,
        // Telegram `result.message_id` (con `ok`), X `data.id` y TikTok `data.publish_id`.
        $cuerpo = json_encode([
            'id' => 'publicado-1',
            'post_id' => 'publicado-1',
            'name' => 'accounts/1/locations/2/localPosts/3',
            'ok' => true,
            'result' => ['message_id' => 41],
            'data' => ['id' => 'tweet-1', 'publish_id' => 'publicado-1'],
        ]);
        $GLOBALS['_cp_test_http_queue'] = [
            ['response' => ['code' => 200], 'body' => $cuerpo],
            ['response' => ['code' => 200], 'body' => $cuerpo],
            ['response' => ['code' => 200], 'body' => $cuerpo],
        ];

        // TikTok solo publica VÍDEO por su API (publisher#111): con un mensaje de texto no hay
        // petición que simular, y lo correcto es que lo diga en vez de llamar a la red.
        $imagen = 'tiktok' === $canal->get_id() ? 'https://example.com/video.mp4' : '';

        $resultado = $canal->publish(10, 'Mensaje de prueba', 'https://example.com/?p=10', $imagen);

        $this->assertIsArray($resultado);
        $this->assertArrayHasKey('success', $resultado, 'todo canal tiene que decir si publicó');
        $this->assertTrue($resultado['success'], 'con 200 la publicación tiene que darse por buena');
    }

    /**
     * @dataProvider canales
     */
    /**
     * X envía entero un mensaje de 200 caracteres que cabe en 280 (publisher#154).
     *
     * Antes se recortaba por palabras a 25 («wp_trim_words») antes de mirar el límite: un
     * mensaje de 255 caracteres que cabía salía cortado con «…».
     */
    public function test_x_envia_entero_un_mensaje_de_200_caracteres_que_cabe(): void
    {
        foreach ($this->credenciales()['twitter'] as $opcion => $valor) {
            $GLOBALS['_cp_test_options'][$opcion] = $valor;
        }

        $GLOBALS['_cp_test_http'] = [];
        $GLOBALS['_cp_test_http_queue'] = [
            ['response' => ['code' => 200], 'body' => '{"data":{"id":"tweet-1"}}'],
        ];

        $mensaje = trim(str_repeat('palabra ', 25)) . ' https://example.com/?p=10';
        $this->assertGreaterThan(200, mb_strlen($mensaje));

        $resultado = (new Twitter())->publish(10, $mensaje, 'https://example.com/?p=10');

        $this->assertTrue($resultado['success']);
        $cuerpo = json_decode((string) $GLOBALS['_cp_test_http'][0]['args']['body'], true);
        $this->assertSame($mensaje, $cuerpo['text'], 'Cabe en 280: se envía entero, sin recorte.');
    }

    /**
     * Google My Business envía entero un mensaje de 800 caracteres (cabe en 1500).
     */
    public function test_gmb_envia_entero_un_mensaje_de_800_caracteres(): void
    {
        foreach ($this->credenciales()['googlemybusiness'] as $opcion => $valor) {
            $GLOBALS['_cp_test_options'][$opcion] = $valor;
        }

        $GLOBALS['_cp_test_http'] = [];
        $GLOBALS['_cp_test_http_queue'] = [
            ['response' => ['code' => 200], 'body' => '{"name":"accounts/1/locations/2/localPosts/3"}'],
        ];

        $mensaje = trim(str_repeat('Huerto comunitario en Siero. ', 27));
        $this->assertGreaterThan(700, mb_strlen($mensaje));

        $resultado = (new GoogleMyBusiness())->publish(10, $mensaje, 'https://example.com/?p=10');

        $this->assertTrue($resultado['success']);
        $cuerpo = json_decode((string) $GLOBALS['_cp_test_http'][0]['args']['body'], true);
        $this->assertSame($mensaje, $cuerpo['summary'], 'Cabe en 1500: se envía entero.');
    }

    /**
     * TikTok recorta a 100 caracteres (no por palabras, no a mitad de palabra) y el contador
     * de Platform_Rules mide lo mismo que se envía (publisher#154).
     */
    public function test_tiktok_recorta_a_100_caracteres_y_el_contador_dice_lo_mismo(): void
    {
        $this->assertSame(100, \ConvocaPublisher\Platform_Rules::limit('tiktok'));

        foreach ($this->credenciales()['tiktok'] as $opcion => $valor) {
            $GLOBALS['_cp_test_options'][$opcion] = $valor;
        }

        $GLOBALS['_cp_test_http'] = [];
        $GLOBALS['_cp_test_http_queue'] = [
            ['response' => ['code' => 200], 'body' => '{"data":{"publish_id":"publicado-1"}}'],
        ];

        $mensaje = trim(str_repeat('Huerto urbano en Siero ', 12)); // 276 caracteres
        $this->assertGreaterThan(100, mb_strlen($mensaje));

        $resultado = (new TikTok())->publish(10, $mensaje, 'https://example.com/?p=10', 'https://example.com/video.mp4');

        $this->assertTrue($resultado['success']);
        $cuerpo  = json_decode((string) $GLOBALS['_cp_test_http'][0]['args']['body'], true);
        $titulo  = (string) ($cuerpo['post_info']['title'] ?? '');
        $this->assertLessThanOrEqual(100, mb_strlen($titulo), 'Lo enviado cabe en el límite que dice el contador.');
        $this->assertStringEndsWith('…', $titulo, 'Se recorta con puntos suspensivos, por caracteres.');
        $this->assertStringStartsWith('Huerto urbano en Siero', $titulo, 'Y no se parte a mitad de palabra.');
    }

    /**
     * La ayuda de X dice la plantilla de fábrica real (publisher#154).
     */
    public function test_la_ayuda_de_x_dice_la_plantilla_de_fabrica_real(): void
    {
        $campos = (new Twitter())->get_settings_fields();

        $this->assertStringContainsString('Por defecto: {title} {url}', $campos['convoca_publisher_twitter_template']['description']);
        $this->assertStringNotContainsString('Por defecto: {title} {url} {hashtags}', $campos['convoca_publisher_twitter_template']['description']);
    }

    /**
     * Google My Business rechaza `UNSPECIFIED_ALERT_TYPE` con `STANDARD` (publisher#22).
     */
    public function test_gmb_no_manda_alert_type_con_una_publicacion_standard(): void
    {
        foreach ($this->credenciales()['googlemybusiness'] as $opcion => $valor) {
            $GLOBALS['_cp_test_options'][$opcion] = $valor;
        }

        $GLOBALS['_cp_test_http'] = [];
        $GLOBALS['_cp_test_http_queue'] = [
            ['response' => ['code' => 200], 'body' => '{"name":"accounts/1/locations/2/localPosts/3"}'],
        ];

        $resultado = (new GoogleMyBusiness())->publish(10, 'Mensaje de prueba', 'https://example.com/?p=10');

        $this->assertTrue($resultado['success'], 'con 200 y name la publicación vale');
        $this->assertNotEmpty($GLOBALS['_cp_test_http'], 'tiene que haber llamado a la API');

        $cuerpo = json_decode((string) $GLOBALS['_cp_test_http'][0]['args']['body'], true);

        $this->assertArrayNotHasKey('alertType', $cuerpo, 'con STANDARD el campo no se manda: la API lo rechaza');
        $this->assertSame('STANDARD', $cuerpo['topicType']);
    }

    /**
     * Con imagen, el anuncio de GMB lleva el medio.
     */
    public function test_gmb_manda_la_imagen_cuando_la_hay(): void
    {
        foreach ($this->credenciales()['googlemybusiness'] as $opcion => $valor) {
            $GLOBALS['_cp_test_options'][$opcion] = $valor;
        }

        $GLOBALS['_cp_test_http'] = [];
        $GLOBALS['_cp_test_http_queue'] = [
            ['response' => ['code' => 200], 'body' => '{"name":"accounts/1/locations/2/localPosts/4"}'],
        ];

        (new GoogleMyBusiness())->publish(10, 'Mensaje', 'https://example.com/?p=10', 'https://example.com/foto.jpg');

        $cuerpo = json_decode((string) $GLOBALS['_cp_test_http'][0]['args']['body'], true);

        $this->assertSame('https://example.com/foto.jpg', $cuerpo['media'][0]['sourceUrl']);
        $this->assertSame('PHOTO', $cuerpo['media'][0]['mediaFormat']);
    }

    /**
     * TikTok sin vídeo no llama a la red y dice por qué.
     *
     * Antes llamaba a un endpoint v1 obsoleto con `video_url` vacío: toda publicación fallaba con
     * un error opaco y el token viajaba en el cuerpo (publisher#111).
     */
    public function test_tiktok_sin_video_lo_dice_sin_llamar_a_la_red(): void
    {
        foreach ($this->credenciales()['tiktok'] as $opcion => $valor) {
            $GLOBALS['_cp_test_options'][$opcion] = $valor;
        }
        $GLOBALS['_cp_test_http'] = array();

        $resultado = (new TikTok())->publish(10, 'Solo texto', 'https://example.com/?p=10');

        $this->assertFalse($resultado['success']);
        $this->assertStringContainsString('vídeo', (string) $resultado['error']);
        $this->assertSame(array(), $GLOBALS['_cp_test_http'], 'sin vídeo no se llama a TikTok');
    }

    /**
     * Con vídeo, la petición va a la API v2 con el token en la cabecera.
     */
    public function test_tiktok_con_video_usa_v2_y_bearer(): void
    {
        foreach ($this->credenciales()['tiktok'] as $opcion => $valor) {
            $GLOBALS['_cp_test_options'][$opcion] = $valor;
        }
        $GLOBALS['_cp_test_http'] = array();
        $GLOBALS['_cp_test_http_queue'] = array(
            array('response' => array('code' => 200), 'body' => '{"data":{"publish_id":"p-1"}}'),
        );

        $resultado = (new TikTok())->publish(10, 'Con vídeo', 'https://example.com/?p=10', 'https://example.com/video.mp4');

        $this->assertTrue($resultado['success']);
        $llamada = $GLOBALS['_cp_test_http'][0];
        $this->assertStringContainsString('/v2/post/publish/video/init/', $llamada['url']);
        $this->assertSame('Bearer tok', $llamada['args']['headers']['Authorization'] ?? '');
        $this->assertStringNotContainsString('"access_token"', (string) $llamada['args']['body'], 'el token no va en el cuerpo');
    }

    /**
     * @dataProvider canales
     */
    public function test_con_credenciales_y_red_que_falla_no_dice_que_publico(object $canal): void
    {
        foreach ($this->credenciales()[$canal->get_id()] as $opcion => $valor) {
            $GLOBALS['_cp_test_options'][$opcion] = $valor;
        }

        // La red contesta 500 (o el doble se queda sin respuestas y devuelve vacío).
        $GLOBALS['_cp_test_http_queue'] = [
            ['response' => ['code' => 500], 'body' => '{"error":"boom"}'],
            ['response' => ['code' => 500], 'body' => '{"error":"boom"}'],
        ];

        $resultado = $canal->publish(10, 'Mensaje de prueba', 'https://example.com/?p=10');

        $this->assertIsArray($resultado);
        $this->assertArrayHasKey('success', $resultado);
        $this->assertFalse($resultado['success'], 'si la red falla no puede decir que publicó');
        $this->assertNotEmpty($resultado['error'] ?? '', 'y tiene que decir por qué');
    }

    /**
     * Un servidor de Mastodon apuntando a la red interna convierte el canal en un SSRF
     * (publisher#117): se rechaza antes de tocar la red.
     */
    public function test_mastodon_rechaza_un_servidor_interno(): void
    {
        $GLOBALS['_cp_test_options']['convoca_publisher_mastodon_token']  = 'token';
        $GLOBALS['_cp_test_options']['convoca_publisher_mastodon_server'] = 'http://169.254.169.254';
        $GLOBALS['_cp_test_http'] = [];

        $resultado = (new Mastodon())->publish(1, 'Hola', 'https://example.test/x');

        $this->assertFalse($resultado['success']);
        $this->assertEmpty($GLOBALS['_cp_test_http'], 'no se llama a ningún sitio');
    }

    /**
     * `visibility` sale de una opción: si trae basura, Mastodon rechaza el envío (publisher#118).
     */
    public function test_mastodon_una_visibilidad_inventada_cae_a_public(): void
    {
        $GLOBALS['_cp_test_options']['convoca_publisher_mastodon_token']      = 'token';
        $GLOBALS['_cp_test_options']['convoca_publisher_mastodon_server']     = 'https://mastodon.social';
        $GLOBALS['_cp_test_options']['convoca_publisher_mastodon_visibility'] = 'secreta-de-la-mia';
        $GLOBALS['_cp_test_http_queue'] = array();

        (new Mastodon())->publish(1, 'Hola', 'https://example.test/x');

        $cuerpo = json_decode((string) ($GLOBALS['_cp_test_http'][0]['args']['body'] ?? '{}'), true);

        $this->assertSame('public', $cuerpo['visibility'] ?? null);
    }

    /**
     * Un mensaje con emojis y acentos no se corta a mitad de carácter: `substr` partía el UTF-8 y
     * el JSON salía inválido (publisher#120).
     */
    public function test_linkedin_corta_por_caracteres_no_por_bytes(): void
    {
        $GLOBALS['_cp_test_options']['convoca_publisher_linkedin_token'] = 'token';
        $GLOBALS['_cp_test_options']['convoca_publisher_linkedin_urn']   = 'urn:li:person:abc';
        $GLOBALS['_cp_test_http'] = [];

        $mensaje = str_repeat( 'ñ', 3005 ) . '🎉🎉🎉';

        (new LinkedIn())->publish(1, $mensaje, 'https://example.test/x');

        $cuerpo = json_decode((string) ($GLOBALS['_cp_test_http'][0]['args']['body'] ?? ''), true);

        $this->assertIsArray($cuerpo, 'el JSON del envío es válido');
        $texto = $cuerpo['specificContent']['com.linkedin.ugc.ShareContent']['shareCommentary']['text'];
        $this->assertSame(3000, mb_strlen($texto), 'el recorte cuenta caracteres');
        $this->assertTrue(mb_check_encoding($texto, 'UTF-8'), 'sin caracteres partidos');
    }

    /**
     * Sin URL pública no se manda `media`: LinkedIn rechaza el post entero (publisher#121).
     */
    public function test_linkedin_sin_url_publica_no_manda_media(): void
    {
        $GLOBALS['_cp_test_options']['convoca_publisher_linkedin_token'] = 'token';
        $GLOBALS['_cp_test_options']['convoca_publisher_linkedin_urn']   = 'urn:li:person:abc';
        $GLOBALS['_cp_test_http'] = [];

        (new LinkedIn())->publish(1, 'Hola', 'file:///etc/passwd');

        $cuerpo = json_decode((string) ($GLOBALS['_cp_test_http'][0]['args']['body'] ?? ''), true);

        $this->assertArrayNotHasKey('media', $cuerpo['specificContent']['com.linkedin.ugc.ShareContent'] ?? []);
    }
}
