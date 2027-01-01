<?php

/**
 * Los scripts de `composer.json`: la puerta de `composer test` no puede citar scripts que no
 * existen, y un formateador que siempre falla no puede seguir ahí como si fuera un gate
 * (publisher#132).
 *
 * @package ConvocaPublisher\Tests
 */

namespace ConvocaPublisher\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ScriptsComposerTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function composer(): array
    {
        $crudo = file_get_contents(dirname(__DIR__, 2) . '/composer.json');
        $this->assertIsString($crudo);
        $datos = json_decode($crudo, true);
        $this->assertIsArray($datos, 'composer.json tiene que ser JSON válido.');

        return $datos;
    }

    public function test_el_agregado_test_solo_cita_scripts_que_existen(): void
    {
        $datos = $this->composer();
        $scripts = (array) ($datos['scripts'] ?? []);

        $this->assertIsArray($scripts['test'] ?? null, 'composer test tiene que ser una lista.');

        foreach ($scripts['test'] as $entrada) {
            $this->assertStringStartsWith('@', (string) $entrada, 'El agregado cita scripts con @: ' . $entrada);
            $nombre = substr((string) $entrada, 1);
            $this->assertArrayHasKey($nombre, $scripts, 'El script @' . $nombre . ' que cita composer test no existe.');
        }
    }

    public function test_no_reaparece_test_cs_como_script_rojo_sin_dueno(): void
    {
        $scripts = (array) ($this->composer()['scripts'] ?? []);

        // Decisión de publisher#132: php-cs-fixer no es gate en este repo (su reglamento pide
        // reformatear 89 de 124 ficheros). El estilo lo exige `composer test:phpcs`.
        $this->assertArrayNotHasKey('test:cs', $scripts);
        $this->assertArrayNotHasKey('test:cs-fix', $scripts);
        $this->assertArrayHasKey('test:phpcs', $scripts, 'La puerta de estilo sigue siendo phpcs.');
    }
}
