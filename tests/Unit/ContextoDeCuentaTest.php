<?php

namespace ConvocaPublisher\Tests\Unit;

use ConvocaPublisher\Ajustes;
use PHPUnit\Framework\TestCase;

/**
 * Los ajustes de una cuenta van por el plugin, no por un filtro global de WordPress.
 *
 * Antes, `Channel_Profile` inyectaba los tokens con `pre_option_<opción>`: cualquier código que
 * corriera dentro del callback los veía como si fueran los del sitio, y dependía de que nadie
 * enganchara el mismo filtro con más prioridad (publisher#126).
 */
final class ContextoDeCuentaTest extends TestCase {

	/**
	 * Entorno limpio.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['_cp_test_options'] = array();
	}

	/**
	 * Sin contexto se lee la opción del sitio.
	 */
	public function test_sin_contexto_se_lee_el_sitio(): void {
		$GLOBALS['_cp_test_options']['convoca_publisher_mastodon_token'] = 'token-del-sitio';

		$this->assertSame( 'token-del-sitio', Ajustes::texto( 'convoca_publisher_mastodon_token' ) );
	}

	/**
	 * Con contexto, manda el de la cuenta.
	 */
	public function test_con_contexto_manda_la_cuenta(): void {
		$GLOBALS['_cp_test_options']['convoca_publisher_mastodon_token'] = 'token-del-sitio';

		$dentro = Ajustes::con(
			array( 'convoca_publisher_mastodon_token' => 'token-de-la-cuenta' ),
			static fn(): string => Ajustes::texto( 'convoca_publisher_mastodon_token' )
		);

		$this->assertSame( 'token-de-la-cuenta', $dentro );
		$this->assertSame( 'token-del-sitio', Ajustes::texto( 'convoca_publisher_mastodon_token' ), 'al salir vuelve el del sitio' );
	}

	/**
	 * **La clave del arreglo**: dentro del contexto, un `get_option()` directo sigue viendo el sitio.
	 *
	 * Con `pre_option_*` cualquier plugin veía la credencial de la cuenta. Ese era el coste real.
	 */
	public function test_dentro_del_contexto_get_option_no_se_contamina(): void {
		$GLOBALS['_cp_test_options']['convoca_publisher_mastodon_token'] = 'token-del-sitio';

		Ajustes::con(
			array( 'convoca_publisher_mastodon_token' => 'token-de-la-cuenta' ),
			static function (): void {
				// Es lo que haría cualquier otro plugin en un filtro: consultar la opción.
			}
		);

		$visto = Ajustes::con(
			array( 'convoca_publisher_mastodon_token' => 'token-de-la-cuenta' ),
			static fn(): mixed => get_option( 'convoca_publisher_mastodon_token', '' )
		);

		$this->assertSame( 'token-del-sitio', $visto, 'un tercero no puede ver la credencial de la cuenta' );
	}

	/**
	 * Anidado: el de dentro manda y al salir queda el de fuera.
	 */
	public function test_los_contextos_se_anidan(): void {
		$resultado = Ajustes::con(
			array( 'convoca_publisher_mastodon_token' => 'cuenta-de-fuera' ),
			static function (): array {
				$dentro = Ajustes::con(
					array( 'convoca_publisher_mastodon_token' => 'cuenta-de-dentro' ),
					static fn(): string => Ajustes::texto( 'convoca_publisher_mastodon_token' )
				);

				return array( 'dentro' => $dentro, 'fuera' => Ajustes::texto( 'convoca_publisher_mastodon_token' ) );
			}
		);

		$this->assertSame( 'cuenta-de-dentro', $resultado['dentro'] );
		$this->assertSame( 'cuenta-de-fuera', $resultado['fuera'], 'el de dentro no debe quedarse colgado' );
	}

	/**
	 * Si el callback revienta, el contexto se quita igual.
	 */
	public function test_el_contexto_se_quita_aunque_falle(): void {
		$GLOBALS['_cp_test_options']['convoca_publisher_mastodon_token'] = 'token-del-sitio';

		try {
			Ajustes::con(
				array( 'convoca_publisher_mastodon_token' => 'cuenta' ),
				static function (): void {
					throw new \RuntimeException( 'revienta' );
				}
			);
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'revienta', $e->getMessage() );
		}

		$this->assertSame( 0, Ajustes::contextos_abiertos(), 'no puede quedar un contexto abierto' );
		$this->assertSame( 'token-del-sitio', Ajustes::texto( 'convoca_publisher_mastodon_token' ) );
	}

	/**
	 * Un valor del contexto que es `null` cae a la opción del sitio, no la anula.
	 */
	public function test_un_valor_nulo_no_anula_el_del_sitio(): void {
		$GLOBALS['_cp_test_options']['convoca_publisher_mastodon_token'] = 'token-del-sitio';

		$valor = Ajustes::con(
			array( 'convoca_publisher_mastodon_token' => null ),
			static fn(): string => Ajustes::texto( 'convoca_publisher_mastodon_token' )
		);

		$this->assertSame( 'token-del-sitio', $valor );
	}

	/**
	 * Y la credencial del contexto se limpia con las mismas reglas que la del sitio.
	 */
	public function test_el_contexto_pasa_por_la_misma_limpieza(): void {
		$valor = Ajustes::con(
			array( 'convoca_publisher_x_token' => array( 'no', 'soy', 'texto' ) ),
			static fn(): string => Ajustes::texto( 'convoca_publisher_x_token', 'defecto' )
		);

		$this->assertSame( 'defecto', $valor, 'un array en el contexto tampoco puede llegar como credencial' );
	}
}
