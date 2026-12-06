<?php

namespace ConvocaPublisher\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * El HTML de las pantallas del panel está bien formado.
 *
 * publisher#55: la pestaña Probar tenía un `</td>` de más, que el navegador perdona y esconde: el
 * HTML se «arregla» solo y nadie lo nota hasta que una columna se descuadra con otro tema de
 * escritorio. Un cierre sin apertura no se ve en pantalla, así que se vigila aquí.
 */
final class HtmlPestanasTest extends TestCase {

	/**
	 * Ficheros de pantalla del panel.
	 *
	 * @return string[]
	 */
	private function ficheros(): array {
		$base = dirname( __DIR__, 2 ) . '/includes';

		return glob( $base . '/class-vista-*.php' ) ?: array();
	}

	/**
	 * Ningún cierre de celda duplicado ni suelto.
	 */
	public function test_sin_cierres_de_celda_duplicados(): void {
		$culpables = array();

		foreach ( array_merge( $this->ficheros(), array( dirname( __DIR__, 2 ) . '/includes/class-admin.php' ) ) as $fichero ) {
			$texto = (string) file_get_contents( $fichero );

			if ( preg_match( '/<\/td>\s*<\/td>/', $texto ) ) {
				$culpables[] = basename( $fichero );
			}
		}

		$this->assertSame( array(), $culpables, 'un </td> de más no se ve en pantalla, así que lo vigila la prueba' );
	}

	/**
	 * Y aparte, el caso concreto que citaba el informe.
	 */
	public function test_la_pestana_probar_no_tiene_el_cierre_duplicado(): void {
		$texto = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/class-admin.php' );

		$desde = (int) strpos( $texto, 'No hay entradas publicadas que probar' );
		$this->assertGreaterThan( 0, $desde, 'la pestaña Probar tiene que estar' );

		$trozo = substr( $texto, $desde, 600 );

		$this->assertStringNotContainsString( "</td>\n\t\t\t\t\t\t</td>", $trozo );
	}
}
