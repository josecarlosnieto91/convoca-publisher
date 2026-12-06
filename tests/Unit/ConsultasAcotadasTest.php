<?php

namespace ConvocaPublisher\Tests;

use ConvocaPublisher\Manejador_Cola;
use ConvocaPublisher\Queue;
use PHPUnit\Framework\TestCase;

/**
 * Las consultas piden lo que van a usar, no el tope global.
 *
 * - `needs_help()` precargaba la meta post a post: cincuenta consultas para cincuenta entradas
 *   (publisher#91).
 * - `overdue()` traía hasta el tope global para devolver veinte (publisher#90).
 * - `forzar_atrasados` con «todos» podía encadenar dos centenares de envíos externos en una sola
 *   petición (publisher#52).
 * - El rechazo por moderación escribía el historial por su cuenta, sin el cerrojo que tiene
 *   `Historial::anadir` (publisher#57).
 */
class ConsultasAcotadasTest extends TestCase {

	/**
	 * Entorno limpio.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['_cp_test_postmeta']         = array();
		$GLOBALS['_cp_test_options']          = array();
		$GLOBALS['_cp_test_meta_cache_calls'] = array();
		$GLOBALS['_cp_test_get_posts_args']   = array();
	}

	/**
	 * Limpieza.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['_cp_test_meta_cache_calls'] );

		parent::tearDown();
	}

	// ── #91 ─────────────────────────────────────────────────────────────────────────────

	/**
	 * La meta se precarga en una sola llamada, con todos los IDs de la página.
	 */
	public function test_needs_help_precarga_la_meta_de_todos_los_posts(): void {
		$GLOBALS['_cp_test_posts'] = array( 11, 12, 13 );

		$GLOBALS['_cp_test_postmeta'][11][ Queue::HELP_META ] = '1';
		$GLOBALS['_cp_test_postmeta'][13][ Queue::HELP_META ] = '1';

		$pendientes = Queue::needs_help();

		$this->assertSame( array( 11, 13 ), $pendientes );
		$this->assertCount( 1, $GLOBALS['_cp_test_meta_cache_calls'], 'una precarga para toda la página, no una por post' );
		$this->assertSame( 'post', $GLOBALS['_cp_test_meta_cache_calls'][0]['tipo'] );
		$this->assertSame( array( 11, 12, 13 ), $GLOBALS['_cp_test_meta_cache_calls'][0]['ids'] );
	}

	/**
	 * Sin posts no se llama a precargar nada.
	 */
	public function test_needs_help_sin_posts_no_precarga(): void {
		$GLOBALS['_cp_test_posts'] = array();

		$this->assertSame( array(), Queue::needs_help() );
		$this->assertSame( array(), $GLOBALS['_cp_test_meta_cache_calls'] );
	}

	// ── #90 ─────────────────────────────────────────────────────────────────────────────

	/**
	 * El límite de `overdue` llega a la consulta, con margen para las cuentas.
	 */
	public function test_overdue_pasa_el_limite_a_la_consulta(): void {
		$GLOBALS['_cp_test_posts'] = array();

		Queue::overdue( 5 );

		$this->assertNotEmpty( $GLOBALS['_cp_test_get_posts_args'], 'tiene que haber consultado' );

		$primera = $GLOBALS['_cp_test_get_posts_args'][0];

		$this->assertSame( 25, $primera['posts_per_page'] ?? null, 'cinco pedidas, margen de cinco por entrada' );
	}

	/**
	 * Y `scheduled_entries` sin límite sigue usando el tope global, no el de la llamada.
	 */
	public function test_scheduled_entries_sin_limite_usa_el_tope_global(): void {
		$GLOBALS['_cp_test_posts'] = array();

		Queue::scheduled_entries( 0, time() );

		$primera = $GLOBALS['_cp_test_get_posts_args'][0];

		$this->assertGreaterThan( 25, $primera['posts_per_page'] ?? 0 );
	}

	// ── #57 ─────────────────────────────────────────────────────────────────────────────

	/**
	 * Solo hay un escritor del historial: la opción no se escribe a mano en ningún otro sitio.
	 *
	 * Se recorre el código en vez de mirar una lista escrita a mano: si mañana alguien escribe la
	 * opción directamente (sin el cerrojo), la prueba se pone en rojo (publisher#57).
	 */
	public function test_nadie_escribe_el_historial_a_mano(): void {
		$base    = dirname( __DIR__, 2 ) . '/includes';
		$ficheros = glob( $base . '/*.php' ) ?: array();
		$culpables = array();

		foreach ( $ficheros as $fichero ) {
			if ( 'class-historial.php' === basename( $fichero ) ) {
				continue;
			}

			$texto = (string) file_get_contents( $fichero );

			// Dos cadenas en vez de una expresión regular: se lee mejor y no hay escapes que se
			// pierdan por el camino. Los espacios se ignoran buscando la parte firme.
			$escribe  = str_contains( $texto, "update_option( 'convoca_publisher_publish_log'" );
			$escribe  = $escribe || str_contains( $texto, 'update_option( self::OPCION' );
			$escribe  = $escribe || str_contains( $texto, 'update_option(\'convoca_publisher_publish_log\'' );

			if ( $escribe ) {
				$culpables[] = basename( $fichero );
			}
		}

		$this->assertSame( array(), $culpables, 'el historial se escribe por Historial::anadir() y por nadie más' );
	}

	// ── #52 ─────────────────────────────────────────────────────────────────────────────

	/**
	 * Una pasada de «todos» se queda en diez.
	 */
	public function test_una_pasada_se_queda_en_diez(): void {
		$pedidos = range( 1, 25 );

		$pasada = Manejador_Cola::ids_de_una_pasada( $pedidos );

		$this->assertCount( 10, $pasada );
		$this->assertSame( array( 1, 2, 3, 4, 5, 6, 7, 8, 9, 10 ), $pasada );
	}

	/**
	 * Diez o menos pasan enteros; los repetidos y los ceros no ocupan sitio.
	 */
	public function test_con_menos_de_diez_pasan_todos_y_sin_repetidos(): void {
		$this->assertSame( array( 5, 6, 7 ), Manejador_Cola::ids_de_una_pasada( array( 5, 6, 7 ) ) );
		$this->assertSame( array( 5, 6 ), Manejador_Cola::ids_de_una_pasada( array( 5, 0, 6, 5, '' ) ) );
	}

	/**
	 * Con más de diez, una pasada recoge los diez primeros y la siguiente el resto.
	 */
	public function test_la_siguiente_pasada_recoge_el_resto(): void {
		$pedidos = array( 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12 );

		$primera  = Manejador_Cola::ids_de_una_pasada( $pedidos );
		$segunda  = Manejador_Cola::ids_de_una_pasada( array_diff( $pedidos, $primera ) );

		$this->assertSame( array( 11, 12 ), $segunda );
	}
}
