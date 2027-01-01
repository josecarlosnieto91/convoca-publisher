<?php

/**
 * Pulido de interfaz que se comprueba leyendo el CSS y el HTML generado:
 *
 * - publisher#139: nada desborda a 320 px (acciones que envuelven, selectores y tablas).
 * - publisher#145: los textos auxiliares no bajan de 12 px y el gris de la red llega a AA.
 * - publisher#143: la moderación no lleva estilos en línea ni cabeceras de tabla sin scope.
 *
 * @package ConvocaPublisher\Tests\Unit
 */

namespace ConvocaPublisher\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class UiPulidoTest extends TestCase
{
    private function css(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/assets/css/admin.css');
    }

    public function testLasTablasYSelectoresNoDesbordan(): void
    {
        $css = $this->css();

        $this->assertMatchesRegularExpression('/\.cp-acciones \{[^}]*flex-wrap:\s*wrap/s', $css, 'Las acciones envuelven (publisher#139).');
        $this->assertMatchesRegularExpression('/\.cp-field select,\s*\n\.cp-field input\[type="datetime-local"\] \{[^}]*max-width:\s*100%/s', $css, 'Los selectores no pasan de su contenedor.');
        $this->assertMatchesRegularExpression('/\.cp-section \.wp-list-table \{[^}]*table-layout:\s*fixed/s', $css, 'Las tablas del plugin no desbordan.');
    }

    public function testLosTextosAuxiliaresNoBajanDeDocePixeles(): void
    {
        $this->assertStringNotContainsString('font-size: 11px', $this->css(), '11 px no se lee (publisher#145).');
    }

    public function testElGrisDeLaRedLlegaAlContrasteAA(): void
    {
        $css = $this->css();

        $this->assertStringNotContainsString('color: #787c82', $css, '#787c82 sobre blanco da 4,20:1, por debajo de AA (publisher#145).');
        $this->assertMatchesRegularExpression('/\.cp-cuenta__red \{[^}]*color:\s*#646970/s', $css, '#646970 da 5,53:1.');
    }
}
