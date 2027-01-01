<?php

/**
 * Avisos de administración del plugin (publisher#140).
 *
 * Salían en todo wp-admin (Escritorio, Entradas, …), el descarte no se guardaba en ningún
 * sitio y contaban intentos de la cola como «publicaciones».
 *
 * @package ConvocaPublisher\Tests\Unit
 */

namespace ConvocaPublisher\Tests\Unit;

use ConvocaPublisher\Notifications;
use PHPUnit\Framework\TestCase;

final class NotificationsTest extends TestCase
{
    protected function setUp(): void
    {
        \cp_test_reset();
        $GLOBALS['_cp_test_options'] = [];
        $GLOBALS['_cp_test_options']['convoca_publisher_privacy_acknowledged'] = true;
        $GLOBALS['_cp_test_db'] = ['rows' => [], 'inserts' => [], 'results' => []];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['_cp_test_screen_id'], $GLOBALS['_cp_test_db'], $GLOBALS['_cp_test_options']);
    }

    private function html(): string
    {
        ob_start();
        Notifications::show_alerts();

        return (string) ob_get_clean();
    }

    public function test_los_avisos_de_reintentos_salen_solo_en_las_pantallas_del_plugin(): void
    {
        $GLOBALS['_cp_test_screen_id'] = 'dashboard';
        $GLOBALS['_cp_test_db']['var'] = 2;

        $this->assertStringNotContainsString('reintentar', $this->html(), 'En el Escritorio no salen los avisos del plugin.');

        $GLOBALS['_cp_test_screen_id'] = 'toplevel_page_convoca-publisher';
        $html = $this->html();

        $this->assertStringContainsString('envíos pendientes de reintentar', $html, 'En las pantallas del plugin sí salen.');
        $this->assertStringNotContainsString('publicaciones pendientes de reintentar', $html, 'Y hablan de envíos, no de publicaciones distintas.');
        $this->assertStringContainsString('2 envíos fallaron definitivamente', $html);
    }

    public function test_el_aviso_global_de_privacidad_no_se_repite_en_configuracion(): void
    {
        $GLOBALS['_cp_test_screen_id']    = 'toplevel_page_convoca-publisher';
        $GLOBALS['_cp_test_options']['convoca_publisher_privacy_acknowledged'] = false;

        $_GET = ['page' => 'convoca-publisher', 'tab' => 'channels'];
        try {
            $en_canales = $this->html();
        } finally {
            unset($_GET);
        }

        $this->assertStringContainsString('Aviso de privacidad', $en_canales, 'En las demás pantallas del plugin el aviso global sí sale.');

        $_GET = ['page' => 'convoca-publisher', 'tab' => 'settings'];
        try {
            $en_configuracion = $this->html();
        } finally {
            unset($_GET);
        }

        $this->assertStringNotContainsString('Aviso de privacidad', $en_configuracion, 'En Configuración ya está la caja con la casilla: no se repite (publisher#149).');
    }
}
