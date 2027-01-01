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

    /**
     * readme.txt es la ficha del listado de WordPress.org y no puede contar cosas que el
     * código desmiente (publisher#133).
     */
    public function test_el_readme_txt_dice_la_verdad(): void
    {
        $readme   = $this->leer('readme.txt');
        $cabecera = $this->leer('convoca-publisher.php');

        preg_match('/^ \* Version: (.+)$/m', $cabecera, $mv);
        preg_match('/^ \* Tested up to: (.+)$/m', $cabecera, $mt);
        $version = trim($mv[1] ?? '');
        $tested  = trim($mt[1] ?? '');

        $this->assertStringContainsString('Tested up to: ' . $tested, $readme, 'Tested up to igual que la cabecera.');
        $this->assertStringContainsString('Stable tag: ' . $version, $readme);
        $this->assertMatchesRegularExpression('/^= ' . preg_quote($version, '/') . ' =/m', $readme, 'El changelog del listado llega hasta la versión de la cabecera.');
        $this->assertStringContainsString('(max 5 attempts)', $readme, 'Los reintentos son 5, no 2.');
        $this->assertStringNotContainsString('simultaneous channels', $readme, 'No hay una constante que respalde «8 canales simultáneos».');

        foreach (['{titulo_negrita}', '{entradilla}', '{featured_image}', '{categorias}', '{categorias_hashtags}', '{etiquetas}', '{sitio}', '{autor_url}'] as $variable) {
            $this->assertStringContainsString($variable, $readme, 'La lista de variables del listado está completa: falta ' . $variable . '.');
        }
    }
}
