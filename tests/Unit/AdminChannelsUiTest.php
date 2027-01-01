<?php

/**
 * Panel de canales: estado por canal y render de cada pantalla.
 *
 * Lo que se fija aquí:
 *  · El estado que ve el usuario (✅ Configurado · ❌ Falta token · ⚠️ Error al verificar ·
 *    🔑 Necesita reconexión) y, sobre todo, que un resultado de verificación viejo no se
 *    enseñe cuando la credencial ya es otra.
 *  · Que cada pantalla pinta algo, no usa estilos sueltos y no manda a pestañas que no
 *    existen (el aviso «Configura al menos un token en la pestaña de Ajustes» mandaba a
 *    una pestaña inexistente: era síntoma de otro fallo, pero el texto también sobraba).
 *  · Que la pantalla de un canal trae todo junto: campos, plantilla, verificación y guía.
 */

namespace ConvocaPublisher\Tests {

    use ConvocaPublisher\Admin;
    use ConvocaPublisher\Profile_Store;
    use ConvocaPublisher\Plugin;
    use ConvocaPublisher\Publisher;
    use PHPUnit\Framework\TestCase;

    if (!defined('CONVOCA_PUBLISHER_PLUGIN_URL')) {
        define('CONVOCA_PUBLISHER_PLUGIN_URL', 'http://example.com/wp-content/plugins/convoca-publisher/');
    }

    require_once CONVOCA_PUBLISHER_PLUGIN_DIR . 'includes/class-admin.php';

    final class AdminChannelsUiTest extends TestCase
    {
        protected function setUp(): void
        {
            \cp_test_reset();

            $GLOBALS['_cp_test_postmeta'] = [];
            parent::setUp();

            $GLOBALS['_cp_test_options'] = [];
            $_GET                        = [];
            $_REQUEST                    = [];

            // Que el doble de otra prueba no se cuele en el camino de las pantallas.
            unset($GLOBALS['_cp_publisher_stub']);
        }

        public function testLaPruebaDePublicacionListaLasEntradas(): void
        {
            // El desplegable salía VACÍO en producción: usaba `wp_dropdown_pages()`, que trabaja
            // con páginas (con `post_type => 'post'` no pinta nada). Sin entradas no hay forma
            // de probar la integración, que es justo lo que ofrece esta pestaña.
            $GLOBALS['_cp_test_posts']  = [1125, 306];
            $GLOBALS['_cp_test_titles'] = [1125 => 'Taller de huerto', 306 => 'Vegan Cooking Workshop'];

            $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'test']);

