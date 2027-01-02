<?php

/**
 * La pantalla de la cola: calendario (mes y semana), lista y reprogramar.
 *
 * Lo que se fija aquí: que el calendario pinte los días y los envíos de cada día, que los
 * envíos que ya salieron no se puedan arrastrar (no hay nada que mover), que la lista
 * enseñe lo que espera turno y lo que falló, y que la conversión de «qué día y qué hora»
 * del formulario a un sello de tiempo del sitio sea la correcta (esto último es lo que
 * rompe las fechas cuando se toca sin querer).
 */

namespace ConvocaPublisher\Tests {

    use ConvocaPublisher\Admin;
    use ConvocaPublisher\Plugin;
    use ConvocaPublisher\Profile_Store;
    use ConvocaPublisher\Queue;
    use PHPUnit\Framework\TestCase;

    final class QueueAdminTest extends TestCase
    {
        protected function setUp(): void
        {
            \cp_test_reset();

            parent::setUp();

            $GLOBALS['_cp_test_options']  = [];
            $GLOBALS['_cp_test_postmeta'] = [];
            $GLOBALS['_cp_test_posts']    = [];
            $GLOBALS['_cp_test_titles']   = [];
            $GLOBALS['_cp_test_db']       = ['rows' => [], 'inserts' => [], 'results' => []];

            // La pantalla actual se fija en una prueba (para los avisos): no puede quedarse puesta.
            $GLOBALS['_cp_test_screen_id'] = '';
            $_GET                          = [];
        }

        /**
         * Una cuenta lista para enviar y una entrada programada para dentro de unos días.
         *
         * @return array{0: int, 1: int} El id de la entrada y el sello de su envío.
         */
        private function escenario(int $dias = 3): array
        {
            Profile_Store::create('telegram', 'Telegram — Cuenta principal', [
                'convoca_publisher_telegram_token'   => 'TOKEN',
                'convoca_publisher_telegram_chat_id' => '-100',
            ]);

            $cuando = time() + ($dias * DAY_IN_SECONDS);
            $post   = 77;

            $GLOBALS['_cp_test_posts'][]                              = $post;
            $GLOBALS['_cp_test_titles'][$post]                        = 'Fiesta del centro';
            $GLOBALS['_cp_test_postmeta'][$post][Queue::SCHEDULE_META] = $cuando;

            return [$post, $cuando];
        }

        private function render(array $get): string
        {
            $_GET = array_merge(['page' => 'convoca-publisher', 'tab' => 'queue'], $get);

            ob_start();
            Admin::render_page();

            return (string) ob_get_clean();
        }

        // ── El calendario ───────────────────────────────────────────────────

        public function testElCalendarioDelMesPintaElEnvioEnSuDia(): void
        {
            [$post, $cuando] = $this->escenario();

            $html = $this->render([]);

            $this->assertStringContainsString('cp-cal', $html);
            $this->assertSame(42, substr_count($html, 'data-convoca-publisher-dia="'), 'Seis semanas de celdas, como cualquier calendario de mes.');
            $this->assertStringContainsString('data-convoca-publisher-dia="' . wp_date('Y-m-d', $cuando) . '"', $html, 'El día del envío está en la rejilla.');
            $this->assertStringContainsString('data-convoca-publisher-envio="schedule:' . $post . '"', $html);
            $this->assertStringContainsString('draggable="true"', $html, 'Lo que no ha salido se puede arrastrar.');
            $this->assertStringContainsString('Fiesta del centro', $html);
            $this->assertStringContainsString('Telegram — Cuenta principal', $html);
            $this->assertStringContainsString('Recolocar ahora', $html);
        }

        public function testElEnlaceHoyEsUnEnlaceConSuUrlYNoTextoEnCrudo(): void
        {
            $this->escenario();

            $html = $this->render([]);

            $this->assertMatchesRegularExpression(
                '#<a class="button" href="[^"]*tab=queue[^"]*vista=mes[^"]*anio=' . wp_date( 'Y' ) . '&mes=' . (int) wp_date( 'n' ) . '[^"]*">Hoy</a>#',
                $html,
                'El botón «Hoy» es un enlace con su href, no la URL suelta (publisher#163, #139).'
            );
            $this->assertSame(
                1,
                preg_match_all( '#<a class="button"[^>]*>Hoy</a>#', $html ),
                'Hay un solo «Hoy» y es un enlace (publisher#163).'
            );
        }

