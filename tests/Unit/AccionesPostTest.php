<?php

namespace ConvocaPublisher\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Las acciones con efecto no se disparan desde un GET.
 *
 * Auditoría 2026-12 (publisher#96): borrar el historial, reintentar y aprobar o rechazar
 * propuestas iban con enlaces GET; un enlace con nonce filtrado (por ejemplo en el Referer)
 * ejecutaba la acción.
 */
class AccionesPostTest extends TestCase {

	/**
	 * Ruta del plugin.
	 */
	private const RAIZ = __DIR__ . '/../..';

	/**
	 * La vista del registro no lleva acciones por enlace.
	 */
	public function test_la_vista_de_registro_no_usa_enlaces_de_accion(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local.
		$fuente = (string) file_get_contents( self::RAIZ . '/includes/class-vista-registro.php' );

		$this->assertStringNotContainsString( 'admin.php?action=convoca_publisher', $fuente );
		$this->assertStringNotContainsString( 'wp_nonce_url', $fuente, 'las acciones van por formulario, no por URL' );
	}

	/**
	 * Los cuatro formularios existen y apuntan a admin-post.php.
	 */
	public function test_las_acciones_son_formularios_post(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local.
		$fuente = (string) file_get_contents( self::RAIZ . '/includes/class-vista-registro.php' );

		foreach ( array(
			'convoca_publisher_delete_log',
			'convoca_publisher_retry_log',
			'convoca_publisher_approve_review',
			'convoca_publisher_reject_review',
		) as $accion ) {
			$this->assertStringContainsString( 'name="action" value="' . $accion . '"', $fuente, $accion );
		}

		$this->assertGreaterThanOrEqual( 4, substr_count( $fuente, 'method="post"' ) );
		$this->assertGreaterThanOrEqual( 4, substr_count( $fuente, "admin-post.php" ) );
	}

	/**
	 * Los manejadores leen de POST y están colgados de `admin_post_`.
	 */
	public function test_los_manejadores_leen_de_post(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local.
		$admin = (string) file_get_contents( self::RAIZ . '/includes/class-admin.php' );

		foreach ( array( 'delete_log', 'retry_log', 'approve_review', 'reject_review' ) as $accion ) {
			$this->assertStringContainsString( "admin_post_convoca_publisher_{$accion}", $admin, "admin_post_{$accion}" );
			$this->assertStringNotContainsString( "admin_action_convoca_publisher_{$accion}", $admin, "sin ruta GET para {$accion}" );
		}

		$this->assertStringContainsString( "isset( \$_POST['post'] )", $admin, 'el reintento lee de POST' );
		$this->assertSame( 2, substr_count( $admin, "isset( \$_POST['id'] )" ), 'aprobar y rechazar leen de POST' );
	}
}
