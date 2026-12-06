<?php

/**
 * Envío por cuenta: no se repite lo que ya salió y «Compartir ahora» sí puede repetir.
 *
 * @package ConvocaPublisher\Tests
 */

namespace ConvocaPublisher\Tests\Unit;

use ConvocaPublisher\Policy;
use ConvocaPublisher\Publisher;
use ConvocaPublisher\Tests\Support\FakeChannel;
use PHPUnit\Framework\TestCase;

final class PublisherSentTest extends TestCase {

	protected function setUp(): void {
		\cp_test_reset();
		parent::setUp();
	}

	public function test_al_salir_se_apunta_la_cuenta_con_su_permalink(): void {
		$canal     = new FakeChannel( 'telegram-1', 'telegram', 'Telegram' );
		$publisher = new Publisher( array( 'telegram-1' => $canal ) );

		$publisher->publish_post( 5 );

		$enviadas = Publisher::sent_map( 5 );

		$this->assertArrayHasKey( 'telegram-1', $enviadas );
		$this->assertSame( 'ok', $enviadas['telegram-1']['post_id'] );
		$this->assertSame( 'https://example.com/?p=5', $enviadas['telegram-1']['permalink'] );
	}

	/**
	 * El «¿ya salió?» se vuelve a mirar con el cerrojo tomado.
	 *
	 * Entre la primera comprobación y el cerrojo, otro trabajador puede haber publicado: sin la
	 * segunda mirada, el que espera publica otra vez (publisher#60).
	 */
	public function test_se_recomprueba_despues_del_cerrojo(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local.
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/class-publisher.php' );

		$claim = strpos( $fuente, '! $this->claim(' );
		$recheck = strpos( $fuente, '$ya_enviadas = self::sent_map(' );

		$this->assertNotFalse( $claim );
		$this->assertNotFalse( $recheck );
		$this->assertGreaterThan( $claim, $recheck, 'la segunda mirada va después del cerrojo' );
	}

	/**
	 * Si el canal lanza una excepción tras enviar, se marca para revisar y no se reintenta solo.
	 *
	 * Antes el `try/finally` no tenía `catch`: no quedaba registro, la cuenta seguía como no
	 * enviada y el siguiente pase volvía a publicar (auditoría 2026-12, publisher#61).
	 */
	public function test_una_excepcion_tras_enviar_queda_para_revisar(): void {
		$canal     = new FakeChannel( 'telegram-1', 'telegram', 'Telegram', true, 'la red dijo que no', true );
		$publisher = new Publisher( array( 'telegram-1' => $canal ) );

		$resultado = $publisher->publish_post( 5 );

		$this->assertFalse( $resultado['telegram-1']['success'] );
		$this->assertTrue( $resultado['telegram-1']['ambiguous'] ?? false, 'el envío es ambiguo' );

		$revisar = get_post_meta( 5, '_convoca_publisher_revisar_' . md5( 'telegram-1' ), true );
		$this->assertNotSame( '', (string) $revisar, 'queda marcado para revisar' );

		$this->assertSame( array(), Publisher::sent_map( 5 ), 'no se da por enviada' );
	}

	/**
	 * Cada cuenta se apunta en su propia fila, no en un array compartido.
	 *
	 * Con un único array, dos envíos a la vez leían el mapa, cada uno añadía su cuenta y el
	 * segundo escribía encima: la marca del primero se perdía y un reintento duplicaba
	 * (auditoría 2026-12, publisher#62).
	 */
	public function test_cada_cuenta_tiene_su_propia_fila(): void {
		Publisher::mark_sent( 5, 'telegram-1', 'a' );
		Publisher::mark_sent( 5, 'facebook-1', 'b' );

		$crudo = get_post_meta( 5 );

		$this->assertArrayHasKey( '_convoca_publisher_sent_' . md5( 'telegram-1' ), $crudo );
		$this->assertArrayHasKey( '_convoca_publisher_sent_' . md5( 'facebook-1' ), $crudo );

		$mapa = Publisher::sent_map( 5 );

		$this->assertSame( 'a', $mapa['telegram-1']['post_id'] );
		$this->assertSame( 'b', $mapa['facebook-1']['post_id'] );
	}

	public function test_un_envio_normal_no_repite_la_cuenta_que_ya_salio(): void {
		$canal     = new FakeChannel( 'telegram-1', 'telegram', 'Telegram' );
		$publisher = new Publisher( array( 'telegram-1' => $canal ) );

		$publisher->publish_post( 5 );
		$publisher->publish_post( 5 );

		$this->assertCount( 1, $canal->sent, 'el segundo pase no puede volver a publicar' );
	}

	public function test_compartir_a_mano_repite_aunque_ya_haya_salido(): void {
		$canal     = new FakeChannel( 'telegram-1', 'telegram', 'Telegram' );
		$publisher = new Publisher( array( 'telegram-1' => $canal ) );

		$publisher->publish_post( 5 );
		$publisher->publish_to_accounts( 5, array( 'telegram-1' ), true, true );

		$this->assertCount( 2, $canal->sent, '«Compartir ahora» es la válvula de escape' );
	}

	public function test_compartir_a_mano_funciona_en_una_cuenta_manual(): void {
		update_option( Policy::MODE_OPTION, Policy::MODE_QUEUE );
		update_option( Policy::POLICY_OPTION, array( '*' => Policy::MANUAL ) );

		$canal     = new FakeChannel( 'telegram-1', 'telegram', 'Telegram' );
		$publisher = new Publisher( array( 'telegram-1' => $canal ) );

		$publisher->publish_to_accounts( 5, array( 'telegram-1' ), true, true );

		$this->assertCount( 1, $canal->sent, 'manual solo espera a que alguien lo comparta' );
	}

	public function test_una_entrada_publicada_por_una_cuenta_sigue_pudiendo_salir_por_otra(): void {
		$telegram = new FakeChannel( 'telegram-1', 'telegram', 'Telegram' );
		$facebook = new FakeChannel( 'facebook-1', 'facebook', 'Facebook' );

		$GLOBALS['_cp_test_postmeta'][5] = array(
			'_convoca_publisher_published' => true,
			Publisher::SENT_META          => array(
				'facebook-1' => array( 'time' => '2026-11-23 09:00:00', 'post_id' => 'fb', 'permalink' => '' ),
			),
		);

		$publisher = new Publisher(
			array(
				'telegram-1' => $telegram,
				'facebook-1' => $facebook,
			)
		);

		$publisher->publish_post( 5 );

		$this->assertCount( 1, $telegram->sent, 'la cuenta que faltaba recibe la entrada' );
		$this->assertCount( 0, $facebook->sent, 'la que ya la tenía no se repite' );
	}
}
