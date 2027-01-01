<?php

/**
 * Saneadores de los ajustes nuevos.
 *
 * @package ConvocaPublisher\Tests
 */

namespace ConvocaPublisher\Tests\Unit;

use ConvocaPublisher\Admin;
use ConvocaPublisher\Plugin;
use ConvocaPublisher\Profile_Store;
use PHPUnit\Framework\TestCase;

final class AdminAjustesTest extends TestCase
{
    protected function setUp(): void
    {
        \cp_test_reset();
        Plugin::reset();
        $GLOBALS['_cp_test_options'] = [];

        parent::setUp();
    }

    public function test_el_limite_diario_se_recorta(): void
    {
        $this->assertSame(0, Admin::sanitize_daily_limit(-3));
        $this->assertSame(20, Admin::sanitize_daily_limit(99));
        $this->assertSame(4, Admin::sanitize_daily_limit('4'));
    }

    public function test_el_enrutado_solo_guarda_cuentas_existentes(): void
    {
        $cuenta = Profile_Store::create('telegram', 'Telegram — Pruebas', [
            'convoca_publisher_telegram_token' => 'TOKEN',
        ]);
        $this->assertIsArray($cuenta);

        Plugin::reset();

        $rules = Admin::sanitize_routing([
            'cat_3' => [$cuenta['id'], 'no-existe'],
            'tag_9' => ['no-existe'],
            'invalida' => ['x'],
        ]);

        $this->assertSame(['cat_3' => [$cuenta['id']]], $rules);
    }

    // ── El grupo de las plantillas (publisher#135) ─────────────────────────────

    public function test_las_plantillas_viven_en_su_propio_grupo(): void
    {
        $GLOBALS['_cp_test_settings'] = [];
        Admin::register_settings();

        $grupos = $GLOBALS['_cp_test_settings'];
        $plantillas = $grupos[Admin::GRUPO_PLANTILLAS] ?? [];
        $general = $grupos['convoca_publisher_settings'] ?? [];

        // Guardar Plantillas solo toca lo registrado en su grupo: `options.php` pone vacío lo
        // registrado en el grupo que no viaja en el POST.
        foreach (array_keys(\ConvocaPublisher\Publisher::factory_templates()) as $red) {
            $clave = 'convoca_publisher_' . $red . '_template';
            $this->assertArrayHasKey($clave, $plantillas, 'La plantilla de ' . $red . ' se registra aunque no haya cuenta.');
            $this->assertArrayNotHasKey($clave, $general, $clave . ' no puede estar en el grupo general.');
        }

        $this->assertArrayHasKey('convoca_publisher_message_template', $plantillas);
        $this->assertArrayNotHasKey('convoca_publisher_message_template', $general);
        $this->assertArrayNotHasKey('convoca_publisher_daily_limit', $plantillas, 'Guardar Plantillas no reescribe el límite diario.');
        $this->assertArrayNotHasKey('convoca_publisher_account_policy', $plantillas, 'Ni la política por cuenta.');
        $this->assertArrayHasKey('convoca_publisher_daily_limit', $general);
        $this->assertArrayNotHasKey('convoca_publisher_test_channel', $general, 'El canal de pruebas no viaja en el grupo general.');
        $this->assertArrayHasKey('convoca_publisher_test_channel', $grupos[Admin::GRUPO_PRUEBA] ?? []);
    }
}
