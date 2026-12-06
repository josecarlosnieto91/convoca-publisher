<?php

namespace ConvocaPublisher\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Los enlaces que abren pestaña nueva llevan `rel`.
 *
 * Sin `rel="noopener"` la página externa recibe `window.opener` en navegadores antiguos y puede
 * llevar la pestaña de origen a otro sitio. Sin `noreferrer`, además, recibe la URL de la que vienes,
 * que en el panel puede llevar un nonce.
 *
 * Auditoría 2026-12 (publisher#54, publisher#107).
 */
class EnlacesExternosTest extends TestCase {

	/**
	 * Ficheros PHP del plugin (sin las copias empaquetadas).
	 *
	 * @return string[]
	 */
	private function ficheros(): array {
		$raiz   = dirname( __DIR__, 2 );
		$salida = array();

		foreach ( array( 'includes', 'admin', 'assets' ) as $carpeta ) {
			$ruta = $raiz . '/' . $carpeta;

			if ( ! is_dir( $ruta ) ) {
				continue;
			}

			$iterador = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $ruta, \FilesystemIterator::SKIP_DOTS ) );

			foreach ( $iterador as $fichero ) {
				if ( $fichero->isFile() && 'php' === $fichero->getExtension() ) {
					$salida[] = $fichero->getPathname();
				}
			}
		}

		$salida[] = $raiz . '/convoca-publisher.php';

		return $salida;
	}

	/**
	 * Ningún `target="_blank"` se queda sin `rel`.
	 */
	public function test_ningun_enlace_externo_sin_rel(): void {
		$culpables = array();

		foreach ( $this->ficheros() as $fichero ) {
			$contenido = (string) file_get_contents( $fichero );

			// Cada aparición de target="_blank" tiene que venir con rel en la misma etiqueta.
			if ( preg_match_all( '/<a\b[^>]*target="_blank"[^>]*>/i', $contenido, $coincidencias ) ) {
				foreach ( $coincidencias[0] as $etiqueta ) {
					if ( ! preg_match( '/rel="[^"]*noopener/', $etiqueta ) ) {
						$culpables[] = basename( $fichero ) . ': ' . $etiqueta;
					}
				}
			}
		}

		$this->assertSame(
			array(),
			$culpables,
			"hay enlaces con target=\"_blank\" sin rel=\"noopener\":\n" . implode( "\n", $culpables )
		);
	}

	/**
	 * Y cuando llevan `rel`, incluye `noreferrer` además de `noopener`.
	 */
	public function test_el_rel_lleva_noreferrer(): void {
		$raiz = dirname( __DIR__, 2 ) . '/includes';

		$iterador = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $raiz, \FilesystemIterator::SKIP_DOTS ) );

		$sin_noreferrer = array();

		foreach ( $iterador as $fichero ) {
			if ( ! $fichero->isFile() || 'php' !== $fichero->getExtension() ) {
				continue;
			}

			$contenido = (string) file_get_contents( $fichero->getPathname() );

			if ( preg_match_all( '/rel="([^"]*noopener[^"]*)"/i', $contenido, $coincidencias ) ) {
				foreach ( $coincidencias[1] as $rel ) {
					if ( ! str_contains( $rel, 'noreferrer' ) ) {
						$sin_noreferrer[] = $fichero->getFilename() . ' -> ' . $rel;
					}
				}
			}
		}

		$this->assertSame( array(), $sin_noreferrer, "falta noreferrer en:\n" . implode( "\n", $sin_noreferrer ) );
	}
}