        public function testLasFlechasDelCalendarioSonEnlacesCerrados(): void
        {
            $this->escenario();

            $html = $this->render([]);

            $this->assertMatchesRegularExpression(
                '#<a class="button" aria-label="Mes anterior" href="[^"]+">&larr;</a>#',
                $html,
                'La flecha de mes anterior es un enlace con su etiqueta cerrada (publisher#163).'
            );
            $this->assertMatchesRegularExpression(
                '#<a class="button" aria-label="Mes siguiente" href="[^"]+">&rarr;</a>#',
                $html,
                'La flecha de mes siguiente es un enlace con su etiqueta cerrada (publisher#163).'
            );
        }

        public function testElCalendarioSeManejaConTecladoYSeAnuncia(): void
        {
            [$post] = $this->escenario();

            $html = $this->render([]);

            $this->assertStringContainsString('aria-label="Mes anterior"', $html, 'Las flechas tienen nombre (publisher#147).');
            $this->assertStringContainsString('aria-label="Mes siguiente"', $html);
            $this->assertStringContainsString('aria-current="page"', $html, 'La vista activa se anuncia.');
            $this->assertStringContainsString('tabindex="0"', $html, 'Los envíos se pueden enfocar con el teclado.');
            $this->assertStringContainsString('usa la lista de abajo', $html, 'Y se anuncia la alternativa de teclado.');
            $this->assertStringContainsString('Mover Fiesta del centro en Telegram — Cuenta principal', $html, 'Los botones dicen sobre qué envío actúan.');
            $this->assertStringContainsString('Quitar Fiesta del centro en Telegram — Cuenta principal', $html);
            $this->assertStringContainsString('Cuándo para Fiesta del centro en Telegram — Cuenta principal', $html);
        }

        public function testLaVistaDeSemanaPintaSieteDias(): void
        {
            $this->escenario();

            $html = $this->render(['vista' => 'semana']);

            $this->assertStringContainsString('Semana del ', $html);
            $this->assertSame(7, substr_count($html, 'data-convoca-publisher-dia="'), 'Una celda por día de la semana.');
        }

        public function testLosEnviosQueYaSalieronNoSeArrastran(): void
        {
            $this->escenario();

            update_option('convoca_publisher_publish_log', [
                [
                    'title'    => 'Ya salió',
                    'channel'  => 'Telegram — Cuenta principal',
                    'success'  => true,
                    'time'     => wp_date('Y-m-d H:i:s'),
                    'response' => 'ok',
                ],
            ]);

            $html = $this->render([]);

            $this->assertStringContainsString('cp-cal__envio--hecho', $html, 'Lo que ya salió se distingue.');
            $this->assertStringContainsString('draggable="false"', $html, 'Y no se puede arrastrar: no hay nada que mover.');
        }

        public function testElChipDeUnEnvioSalidoUsaElNombreDeLaCuentaYNoSuId(): void
        {
            $this->escenario();
            $cuenta = Profile_Store::all()[0];

            update_option('convoca_publisher_publish_log', [
                [
                    'title'    => 'Ya salió',
                    'channel'  => (string) $cuenta['id'],
                    'success'  => true,
                    'time'     => wp_date('Y-m-d H:i:s'),
                    'response' => 'ok',
                ],
            ]);

            $html = $this->render([]);

            $this->assertMatchesRegularExpression(
                '#<span class="cp-cal__envio cp-cal__envio--hecho"[^>]*>[^<]*' . preg_quote((string) $cuenta['name'], '#') . '[^<]*</span>#',
                $html,
                'El chip de un envío ya salido enseña el nombre visible de la cuenta (publisher#144).'
            );
            $this->assertStringNotContainsString(
                (string) $cuenta['id'],
                $html,
                'El chip no enseña el id crudo de la cuenta (publisher#144).'
            );
        }

        public function testUnFalloSeVeComoFallo(): void
        {
            $this->escenario();

            $GLOBALS['_cp_test_db']['results'] = [
                (object) [
                    'id' => 5, 'post_id' => 77, 'channel' => 'telegram', 'payload' => '',
                    'error_text' => 'HTTP 500', 'attempts' => 3, 'status' => 'failed',
                    'last_attempt' => wp_date('Y-m-d H:i:s', time() - 3600),
                    'next_attempt' => wp_date('Y-m-d H:i:s', time() - 1800),
                    'created_at'   => wp_date('Y-m-d H:i:s', time() - 7200),
                ],
            ];

            $html = $this->render([]);

            $this->assertStringContainsString('Atascado', $html);
            $this->assertStringContainsString('HTTP 500', $html);
            $this->assertStringContainsString('data-convoca-publisher-envio="retry:5"', $html);
        }

