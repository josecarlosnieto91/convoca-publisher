<?php

namespace ConvocaPublisher\Tests;

use ConvocaPublisher\Secrets;
use PHPUnit\Framework\TestCase;

/**
 * Los secretos no salen en los mensajes de error.
 *
 * Auditoría 2026-12 (publisher#114): Telegram lleva el token en la ruta y los errores de
 * `wp_remote_*` arrastran la URL completa.
 */
class SecretsTest extends TestCase {

	/**
	 * Arnés limpio.
	 */
	protected function setUp(): void {
		$GLOBALS['_cp_test_options'] = array();
	}

	/**
	 * El token configurado no aparece en el texto.
	 */
	public function test_quita_el_token_configurado(): void {
		// Partido a propósito: el guardián de higiene del repo no debe confundirlo con uno real.
		$token = '6123456789:' . 'AAF' . str_repeat( 'x', 30 );
		$GLOBALS['_cp_test_options']['convoca_publisher_telegram_token'] = $token;

		$limpio = Secrets::redact( 'cURL error 6: https://api.telegram.org/bot' . $token . '/sendPhoto' );

		$this->assertStringNotContainsString( $token, $limpio );
		$this->assertStringContainsString( '***', $limpio );
	}

	/**
	 * Un token con forma de Telegram se limpia aunque no esté en los ajustes.
	 */
	public function test_quita_un_token_suelto_con_forma_de_telegram(): void {
		$token  = '123456789:' . str_repeat( 'Q', 34 );
		$limpio = Secrets::redact( 'fallo en https://api.telegram.org/bot' . $token . '/sendMessage' );

		$this->assertStringNotContainsString( $token, $limpio );
	}

	/**
	 * Y un `access_token` en la query tampoco se cuela.
	 */
	public function test_quita_access_token_de_una_url(): void {
		$limpio = Secrets::redact( 'https://graph.facebook.com/v22.0/123?fields=name&access_token=EAAGsecreto123' );

		$this->assertStringNotContainsString( 'EAAGsecreto123', $limpio );
	}

	/**
	 * El canal de Telegram limpia los dos caminos de error: el de `wp_error` con Secrets::redact()
	 * y el de la API con Respuestas::mensaje(), que redacta por dentro (publisher#114, #151).
	 */
	public function test_telegram_limpia_sus_errores(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local.
		$fuente = (string) file_get_contents( __DIR__ . '/../../includes/channels/class-telegram.php' );

		$this->assertSame(
			1,
			substr_count( $fuente, 'Secrets::redact(' ),
			'el error de wp_error pasa por el limpiador (publisher#114)'
		);
		$this->assertSame(
			1,
			substr_count( $fuente, 'Respuestas::mensaje(' ),
			'el error de la API pasa por Respuestas::mensaje(), que redacta (publisher#114, #151)'
		);
	}
}
