<?php

/**
 * El README del repo: la cara del proyecto en el espejo.
 *
 * Estaba con los datos de la 1.4.2 (PHP 8.0, WP 6.0, 7 redes) y enlaces al GitHub personal,
 * cuando el repositorio de desarrollo vive en el Forgejo y el espejo no se empuja (#159).
 *
 * @package ConvocaPublisher\Tests
 */

namespace ConvocaPublisher\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ReadmeTest extends TestCase
{
    private function leer(string $fichero): string
    {
        $contenido = file_get_contents(dirname(__DIR__, 2) . '/' . $fichero);
        $this->assertIsString($contenido);

        return $contenido;
    }

    public function test_el_readme_lleva_la_version_y_los_requisitos_de_la_cabecera(): void
    {
        $readme = $this->leer('README.md');
        $cabecera = $this->leer('convoca-publisher.php');

        preg_match('/^ \* Version: (.+)$/m', $cabecera, $m);
        $version = trim($m[1] ?? '');
        $this->assertNotSame('', $version);

        $this->assertStringContainsString('## 🏷️ Versión', $readme);
        $this->assertMatchesRegularExpression('/## 🏷️ Versión\s+' . preg_quote($version, '/') . '\s/', $readme, 'La versión del README es la de la cabecera.');
        $this->assertStringContainsString('- PHP 8.2+', $readme);
        $this->assertStringContainsString('- WordPress 6.4+', $readme);
        $this->assertStringContainsString('PHP-8.2%2B', $readme);
        $this->assertStringContainsString('WordPress-6.4%2B', $readme);
    }

    public function test_el_readme_no_depende_del_espejo_de_github(): void
    {
        $readme = $this->leer('README.md');

        $this->assertStringNotContainsString('github.com/josecarlosnieto91', $readme, 'El README no enlaza al GitHub personal: el repositorio vive en Forgejo.');
        $this->assertStringContainsString('https://getconvoca.app', $readme);
        $this->assertStringContainsString('https://docs.getconvoca.app', $readme);
    }

    public function test_el_readme_dice_las_redes_que_hay(): void
    {
        $readme = $this->leer('README.md');

        $this->assertStringContainsString('8 redes sociales (7 canales)', $readme);
        $this->assertStringContainsString('7 canales que publican en 8 redes', $readme);
    }
}