            $this->assertStringContainsString('name="convoca_publisher_test_post_id"', $html, 'Hay desplegable de entradas.');
            $this->assertStringContainsString('value="1125"', $html, 'Aparece la primera entrada.');
            $this->assertStringContainsString('Taller de huerto', $html, 'Con su título.');
            $this->assertStringNotContainsString('No hay entradas publicadas', $html, 'Y no sale el aviso de que no hay nada que probar.');
        }

        public function testSiNoHayEntradasPublicadasSeDiceEnVezDeDejarElDesplegableMudo(): void
        {
            $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'test']);

            $this->assertStringContainsString('No hay entradas publicadas', $html, 'Se explica, en vez de dejar un desplegable vacío sin decir por qué.');
        }

        public function testLasPlantillasSonMultilineaYEnsenanLaDeFabrica(): void
        {
            // Eran campos de una línea, y no por gusto: el saneado era `sanitize_text_field`,
            // que borra los saltos. Una plantilla de tres líneas volvía hecha una.
            $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'templates']);

            $this->assertSame(8, substr_count($html, '<textarea'), 'Una global y una por red (7), todas multilínea.');
            $this->assertStringNotContainsString(
                '<input type="text" name="convoca_publisher_message_template"',
                $html,
                'El campo global ya no es de una línea.'
            );
            $this->assertStringContainsString('la de fábrica para esta red', $html, 'Cada red dice con qué se queda si no escribes nada.');
            $this->assertStringContainsString('name="option_page" value="convoca_publisher_templates"', $html, 'El formulario de Plantillas guarda solo su grupo.');
        }

        public function testLasVariablesSalenDeUnaSolaListaYSePuedenInsertar(): void
        {
            // La ayuda y los botones salen de Publisher::variables(): si fueran dos listas, la
            // ayuda acabaría prometiendo una variable que ya no existe.
            $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'templates']);

            $this->assertCount(14, Publisher::variables(), 'Las de siempre más las que han salido del encargo y de comparar con otros plugins.');
            foreach (array_keys(Publisher::variables()) as $variable) {
                $this->assertStringContainsString(
                    'data-cp-insert="' . $variable . '"',
                    $html,
                    'Hay botón para insertar ' . $variable . '.'
                );
            }
            $this->assertStringContainsString('data-cp-preview', $html, 'Cada red tiene su panel de vista previa.');
            $this->assertStringContainsString('data-cp-reset', $html, 'Y su botón de volver a la de fábrica.');
        }

        public function testSinCanalDePruebasSeAvisaDeQueSoloSimula(): void
        {
            $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'test']);

            $this->assertStringContainsString('convoca_publisher_test_channel', $html, 'Se puede elegir el canal de pruebas.');
            $this->assertStringContainsString('Sin canal de pruebas, esto solo simula: no publica en ninguna red', $html, 'Y se avisa de que no publica.');
            $this->assertStringContainsString('Simular publicación', $html);
        }

        public function testPlantillasYConfiguracionDanEtiquetaACadaControl(): void
        {
            $cuenta = Profile_Store::create('facebook', 'Facebook QA', [
                'convoca_publisher_facebook_token'   => 'TOK',
                'convoca_publisher_facebook_page_id' => '1',
            ]);
            $this->assertIsArray($cuenta);

            $plantillas = $this->render(['page' => 'convoca-publisher', 'tab' => 'templates']);
            $this->assertStringContainsString('aria-label="Mensaje por defecto"', $plantillas, 'El textarea global tiene etiqueta (publisher#137).');
            $this->assertStringContainsString('aria-label="Plantilla para Facebook / Instagram"', $plantillas, 'Y el de cada red.');

            $GLOBALS['_cp_test_terms']['category'] = [(object) ['term_id' => 3, 'name' => 'Huerto']];
            $config = $this->render(['page' => 'convoca-publisher', 'tab' => 'settings']);

            $this->assertStringContainsString('<th scope="col">Criterio</th>', $config, 'La cabecera de la tabla de enrutado lleva scope.');
            $this->assertStringContainsString('aria-label="Facebook / Instagram · Facebook QA para «Huerto»"', $config, 'Cada casilla dice su cuenta y su criterio.');
            unset($GLOBALS['_cp_test_terms']);
        }

        public function testUnaSimulacionCorrectaNoSePintaComoFallo(): void
        {
            $cuenta = Profile_Store::create('facebook', 'Facebook QA', [
                'convoca_publisher_facebook_token'   => 'TOK',
                'convoca_publisher_facebook_page_id' => '1',
            ]);
            $this->assertIsArray($cuenta);

            $metodo = new \ReflectionMethod(Admin::class, 'imprimir_resultado_canal');

            ob_start();
            $metodo->invoke(null, (string) $cuenta['id'], [
                'success' => true,
                'dry_run' => true,
                'message' => 'Simulación: la entrada saldría así.',
            ]);
            $html = (string) ob_get_clean();

            $this->assertStringContainsString('ℹ️', $html, 'Una simulación correcta es información, no un fallo (publisher#146).');
            $this->assertStringNotContainsString('❌', $html);
            $this->assertStringContainsString('Facebook / Instagram · Facebook QA', $html, 'Se usa el nombre visible de la cuenta.');
            $this->assertStringContainsString('(' . $cuenta['id'] . ')', $html, 'El id queda solo como detalle.');
        }

        public function testProbarNombraElBotonRealYDaEtiquetaASusControles(): void
        {
            $cuenta = Profile_Store::create('facebook', 'Facebook QA', [
                'convoca_publisher_facebook_token'   => 'TOK',
                'convoca_publisher_facebook_page_id' => '1',
            ]);
            $this->assertIsArray($cuenta);

            $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'test']);

            $this->assertStringContainsString('haz clic en «Simular publicación»', $html, 'La ayuda nombra el botón que existe (publisher#146).');
            $this->assertStringNotContainsString('"Publicar en redes"', $html);
            $this->assertStringContainsString('<label for="convoca_publisher_test_channel">', $html, 'El selector tiene etiqueta (publisher#137).');
            $this->assertStringContainsString('<label for="convoca_publisher_test_post_id">', $html, 'Y el de la entrada también.');
            $this->assertStringContainsString('Facebook QA — Facebook / Instagram', $html, 'La red se nombra por su nombre visible, no por su id.');
        }

        public function testConCanalDePruebasElBotonDiceQueSoloVaAhi(): void
        {
            $GLOBALS['_cp_test_options']['convoca_publisher_test_channel'] = 'tg-pruebas';

            $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'test']);

            $this->assertStringContainsString('Publicar solo en el canal de pruebas', $html);
            $this->assertStringNotContainsString('esto publica en las redes configuradas', $html, 'Ya no hay nada que avisar: no va a publicar en ellas.');
        }

        private function canal(string $channel_id): object
        {
            $channels = Plugin::discover_channels();

            return $channels[$channel_id];
        }

        private function telegramConfigurado(): object
        {
            update_option('convoca_publisher_telegram_token', 'TOKEN-DE-PRUEBA');
            update_option('convoca_publisher_telegram_chat_id', '-1001234567890');

            return $this->canal('telegram');
        }

        private function render(array $get): string
        {
            $_GET = $get;

            ob_start();
            Admin::render_page();

            return (string) ob_get_clean();
        }

        /**
         * Guardar la pantalla con el campo secreto vacío conserva el token.
         *
         * Es la otra mitad de #41/#77: si el valor no se pinta, el formulario llega vacío y no
         * puede interpretarse como «bórralo».
         */
        public function testGuardarSinEscribirElSecretoConservaLoGuardado(): void
        {
            $campos = array(
                'convoca_publisher_telegram_token' => array('title' => 'Token', 'type' => 'password', 'description' => ''),
                'convoca_publisher_telegram_chat_id' => array('title' => 'Chat', 'type' => 'text', 'description' => ''),
                'convoca_publisher_telegram_template' => array('title' => 'Plantilla', 'type' => 'text', 'description' => ''),
            );

            $anteriores = array(
                'convoca_publisher_telegram_token'   => 'token-viejo',
                'convoca_publisher_telegram_chat_id' => '-100123',
            );

            $enviado = array(
                'convoca_publisher_telegram_token'    => '',
                'convoca_publisher_telegram_chat_id'  => '-100999',
                'convoca_publisher_telegram_template' => 'no debería guardarse aquí',
            );

            $ajustes = Admin::ajustes_del_formulario($campos, $enviado, $anteriores);

            $this->assertSame('token-viejo', $ajustes['convoca_publisher_telegram_token'], 'vacío = no lo cambio');
            $this->assertSame('-100999', $ajustes['convoca_publisher_telegram_chat_id'], 'lo demás sí se actualiza');
            $this->assertArrayNotHasKey('convoca_publisher_telegram_template', $ajustes, 'la plantilla va por su campo');
        }

        /**
         * El token guardado no se pinta en el HTML de la pantalla del canal.
         *
         * Auditoría 2026-12 (publisher#41 y #77): el valor descifrado salía en `value=""`, con lo
         * que quedaba en la caché del navegador, en una extensión o en una captura.
         */
        public function testElTokenNoSePintaEnElHtml(): void
        {
            $cuenta = Profile_Store::create('telegram', 'Canal de pruebas', ['convoca_publisher_telegram_token' => 'TOKEN-SECRETO-123456'], '');
            $GLOBALS['_cp_test_options']['convoca_publisher_telegram_token'] = 'TOKEN-SECRETO-123456';

            $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'channels', 'canal' => $cuenta['id']]);

            $this->assertStringNotContainsString('TOKEN-SECRETO-123456', $html, 'el token no viaja al navegador');
            $this->assertStringContainsString('Déjalo en blanco', $html, 'y se avisa de que se conserva');
        }

        // ── Estado del canal ────────────────────────────────────────────────

        public function testUnCanalSinCredencialesSeVeComoFaltaToken(): void
        {
            $status = Admin::channel_status($this->canal('telegram'));

            $this->assertSame('missing', $status['key']);
            $this->assertSame('❌', $status['icon']);
            $this->assertSame('Falta token', $status['label']);
        }

        /**
         * publisher#10: tener el token guardado NO es que funcione. Antes esta prueba daba por bueno el
         * ✅ sin haber hecho ni una llamada, que es exactamente lo que engañaba en la pantalla.
         */
        public function testUnCanalConfiguradoSinVerificarSeVeSinComprobar(): void
        {
            $status = Admin::channel_status($this->telegramConfigurado());

            $this->assertSame('unverified', $status['key']);
            $this->assertSame('⚠️', $status['icon']);
            $this->assertSame('Sin comprobar', $status['label']);
            $this->assertNotEmpty($status['detail'] ?? '', 'Debe explicar que no se ha comprobado todavía.');
        }

        public function testUnCanalVerificadoSeVeConfigurado(): void
        {
            $channel = $this->telegramConfigurado();

            update_option('convoca_publisher_verify_status', [
                'telegram' => [
                    'success'     => true,
                    'message'     => '✅ Conexión correcta. Bot: @ConvocaTestBot',
                    'time'        => current_time('mysql'),
                    'fingerprint' => Admin::channel_fingerprint($channel),
                ],
            ]);

            $status = Admin::channel_status($channel);

            $this->assertSame('ok', $status['key']);
            $this->assertSame('✅', $status['icon']);
        }

        public function testUnErrorDeCredencialSeVeComoNecesitaReconexion(): void
        {
            $channel = $this->telegramConfigurado();

            update_option('convoca_publisher_verify_status', [
                'telegram' => [
                    'success'     => false,
                    'message'     => 'Invalid token (401)',
                    'fingerprint' => Admin::channel_fingerprint($channel),
                ],
            ]);

            $status = Admin::channel_status($channel);

            $this->assertSame('reconnect', $status['key']);
            $this->assertSame('🔑', $status['icon']);
            $this->assertSame('Necesita reconexión', $status['label']);
            $this->assertSame('Invalid token (401)', $status['detail']);
        }

        public function testUnErrorQueNoEsDeCredencialesSeVeComoErrorAlVerificar(): void
        {
            $channel = $this->telegramConfigurado();

            update_option('convoca_publisher_verify_status', [
                'telegram' => [
                    'success'     => false,
                    'message'     => 'No se pudo conectar con el servidor',
                    'fingerprint' => Admin::channel_fingerprint($channel),
                ],
            ]);

            $status = Admin::channel_status($channel);

            $this->assertSame('error', $status['key']);
            $this->assertSame('⚠️', $status['icon']);
        }

        public function testUnErrorViejoSeIgnoraSiLaCredencialHaCambiado(): void
        {
            $channel = $this->telegramConfigurado();

            update_option('convoca_publisher_verify_status', [
                'telegram' => [
                    'success'     => false,
                    'message'     => 'Invalid token',
                    'fingerprint' => Admin::channel_fingerprint($channel),
                ],
            ]);

            $this->assertSame('reconnect', Admin::channel_status($channel)['key']);

            // Token nuevo: la verificación anterior ya no dice nada de esta configuración, así que el
            // canal queda SIN COMPROBAR (publisher#10: antes se pintaba ✅ «Configurado»).
            update_option('convoca_publisher_telegram_token', 'OTRO-TOKEN');

            $status = Admin::channel_status($channel);
            $this->assertSame('unverified', $status['key']);
            $this->assertSame('⚠️', $status['icon']);
        }

        public function testDetectaLosErroresQueSuenanACredencial(): void
        {
            foreach (['Invalid token', 'HTTP 403', 'token expirado', 'Unauthorized', 'access token has expired', 'OAuth error'] as $message) {
                $this->assertTrue(Admin::looks_like_auth_error($message), $message);
            }

            foreach (['No se pudo conectar', 'Sin respuesta del servidor', 'Cuota agotada'] as $message) {
                $this->assertFalse(Admin::looks_like_auth_error($message), $message);
            }
        }

        // ── Pantallas ───────────────────────────────────────────────────────

        public function testUnAltaConErroresVuelveALaFichaConLosValoresEscritos(): void
        {
            Admin::aviso_canales('No se ha guardado la cuenta. Revisa los avisos.', true, [
                'errores' => ['El token de Facebook es obligatorio.'],
                'valores' => [
                    'cuenta_nombre'                     => 'Mi página',
                    'convoca_publisher_facebook_token'  => 'token-escrito',
                ],
            ]);

            $html = $this->render(['page' => 'convoca-publisher', 'canal' => 'facebook', 'nueva' => 1]);

            $this->assertStringContainsString('El token de Facebook es obligatorio.', $html, 'La ficha enseña los errores de validación (publisher#141).');
            $this->assertStringContainsString('value="Mi página"', $html, 'Y conserva lo escrito.');
            $this->assertStringContainsString('value="token-escrito"', $html, 'También la credencial que se acaba de teclear.');
            $this->assertStringContainsString('notice-error', $html);
        }

        public function testLaFichaMuestraElResultadoDeVerificarLaConexion(): void
        {
            $cuenta = Profile_Store::create('facebook', 'Facebook QA', [
                'convoca_publisher_facebook_token'   => 'tok',
                'convoca_publisher_facebook_page_id' => '1',
            ]);
            $this->assertIsArray($cuenta);

            $GLOBALS['_cp_test_transients']['convoca_publisher_verify_result_1'] = [
                'success' => false,
                'message' => 'Malformed access token',
            ];

            $html = $this->render([
                'page'                       => 'convoca-publisher',
                'canal'                      => $cuenta['id'],
                'convoca_publisher_verified' => $cuenta['id'],
            ]);

            $this->assertStringContainsString('La verificación falló', $html, 'El resultado se pinta en la propia ficha (publisher#142).');
            $this->assertStringContainsString('Malformed access token', $html);
            $this->assertStringContainsString('notice-error', $html);

            $GLOBALS['_cp_test_transients']['convoca_publisher_verify_result_1'] = [
                'success' => true,
                'message' => 'Conexión correcta. Página: Facebook QA',
            ];

            $ok = $this->render([
                'page'                       => 'convoca-publisher',
                'canal'                      => $cuenta['id'],
                'convoca_publisher_verified' => $cuenta['id'],
            ]);

            $this->assertStringContainsString('Conexión correcta: Conexión correcta. Página: Facebook QA', $ok);
            $this->assertStringContainsString('notice-success', $ok, 'Éxito y fallo se distinguen a simple vista.');
            $this->assertStringContainsString('verificada el', $ok, 'Con la fecha de la verificación.');
        }

        public function testElAltaNuevaNoTraeNombrePuestoYElAvisoDeBorradoSeVe(): void
        {
            $html = $this->render(['page' => 'convoca-publisher', 'canal' => 'facebook', 'nueva' => 1]);

            $this->assertStringNotContainsString('Facebook / Instagram — cuenta nueva', $html, 'El nombre no llega prellenado (publisher#148).');
            $this->assertMatchesRegularExpression('/name="cuenta_nombre" value=""/', $html);
            $this->assertStringContainsString('placeholder="Por ejemplo: «Telegram — Cuenta principal»"', $html);

            Admin::aviso_canales('Cuenta borrada.');
            $tab = $this->render(['page' => 'convoca-publisher', 'tab' => 'channels']);

            $this->assertStringContainsString('Cuenta borrada.', $tab, 'Tras borrar una cuenta, Canales lo dice.');
        }

        public function testGuardarMuestraConfirmacionEnConfiguracionPlantillasYProbar(): void
        {
            foreach (['settings', 'templates', 'test'] as $tab) {
                $html = $this->render(['page' => 'convoca-publisher', 'tab' => $tab, 'settings-updated' => 'true']);

                $this->assertStringContainsString('Cambios guardados.', $html, 'Falta el aviso de guardado en la pestaña ' . $tab . ' (publisher#138).');
            }

            $sin = $this->render(['page' => 'convoca-publisher', 'tab' => 'settings']);

            $this->assertStringNotContainsString('Cambios guardados.', $sin, 'Sin guardar no se anuncia nada.');
        }

        public function testConfiguracionNoSaltaDeH1AH3YTraeSuAvisoDePrivacidadEnH2(): void
        {
            $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'settings']);

            $pos_h1 = strpos($html, '<h1');
            $pos_h2 = strpos($html, '<h2', (int) $pos_h1);
            $pos_h3 = strpos($html, '<h3', (int) $pos_h1);

            $this->assertNotFalse($pos_h1);
            $this->assertNotFalse($pos_h2, 'Tras el H1 tiene que venir un H2 (publisher#149).');
            $this->assertTrue(false === $pos_h3 || $pos_h2 < $pos_h3, 'Antes de un H2 no puede haber un H3.');
            $this->assertStringContainsString('Aviso de privacidad', $html);
        }

        public function testConCeroCuentasConfiguracionDiceQueNoHayNadaQueDecidirYEnlazaACanales(): void
        {
            $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'settings']);

            $this->assertStringContainsString('Todavía no hay ninguna cuenta configurada', $html, 'La sección «Qué hace cada cuenta» tiene su estado vacío (publisher#152).');
            $this->assertStringContainsString('Ir a Canales para crear la primera', $html);
            $this->assertStringContainsString('tab=channels', $html);
        }

        public function testElMenuNoTieneUnSubmenuConElMismoNombreQueElMenu(): void
        {
            $GLOBALS['_cp_test_menus'] = [];
            Admin::add_menu_page();

            $subs = $GLOBALS['_cp_test_menus']['sub'] ?? [];
            $this->assertNotEmpty($subs);
            $this->assertSame('convoca-publisher', $subs[0]['menu_slug']);
            $this->assertSame('Canales', $subs[0]['menu_title'], 'El primer submenú dice a dónde lleva, no repite el nombre del menú (publisher#151).');
            $this->assertSame('convoca-publisher', $subs[0]['parent_slug'], 'El menú sigue siendo de primer nivel: el plugin funciona sin convoca-core.');
        }

        public function testLaPantallaDeCanalesListaLasSieteRedes(): void
        {
            $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'channels']);

            foreach (['Telegram', 'Mastodon', 'Facebook', 'LinkedIn', 'Twitter', 'TikTok', 'Google'] as $nombre) {
                $this->assertStringContainsString($nombre, $html);
            }

            $this->assertStringContainsString('cp-status', $html);
            $this->assertStringContainsString('Sin cuenta', $html, 'Una red sin cuentas dice «Sin cuenta», no «Falta token».');
            $this->assertStringNotContainsString('Falta token', $html, '«Falta token» es solo para una cuenta a la que le falta la credencial.');
            $this->assertStringContainsString('Añadir cuenta', $html);
        }

        public function testUnaRedConCuentasLasListaConEstadoYAcciones(): void
        {
            Profile_Store::create('telegram', 'Telegram — Cuenta principal', [
                'convoca_publisher_telegram_token'   => 'TOKEN',
                'convoca_publisher_telegram_chat_id' => '-100',
            ]);

            $propia = static fn(): bool => true;
            add_filter('convoca_publisher_redes_pro', $propia);

            try {
                $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'channels']);
            } finally {
                remove_filter('convoca_publisher_redes_pro', $propia);
            }

            $this->assertStringContainsString('Telegram — Cuenta principal', $html);
            $this->assertStringContainsString('1 cuenta', $html);
            $this->assertStringContainsString('Configurar', $html);
            $this->assertStringContainsString('Verificar conexión', $html);
        }

        public function testSinCanalesConfiguradosSaleElAsistenteDeInicio(): void
        {
            $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'channels']);

            $this->assertStringContainsString('Por dónde empezar', $html);
            $this->assertStringContainsString('Empezar por Facebook / Instagram', $html, 'El asistente empieza por una red que se puede configurar sin licencia.');
            $this->assertStringNotContainsString('Empezar por Telegram', $html);
        }

        public function testSinLicenciaLasRedesProNoOfrecenAnadirCuenta(): void
        {
            $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'channels']);

            $this->assertStringContainsString('Licencia PRO', $html, 'Las tarjetas PRO se marcan como tales.');
            $this->assertStringNotContainsString('canal=telegram', $html, 'Sin licencia no se ofrece el alta de Telegram.');
            $this->assertStringNotContainsString('canal=mastodon', $html);
            $this->assertStringContainsString('canal=facebook', $html, 'Las redes gratuitas sí se pueden añadir.');
            $this->assertFalse(Admin::red_permitida('telegram'), 'Guardar una cuenta PRO sin licencia está bloqueado.');
            $this->assertTrue(Admin::red_permitida('facebook'));
        }

        public function testConLicenciaLasRedesProOfrecenAnadirCuenta(): void
        {
            $con_licencia = static fn(): bool => true;
            add_filter('convoca_publisher_redes_pro', $con_licencia);

            try {
                $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'channels']);
                $permitida = Admin::red_permitida('telegram');
            } finally {
                remove_filter('convoca_publisher_redes_pro', $con_licencia);
            }

            $this->assertStringContainsString('canal=telegram', $html);
            $this->assertTrue($permitida);
        }

        public function testConUnCanalConfiguradoYaNoSaleElAsistente(): void
        {
            $this->telegramConfigurado();

            $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'channels']);

            $this->assertStringNotContainsString('Por dónde empezar', $html);
        }

        public function testLaPantallaDeUnaCuentaTraeTodoJunto(): void
        {
            $cuenta = Profile_Store::create('telegram', 'Telegram — Cuenta principal', [
                'convoca_publisher_telegram_token'   => 'TOKEN',
                'convoca_publisher_telegram_chat_id' => '-100',
            ], '{title} propio');

            $this->assertIsArray($cuenta);

            $html = $this->render(['page' => 'convoca-publisher', 'canal' => $cuenta['id']]);

            $this->assertStringContainsString('name="convoca_publisher_telegram_token"', $html);
            $this->assertStringContainsString('name="convoca_publisher_telegram_chat_id"', $html);
            $this->assertStringContainsString('cuenta_plantilla', $html);
            $this->assertStringContainsString('{title} propio', $html);
            $this->assertStringContainsString('Verificar conexión', $html);
            $this->assertStringContainsString('#canal-telegram', $html);
            $this->assertStringContainsString('Todos los canales', $html);
            $this->assertStringContainsString('Borrar cuenta', $html);
        }

        public function testLaPantallaDeCuentaNuevaPideLosDatosYNoTraeBorrar(): void
        {
            $html = $this->render(['page' => 'convoca-publisher', 'canal' => 'telegram', 'nueva' => 1]);

            $this->assertStringContainsString('Crear cuenta', $html);
            $this->assertStringContainsString('Mientras falten datos, esta cuenta no publicará nada', $html);
            $this->assertStringContainsString('name="convoca_publisher_telegram_token"', $html);
            $this->assertStringNotContainsString('Borrar cuenta', $html);
        }

        public function testSeAvisaCuandoLaRedLlegaAlLimiteDeCuentas(): void
        {
            for ($i = 1; $i <= Profile_Store::LIMIT_PER_NETWORK; ++$i) {
                Profile_Store::create('telegram', 'Cuenta ' . $i);
            }

            $propia = static fn(): bool => true;
            add_filter('convoca_publisher_redes_pro', $propia);

            try {
                $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'channels']);
            } finally {
                remove_filter('convoca_publisher_redes_pro', $propia);
            }

            $this->assertStringContainsString('Límite alcanzado', $html);
        }

        public function testNingunaPantallaUsaEstilosSueltosNiMencionaAjustes(): void
        {
            $screens = [
                ['page' => 'convoca-publisher', 'tab' => 'channels'],
                ['page' => 'convoca-publisher', 'tab' => 'settings'],
                ['page' => 'convoca-publisher', 'tab' => 'templates'],
                ['page' => 'convoca-publisher', 'tab' => 'test'],
                ['page' => 'convoca-publisher', 'tab' => 'moderation'],
                ['page' => 'convoca-publisher', 'tab' => 'guide'],
                ['page' => 'convoca-publisher', 'canal' => 'telegram', 'nueva' => 1],
                ['page' => 'convoca-publisher', 'canal' => 'mastodon'],
                ['page' => 'convoca-publisher', 'canal' => 'linkedin'],
            ];

            foreach ($screens as $get) {
                $html    = $this->render($get);
                $etiqueta = (string) wp_json_encode($get);

                $this->assertNotSame('', $html, 'La pantalla ' . $etiqueta . ' no pinta nada.');
                $this->assertStringNotContainsString('style="', $html, 'Estilo suelto en ' . $etiqueta);
                $this->assertStringNotContainsString('Ajustes', $html, 'Menciona una pestaña que no existe: ' . $etiqueta);
            }
        }

        public function testCadaCanalTieneSuAnclaEnLaGuia(): void
        {
            $html = $this->render(['page' => 'convoca-publisher', 'tab' => 'guide']);

            foreach (['facebook', 'linkedin', 'twitter', 'tiktok', 'googlemybusiness', 'telegram', 'mastodon'] as $channel_id) {
                $this->assertStringContainsString('id="canal-' . $channel_id . '"', $html);
            }
        }

        public function testLaUrlDeUnaPestanaApuntaAlPanel(): void
        {
            $url = Admin::tab_url('channels', ['canal' => 'telegram']);

            $this->assertStringContainsString('page=convoca-publisher', $url);
            $this->assertStringContainsString('tab=channels', $url);
            $this->assertStringContainsString('canal=telegram', $url);
        }
    }
}

namespace {
}