        public function testLaListaTraeReprogramarYQuitar(): void
        {
            $this->escenario();

            $html = $this->render([]);

            $this->assertStringContainsString('Lo que espera turno', $html);
            $this->assertStringContainsString('Lo último que salió', $html);
            $this->assertStringContainsString('name="convoca_publisher_cuando"', $html, 'Se puede cambiar la hora desde la lista.');
            $this->assertStringContainsString('convoca_publisher_queue_cancel', $html, 'Y quitarlo de la cola.');
        }

        public function testLaPantallaDeLaColaNoUsaEstilosSueltos(): void
        {
            $this->escenario();

            $html = $this->render([]);

            $this->assertStringNotContainsString('style="', $html);
            $this->assertStringNotContainsString('Ajustes', $html);
        }


        public function testLaSemanaAvanzaYNoVuelveSiempreAlPrincipio(): void
        {
            [, $cuando] = $this->escenario(3);

            $lunes = wp_date('Y-m-d', $cuando);
            $lunes = new \DateTimeImmutable($lunes, wp_timezone());
            $lunes = $lunes->modify('-' . ((int) $lunes->format('N') - 1) . ' days');

            $html = $this->render([
                'vista' => 'semana',
                'anio'  => (int) wp_date('Y', $cuando),
                'mes'   => (int) wp_date('n', $cuando),
                'dia'   => (int) wp_date('j', $cuando),
            ]);

            $this->assertStringContainsString('data-convoca-publisher-envio="schedule:', $html, 'La semana del envio lo trae.');
            $this->assertStringContainsString('data-convoca-publisher-dia="' . wp_date('Y-m-d', $cuando) . '"', $html);
            $this->assertSame(7, substr_count($html, 'data-convoca-publisher-dia="'));

            // Los enlaces llevan el día: sin él, la vista volvería siempre a la primera semana.
            $this->assertStringContainsString(
                'dia=' . $lunes->modify('+7 days')->format('j'),
                $html,
                'Avanzar de semana lleva el día de la semana siguiente.'
            );
            $this->assertStringContainsString(
                'dia=' . $lunes->modify('-7 days')->format('j'),
                $html,
                'Retroceder de semana lleva el día de la semana anterior.'
            );
        }


        public function testLosAvisosNoMandanAAjustes(): void
        {
            $GLOBALS['_cp_test_options']['convoca_publisher_privacy_acknowledged'] = false;
            $GLOBALS['_cp_test_screen_id']                       = 'toplevel_page_convoca-publisher';

            // Una cuenta sin credenciales: es lo que hace salir el segundo aviso, el del enlace.
            Profile_Store::create('mastodon', 'Mastodon — sin configurar', []);

            ob_start();
            \ConvocaPublisher\Notifications::show_alerts();

            $aviso = (string) ob_get_clean();

            $this->assertStringContainsString('aviso de privacidad en Configuración', $aviso, 'El aviso de privacidad manda a la pestaña que existe.');
            $this->assertStringContainsString('Ir a Configuración', $aviso, 'Y el de las cuentas sin configurar, también.');
            $this->assertStringNotContainsString('ajustes', strtolower($aviso), 'Ninguno puede mandar a una pestaña que no se llama así.');
        }

        // ── Qué día y qué hora (lo que rompe las fechas) ────────────────────

        public function testUnDiaDelCalendarioSeConvierteEnSuMananaDelSitio(): void
        {
            $sello = Admin::queue_parse_when('2026-09-20', '');

            $this->assertSame('2026-09-20 09:00', wp_date('Y-m-d H:i', $sello));
        }

        public function testUnaFechaYHoraDeLaListaSeRespeta(): void
        {
            $sello = Admin::queue_parse_when('', '2026-09-20T18:30');

            $this->assertSame('2026-09-20 18:30', wp_date('Y-m-d H:i', $sello));
        }

        public function testSinDatosNoSeInventaUnaFecha(): void
        {
            $this->assertSame(0, Admin::queue_parse_when('', ''));
            $this->assertSame(0, Admin::queue_parse_when('', 'mañana por la tarde'));
            $this->assertSame(0, Admin::queue_parse_when('próximamente', ''));
        }
    }
}

namespace {
}
