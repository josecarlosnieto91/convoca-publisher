<?php
/**
 * El registro de publicaciones y la cola de moderación, aparte de `Admin`.
 *
 * Los dos pintaban sin llamar a nada de la clase: se leen datos y se escribe HTML. Sacarlos deja
 * `Admin` más cerca de ser un controlador.
 *
 * @package ConvocaPublisher
 */

namespace ConvocaPublisher;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registro y moderación.
 */
final class Vista_Registro {

	public static function log_page(): void {
		$logs = get_option( 'convoca_publisher_publish_log', array() );
		$logs = is_array( $logs ) ? $logs : array();

		$redes   = array();
		$nombres = array();

		foreach ( Plugin::accounts() as $id => $cuenta ) {
			$redes[ (string) $id ]   = $cuenta->get_channel_id();
			$nombres[ (string) $id ] = $cuenta->get_name();
		}

		// Nombre visible de cada red para el filtro «Red»: el valor sigue siendo el id, pero lo
		// que se lee es lo mismo que en el resto de la pantalla (publisher#151).
		$nombres_red = array();

		foreach ( Plugin::networks() as $id_red => $red_canal ) {
			$nombres_red[ (string) $id_red ] = $red_canal->get_name();
		}

		// Solo se lee para filtrar la vista: no cambia nada, así que no hay nada que verificar.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
		$red    = isset( $_GET['cp-red'] ) ? sanitize_key( wp_unslash( (string) $_GET['cp-red'] ) ) : '';
		$cuenta = isset( $_GET['cp-cuenta'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['cp-cuenta'] ) ) : '';
		$estado = isset( $_GET['cp-estado'] ) ? sanitize_key( wp_unslash( (string) $_GET['cp-estado'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

		$datos = Admin\Log_View::facets( $logs, $redes );
		$vista = Admin\Log_View::filter(
			$logs,
			array(
				'network'  => $red,
				'account'  => $cuenta,
				'status'   => $estado,
				'networks' => $redes,
			)
		);

		// Se pagina de 25 en 25: el historial guarda hasta 200 filas y volcarlas todas de una vez
		// deja una pantalla larga de leer.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo se lee para paginar.
		$pagina   = isset( $_GET['cp-pagina'] ) ? max( 1, (int) $_GET['cp-pagina'] ) : 1;
		$paginado = Admin\Log_View::page( $vista, $pagina, 25 );

		$aviso = get_transient( 'convoca_publisher_queue_notice_' . get_current_user_id() );
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Historial de publicaciones', 'convoca-publisher' ); ?></h1>

			<?php if ( is_string( $aviso ) && '' !== $aviso ) : ?>
				<div class="notice notice-info is-dismissible"><p><?php echo esc_html( $aviso ); ?></p></div>
				<?php delete_transient( 'convoca_publisher_queue_notice_' . get_current_user_id() ); ?>
			<?php endif; ?>

			<?php if ( 0 === $datos['total'] ) : ?>
				<p><?php echo esc_html__( 'No hay publicaciones registradas todavía.', 'convoca-publisher' ); ?></p>
			<?php else : ?>
				<form method="get" class="cp-filters">
					<input type="hidden" name="page" value="convoca-publisher-log" />
					<label for="cp-red"><?php echo esc_html__( 'Red', 'convoca-publisher' ); ?></label>
					<select name="cp-red" id="cp-red">
						<option value=""><?php echo esc_html__( 'Todas', 'convoca-publisher' ); ?></option>
						<?php foreach ( $datos['networks'] as $id_red ) : ?>
							<option value="<?php echo esc_attr( $id_red ); ?>" <?php selected( $red, $id_red ); ?>><?php echo esc_html( $nombres_red[ (string) $id_red ] ?? (string) $id_red ); ?></option>
						<?php endforeach; ?>
					</select>

					<label for="cp-cuenta"><?php echo esc_html__( 'Cuenta', 'convoca-publisher' ); ?></label>
					<select name="cp-cuenta" id="cp-cuenta">
						<option value=""><?php echo esc_html__( 'Todas', 'convoca-publisher' ); ?></option>
						<?php foreach ( $datos['accounts'] as $id_cuenta => $etiqueta ) : ?>
							<option value="<?php echo esc_attr( $id_cuenta ); ?>" <?php selected( $cuenta, (string) $id_cuenta ); ?>><?php echo esc_html( Admin\Log_View::label( (string) $id_cuenta, $redes, $nombres, $nombres_red ) ); ?></option>
						<?php endforeach; ?>
					</select>

					<label for="cp-estado"><?php echo esc_html__( 'Resultado', 'convoca-publisher' ); ?></label>
					<select name="cp-estado" id="cp-estado">
						<option value=""><?php echo esc_html__( 'Todos', 'convoca-publisher' ); ?></option>
						<option value="ok" <?php selected( $estado, 'ok' ); ?>><?php echo esc_html__( 'Salió', 'convoca-publisher' ); ?> (<?php echo (int) $datos['statuses']['ok']; ?>)</option>
						<option value="fail" <?php selected( $estado, 'fail' ); ?>><?php echo esc_html__( 'Falló', 'convoca-publisher' ); ?> (<?php echo (int) $datos['statuses']['fail']; ?>)</option>
						<option value="observado" <?php selected( $estado, 'observado' ); ?>><?php echo esc_html__( 'Observado (sin enviar)', 'convoca-publisher' ); ?> (<?php echo (int) $datos['statuses']['observado']; ?>)</option>
					</select>

					<button type="submit" class="button"><?php echo esc_html__( 'Filtrar', 'convoca-publisher' ); ?></button>
					<?php if ( '' !== $red || '' !== $cuenta || '' !== $estado ) : ?>
						<a class="button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=convoca-publisher-log' ) ); ?>"><?php echo esc_html__( 'Quitar filtros', 'convoca-publisher' ); ?></a>
					<?php endif; ?>
				</form>

				<p class="cp-filters__count">
					<?php
					// Las cifras se calculan aparte y se castean en la llamada: la
					// comprobación de escapado de Plugin Check mira el argumento.
					$primera_fila = ( ( $paginado['page'] - 1 ) * 25 ) + 1;
					$ultima_fila  = ( ( $paginado['page'] - 1 ) * 25 ) + count( $paginado['entries'] );
					printf(
						/* translators: 1: primera fila que se ve, 2: última, 3: total, 4: página, 5: páginas. */
						esc_html__( 'Mostrando %1$d-%2$d de %3$d (página %4$d de %5$d).', 'convoca-publisher' ),
						(int) ( count( $paginado['entries'] ) > 0 ? $primera_fila : 0 ),
						(int) $ultima_fila,
						(int) $datos['total'],
						(int) $paginado['page'],
						(int) $paginado['pages']
					);
					?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cp-log__form" onsubmit="return confirm('<?php echo esc_js( __( '¿Borrar todo el historial?', 'convoca-publisher' ) ); ?>');">
						<input type="hidden" name="action" value="convoca_publisher_delete_log">
						<?php wp_nonce_field( 'convoca_publisher_delete_log' ); ?>
						<button type="submit" class="button"><?php echo esc_html__( 'Limpiar historial', 'convoca-publisher' ); ?></button>
					</form>
				</p>

				<?php if ( array() === $vista ) : ?>
					<p><?php echo esc_html__( 'Con esos filtros no hay nada.', 'convoca-publisher' ); ?></p>
				<?php else : ?>
					<div class="cp-log__scroll">
						<?php foreach ( $paginado['entries'] as $log ) : ?>
							<?php
							$log_estado = Admin\Log_View::status( $log );
							$log_clase  = 'ok' === $log_estado ? 'cp-status--ok' : ( 'observado' === $log_estado ? 'cp-status--warn' : 'cp-status--fail' );
							$log_texto  = 'ok' === $log_estado
								? __( 'Salió', 'convoca-publisher' )
								: ( 'observado' === $log_estado ? __( 'Observado', 'convoca-publisher' ) : __( 'Falló', 'convoca-publisher' ) );
							$log_motivo = trim( (string) ( $log['response'] ?? '' ) );
							?>
							<div class="cp-log__row">
								<span class="cp-status <?php echo esc_attr( $log_clase ); ?>">
									<?php echo esc_html( $log_texto ); ?>
								</span>
								<span class="cp-log__time"><?php echo isset( $log['time'] ) ? esc_html( Admin\Log_View::fecha_legible( (string) $log['time'] ) ) : ''; ?></span>
								<span class="cp-log__channel"><?php echo esc_html( Admin\Log_View::label( (string) ( $log['channel'] ?? '' ), $redes, $nombres, $nombres_red ) ); ?></span>
								<span class="cp-log__title"><?php echo isset( $log['title'] ) ? esc_html( (string) $log['title'] ) : ''; ?></span>
								<?php if ( '' !== $log_motivo ) : ?>
									<span class="cp-log__response"><?php echo esc_html( $log_motivo ); ?></span>
								<?php endif; ?>
								<?php if ( ! empty( $log['test'] ) ) : ?>
									<span class="cp-log__test"><?php echo esc_html__( 'prueba', 'convoca-publisher' ); ?></span>
								<?php endif; ?>
								<span class="cp-log__id"><?php echo esc_html__( 'Entrada', 'convoca-publisher' ) . ' #' . (int) ( $log['post_id'] ?? 0 ); ?></span>
								<?php if ( Admin\Log_View::retryable( $log ) ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cp-log__form">
										<input type="hidden" name="action" value="convoca_publisher_retry_log">
										<input type="hidden" name="post" value="<?php echo (int) $log['post_id']; ?>">
										<input type="hidden" name="channel" value="<?php echo esc_attr( (string) $log['channel'] ); ?>">
										<?php wp_nonce_field( 'convoca_publisher_retry_log_' . (int) $log['post_id'] . '_' . (string) $log['channel'] ); ?>
										<button type="submit" class="cp-log__retry button-link"><?php echo esc_html__( 'Reintentar', 'convoca-publisher' ); ?></button>
									</form>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>

					<?php if ( $paginado['pages'] > 1 ) : ?>
						<p class="cp-paginacion">
							<?php
							// Los filtros se conservan al cambiar de página: perderlos al paginar es
							// de las cosas que más molesta.
							$enlace = static function ( int $destino ) use ( $red, $cuenta, $estado ): string {
								return add_query_arg(
									array_filter(
										array(
											'page'      => 'convoca-publisher-log',
											'cp-red'    => $red,
											'cp-cuenta' => $cuenta,
											'cp-estado' => $estado,
											'cp-pagina' => $destino,
										)
									),
									admin_url( 'admin.php' )
								);
							};
	?>
							<?php if ( $paginado['page'] > 1 ) : ?>
								<a class="button" href="<?php echo esc_url( $enlace( $paginado['page'] - 1 ) ); ?>">&laquo; <?php echo esc_html__( 'Anterior', 'convoca-publisher' ); ?></a>
							<?php endif; ?>
							<span class="cp-paginacion__actual">
								<?php
								printf(
								/* translators: 1: página actual, 2: total de páginas. */
									esc_html__( 'Página %1$d de %2$d', 'convoca-publisher' ),
									(int) $paginado['page'],
									(int) $paginado['pages']
								);
								?>
							</span>
							<?php if ( $paginado['page'] < $paginado['pages'] ) : ?>
								<a class="button" href="<?php echo esc_url( $enlace( $paginado['page'] + 1 ) ); ?>"><?php echo esc_html__( 'Siguiente', 'convoca-publisher' ); ?> &raquo;</a>
							<?php endif; ?>
						</p>
					<?php endif; ?>
				<?php endif; ?>
			<?php endif; ?>

			<?php
			if ( class_exists( Retry::class ) ) :
				$stats = Retry::get_queue_stats();
				if ( $stats['pending'] > 0 || $stats['failed'] > 0 ) :
					?>
				<div class="cp-section">
					<h2><?php echo esc_html__( 'Cola de reintentos', 'convoca-publisher' ); ?></h2>
					<p><?php echo esc_html__( 'Pendientes: ', 'convoca-publisher' ) . intval( $stats['pending'] ); ?> |
					<?php echo esc_html__( 'Fallidos: ', 'convoca-publisher' ) . intval( $stats['failed'] ); ?> ·
					<a href="<?php echo esc_url( Vista_Canales::tab_url( 'queue' ) ); ?>"><?php echo esc_html__( 'Ir a la cola', 'convoca-publisher' ); ?></a></p>
				</div>
					<?php
			endif;
endif;
			?>
		</div>
		<?php
	}


	public static function moderacion(): void {
		/**
		 * Filas de la cola de revisión.
		 *
		 * @var array<int, object{id: int|string, post_id: int|string, channel: string, created_at?: string}> $items
		 */
		$items = Retry::get_review_items();

		// Por usuario: con un transient global, dos personas que moderan a la vez se pisaban el
		// aviso y una leía el resultado de la acción de la otra (publisher#45).
		$notice = get_transient( 'convoca_publisher_review_notice_' . get_current_user_id() );
		if ( false !== $notice ) {
			delete_transient( 'convoca_publisher_review_notice_' . get_current_user_id() );

			// El transient puede no ser un array (lo escribió otra versión, o quedó corrupto): indexarlo
			// a ciegas daba aviso de PHP y un aviso sin sentido. Y el mensaje puede traer el token del
			// canal dentro, así que sale redactado (publisher#109).
			$notice  = is_array( $notice ) ? $notice : array();
			$class   = ! empty( $notice['success'] ) ? 'notice-success' : 'notice-error';
			$icon    = ! empty( $notice['success'] ) ? '✅' : '❌';
			$message = Respuestas::mensaje( $notice['message'] ?? $notice['error'] ?? '', '' );

			if ( '' !== $message ) {
				echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $icon ) . ' ' . esc_html( $message ) . '</p></div>';
			}
		}
		/**
		 * Propuestas pendientes.
		 *
		 * @var array<int, object{id: int|string, post_id: int|string, channel: string, payload?: string}> $propuestas
		 */
		$propuestas = Retry::get_proposals();

		// Se pagina de 20 en 20: con muchas propuestas, pintar todas disparaba una tarjeta
		// completa por cada una en una sola pantalla (H-128).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo se lee para paginar.
		$pagina_propuestas  = isset( $_GET['cp-pagina'] ) ? max( 1, (int) $_GET['cp-pagina'] ) : 1;
		$por_pagina         = 20;
		$total_propuestas   = count( $propuestas );
		$paginas_propuestas = max( 1, (int) ceil( $total_propuestas / $por_pagina ) );
		$pagina_propuestas  = min( $pagina_propuestas, $paginas_propuestas );
		$visibles           = array_slice( $propuestas, ( $pagina_propuestas - 1 ) * $por_pagina, $por_pagina );
		?>
		<div class="cp-section">
			<h2><?php echo esc_html__( 'Propuestas de publicación', 'convoca-publisher' ); ?></h2>
			<p class="description"><?php echo esc_html__( 'Publicar una entrada no envía nada: crea una propuesta por cuenta. Revisa el texto y la imagen; aprobar es el envío.', 'convoca-publisher' ); ?></p>
			<?php if ( array() === $propuestas ) : ?>
				<p><?php echo esc_html__( 'No hay propuestas pendientes.', 'convoca-publisher' ); ?></p>
			<?php else : ?>
				<?php
				// Una consulta para los títulos de todas las propuestas, no una por tarjeta
				// (publisher#105).
				_prime_post_caches( array_map( 'intval', wp_list_pluck( (array) $visibles, 'post_id' ) ), false, false );

				foreach ( $visibles as $propuesta ) :
					?>
					<?php self::render_proposal( $propuesta ); ?>
				<?php endforeach; ?>
				<?php if ( $paginas_propuestas > 1 ) : ?>
					<p class="cp-paginacion">
						<?php
						$convoca_enlace_propuesta = static function ( int $destino ): string {
							return add_query_arg(
								array(
									'page'      => 'convoca-publisher',
									'tab'       => 'moderation',
									'cp-pagina' => $destino,
								),
								admin_url( 'admin.php' )
							);
						};
	?>
						<?php if ( $pagina_propuestas > 1 ) : ?>
							<a class="button" href="<?php echo esc_url( $convoca_enlace_propuesta( $pagina_propuestas - 1 ) ); ?>">&laquo; <?php echo esc_html__( 'Anterior', 'convoca-publisher' ); ?></a>
						<?php endif; ?>
						<span><?php echo esc_html( sprintf( __( 'Página %1$d de %2$d', 'convoca-publisher' ), $pagina_propuestas, $paginas_propuestas ) ); ?></span>
						<?php if ( $pagina_propuestas < $paginas_propuestas ) : ?>
							<a class="button" href="<?php echo esc_url( $convoca_enlace_propuesta( $pagina_propuestas + 1 ) ); ?>"><?php echo esc_html__( 'Siguiente', 'convoca-publisher' ); ?> &raquo;</a>
						<?php endif; ?>
					</p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<div class="cp-section">
			<h2><?php echo esc_html__( 'Cola de revisión (registros anteriores)', 'convoca-publisher' ); ?></h2>
			<p class="description"><?php echo esc_html__( 'Filas que dejó la cola de revisión de versiones anteriores del plugin. Se publican o se descartan igual que las propuestas de arriba.', 'convoca-publisher' ); ?></p>
			<?php if ( empty( $items ) ) : ?>
				<p><?php echo esc_html__( 'No hay publicaciones pendientes de revisión.', 'convoca-publisher' ); ?></p>
			<?php else : ?>
				<table class="wp-list-table widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php echo esc_html__( 'Entrada', 'convoca-publisher' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'Canal', 'convoca-publisher' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'Fecha', 'convoca-publisher' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'Acciones', 'convoca-publisher' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php
					foreach ( $items as $item ) :
						$review_id = (int) $item->id;
						$post      = get_post( (int) $item->post_id );
						// Aprobar y rechazar van por POST: son acciones con efecto y no deben
						// dispararse desde un GET (auditoría 2026-12, publisher#96).
						?>
						<tr>
							<td>
								<?php
								// Puede no haber enlace de edición: `get_edit_post_link()` devuelve null para
								// una entrada borrada y `esc_url( null )` deja un `PHP Deprecated` en el registro.
								$convoca_enlace = $post ? get_edit_post_link( (int) $item->post_id ) : '';
								if ( $post && $convoca_enlace ) :
									?>
									<a href="<?php echo esc_url( $convoca_enlace ); ?>"><?php echo esc_html( $post->post_title ); ?></a>
								<?php elseif ( $post ) : ?>
									<?php echo esc_html( $post->post_title ); ?>
								<?php else : ?>
									<?php echo esc_html__( '(entrada eliminada)', 'convoca-publisher' ) . ' #' . intval( $item->post_id ); ?>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( Admin\Log_View::etiqueta_cuenta( (string) $item->channel ) ); ?></td>
							<td><?php echo esc_html( Admin\Log_View::fecha_legible( (string) ( $item->created_at ?? '' ) ) ); ?></td>
							<td>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cp-acciones">
									<input type="hidden" name="action" value="convoca_publisher_approve_review">
									<input type="hidden" name="id" value="<?php echo (int) $review_id; ?>">
									<?php wp_nonce_field( 'convoca_publisher_review_' . (int) $review_id ); ?>
									<button type="submit" class="button button-primary"><?php echo esc_html__( 'Publicar ahora', 'convoca-publisher' ); ?></button>
								</form>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cp-acciones">
									<input type="hidden" name="action" value="convoca_publisher_reject_review">
									<input type="hidden" name="id" value="<?php echo (int) $review_id; ?>">
									<?php wp_nonce_field( 'convoca_publisher_review_' . (int) $review_id ); ?>
									<button type="submit" class="button"><?php echo esc_html__( 'Descartar', 'convoca-publisher' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Tarjeta de una propuesta.
	 *
	 * @param object{id: int|string, post_id: int|string, channel: string, payload?: string} $propuesta Fila.
	 */
	private static function render_proposal( object $propuesta ): void {
			$propuesta_id     = (int) $propuesta->id;
			$propuesta_post   = get_post( (int) $propuesta->post_id );
			$propuesta_cuenta = convoca_publisher()->get_channel( (string) $propuesta->channel );
			// Sin HEAD por propuesta al abrir el listado: la comprobación de la URL de la imagen
			// se queda para la aprobación (H-128).
			$propuesta_check = Preflight::validate( (int) $propuesta->post_id, (string) $propuesta->channel, false );
			// Aprobar y descartar, por POST (publisher#96).
		?>
			<div class="cp-section cp-propuesta" data-cp-propuesta="<?php echo (int) $propuesta_id; ?>">
				<p>
					<strong><?php echo $propuesta_post ? esc_html( $propuesta_post->post_title ) : esc_html__( '(entrada eliminada)', 'convoca-publisher' ); ?></strong>
					— <?php echo esc_html( $propuesta_cuenta ? $propuesta_cuenta->get_name() : Admin\Log_View::etiqueta_cuenta( (string) $propuesta->channel ) ); ?>
				</p>
				<?php if ( $propuesta_check['image']['url'] ) : ?>
					<p><img class="cp-propuesta__img" src="<?php echo esc_url( $propuesta_check['image']['url'] ); ?>" alt="<?php echo esc_attr( $propuesta_post ? $propuesta_post->post_title : __( 'Imagen destacada de la entrada', 'convoca-publisher' ) ); ?>" /></p>
					<p class="description"><?php echo esc_html( sprintf( '%d × %d px · %s', (int) $propuesta_check['image']['width'], (int) $propuesta_check['image']['height'], (string) $propuesta_check['image']['mime'] ) ); ?></p>
				<?php else : ?>
					<p class="description"><?php echo esc_html__( 'Sin imagen destacada.', 'convoca-publisher' ); ?></p>
				<?php endif; ?>
				<pre class="cp-propuesta__texto"><?php echo esc_html( (string) ( $propuesta->payload ?? '' ) ); ?></pre>
				<p class="description"><?php echo esc_html( sprintf( '%d / %d caracteres', (int) $propuesta_check['chars'], (int) $propuesta_check['limit'] ) ); ?></p>
				<?php foreach ( $propuesta_check['blockers'] as $bloqueo ) : ?>
					<p class="cp-status cp-status--fail">⛔ <?php echo esc_html( $bloqueo ); ?></p>
				<?php endforeach; ?>
				<?php foreach ( $propuesta_check['warnings'] as $aviso ) : ?>
					<p class="cp-status">⚠️ <?php echo esc_html( $aviso ); ?></p>
				<?php endforeach; ?>
				<p>
					<?php if ( $propuesta_check['ok'] ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cp-acciones">
							<input type="hidden" name="action" value="convoca_publisher_approve_review">
							<input type="hidden" name="id" value="<?php echo (int) $propuesta_id; ?>">
							<?php wp_nonce_field( 'convoca_publisher_review_' . (int) $propuesta_id ); ?>
							<button type="submit" class="button button-primary"><?php echo esc_html__( 'Publicar ahora', 'convoca-publisher' ); ?></button>
						</form>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cp-acciones">
					<input type="hidden" name="action" value="convoca_publisher_reject_review">
					<input type="hidden" name="id" value="<?php echo (int) $propuesta_id; ?>">
					<?php wp_nonce_field( 'convoca_publisher_review_' . (int) $propuesta_id ); ?>
					<button type="submit" class="button"><?php echo esc_html__( 'Descartar', 'convoca-publisher' ); ?></button>
				</form>
				</p>
			</div>
		<?php
	}
}
