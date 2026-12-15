<?php

/**
 * Cuenta en `observar`: registra sin llamar al canal y sin propuesta aprobable.
 *
 * @package ConvocaPublisher\Tests
 */

namespace ConvocaPublisher\Tests\Unit;

use ConvocaPublisher\Admin\Log_View;
use ConvocaPublisher\Policy;
use ConvocaPublisher\Publisher;
use ConvocaPublisher\Retry;
use ConvocaPublisher\Tests\Support\FakeChannel;
use PHPUnit\Framework\TestCase;

final class ObservarTest extends TestCase {

	protected function setUp(): void {
		\cp_test_reset();
		parent::setUp();

		$GLOBALS['_cp_test_options']    = array();
		$GLOBALS['_cp_test_postmeta']   = array();
		$GLOBALS['_cp_test_posts']      = array( 5 );
		$GLOBALS['_cp_test_titles'][5]  = 'Entrada observada';
		$GLOBALS['_cp_test_status'][5]  = 'publish';
		$GLOBALS['_cp_test_db']         = array( 'rows' => array(), 'inserts' => array() );
		$GLOBALS['wpdb']                = new \wpdb();
		$GLOBALS['wpdb']->insert_id     = 0;
	}

	public function test_observar_no_llama_al_canal_y_deja_una_fila_observado(): void {
		update_option( Policy::MODE_OPTION, Policy::MODE_AUTO );
		update_option( Policy::POLICY_OPTION, array( '*' => Policy::OBSERVE ) );

		$canal     = new FakeChannel( 'telegram-1', 'telegram', 'Telegram — Pruebas' );
		$publisher = new Publisher( array( 'telegram-1' => $canal ) );

		$results = $publisher->publish_post( 5 );

		$this->assertSame( array(), $canal->sent, 'observar no puede hablar con la red.' );
		$this->assertTrue( ! empty( $results['telegram-1']['observed'] ) );
		$this->assertEmpty( $results['telegram-1']['success'] ?? true );

		$inserts = $GLOBALS['_cp_test_db']['inserts'] ?? array();
		$this->assertCount( 1, $inserts, 'una fila de observación, no una propuesta ni un reintento.' );
		$this->assertSame( Retry::STATUS_OBSERVED, $inserts[0]['data']['status'] );
		$this->assertSame( 'telegram-1', $inserts[0]['data']['channel'] );
		$this->assertStringContainsString( 'Entrada observada', (string) $inserts[0]['data']['payload'] );

		// Sin marca de enviada: la cuenta sigue «sin salir» y no hay propuesta aprobable.
		$this->assertSame( array(), Publisher::sent_map( 5 ) );

		// El historial la muestra con su estado propio y sin botón de reintentar.
		$log = get_option( 'convoca_publisher_publish_log', array() );
		$this->assertCount( 1, $log );
		$this->assertTrue( ! empty( $log[0]['observed'] ) );
		$this->assertSame( 'observado', Log_View::status( $log[0] ) );
		$this->assertFalse( Log_View::retryable( $log[0] ), 'una observación no se reintenta.' );
	}

	public function test_observar_es_idempotente_al_republicar(): void {
		update_option( Policy::POLICY_OPTION, array( '*' => Policy::OBSERVE ) );

		$canal     = new FakeChannel( 'telegram-1', 'telegram' );
		$publisher = new Publisher( array( 'telegram-1' => $canal ) );

		$publisher->publish_post( 5 );
		// El doble de la base no aplica la clave única: se le dice que la fila ya existe,
		// que es lo que la segunda pasada ve en el MySQL de verdad.
		$GLOBALS['_cp_test_db']['var'] = '1';
		$publisher->publish_post( 5 );

		$this->assertSame( array(), $canal->sent );
		$this->assertCount( 1, $GLOBALS['_cp_test_db']['inserts'] ?? array(), 'no se multiplican filas ni entradas de historial.' );
		$this->assertCount( 1, get_option( 'convoca_publisher_publish_log', array() ) );
	}

	public function test_pasar_a_auto_publica_una_vez(): void {
		update_option( Policy::POLICY_OPTION, array( '*' => Policy::OBSERVE ) );

		$canal     = new FakeChannel( 'telegram-1', 'telegram' );
		$publisher = new Publisher( array( 'telegram-1' => $canal ) );

		$publisher->publish_post( 5 );
		$this->assertSame( array(), $canal->sent );

		update_option( Policy::POLICY_OPTION, array( '*' => Policy::AUTO ) );

		$publisher->publish_post( 5 );
		$publisher->publish_post( 5 );

		$this->assertCount( 1, $canal->sent, 'al salir de observar publica una sola vez.' );
	}

	public function test_observar_no_crea_propuesta(): void {
		update_option( Policy::POLICY_OPTION, array( '*' => Policy::OBSERVE ) );

		$canal     = new FakeChannel( 'telegram-1', 'telegram' );
		$publisher = new Publisher( array( 'telegram-1' => $canal ) );

		$this->assertSame( 0, $publisher->propose_post( 5 ) );
		$this->assertSame( array(), $GLOBALS['_cp_test_db']['inserts'] ?? array() );
	}

	public function test_una_fila_observada_no_se_puede_aprobar(): void {
		$GLOBALS['_cp_test_db']['row'] = (object) array(
			'id'      => 9,
			'post_id' => 5,
			'channel' => 'telegram-1',
			'status'  => Retry::STATUS_OBSERVED,
		);

		$resultado = Retry::approve( 9 );

		$this->assertFalse( $resultado['success'] );
		$this->assertSame( array(), $GLOBALS['_cp_test_db']['inserts'] ?? array() );
	}

	public function test_la_vista_previa_dice_que_observa(): void {
		update_option( Policy::POLICY_OPTION, array( '*' => Policy::OBSERVE ) );

		$canal     = new FakeChannel( 'telegram-1', 'telegram', 'Telegram — Pruebas' );
		$publisher = new Publisher( array( 'telegram-1' => $canal ) );

		$preview = $publisher->preview_post( 5 );

		$this->assertStringContainsString( 'observar', strtolower( (string) $preview['telegram-1']['message'] ) );
		$this->assertSame( array(), $canal->sent );
	}
}
