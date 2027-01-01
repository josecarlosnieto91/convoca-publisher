<?php
/**
 * Las pantallas de canales: la pestaña, la ficha de una cuenta y su estado.
 *
 * Es el grupo más acoplado de `Admin` (577 líneas) y aun así no llama a nada de fuera de él.
 * Los métodos públicos conservan su delegado en `Admin` porque las pruebas los usan.
 *
 * @package ConvocaPublisher
 */

namespace ConvocaPublisher;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Canales.
 */
final class Vista_Canales {
	public static function render_channels_tab(): void {
		$networks     = Plugin::networks();
		$accounts     = convoca_publisher()->get_channels();
		$con_licencia = Plugin::tiene_licencia_publisher();

		self::imprimir_aviso_canales();

		$verify_result = get_transient( 'convoca_publisher_verify_result_' . get_current_user_id() );

		if ( false !== $verify_result ) {
			delete_transient( 'convoca_publisher_verify_result_' . get_current_user_id() );
			?>
			<div class="notice <?php echo ! empty( $verify_result['success'] ) ? 'notice-success' : 'notice-error'; ?> is-dismissible">
				<p><?php echo esc_html( ( ! empty( $verify_result['success'] ) ? '✅ ' : '❌ ' ) . Respuestas::mensaje( $verify_result['message'] ?? '', '' ) ); ?></p>
			</div>
			<?php
		}

		if ( empty( $networks ) ) {
			?>
			<div class="cp-notice cp-notice--warn">
				<p><?php echo esc_html__( 'No se ha cargado ninguna red. Es un fallo del plugin, no de tu configuración: revisa que la carpeta includes/channels esté completa.', 'convoca-publisher' ); ?></p>
			</div>
			<?php

			return;
		}

		if ( empty( $accounts ) ) {
			$primera = isset( $networks['facebook'] ) ? 'facebook' : (string) array_key_first( $networks );
			?>
			<div class="cp-notice">
				<h2><?php echo esc_html__( 'Por dónde empezar', 'convoca-publisher' ); ?></h2>
				<p><?php echo esc_html__( 'Todavía no hay ninguna cuenta configurada: mientras no la haya, el plugin no publica en ninguna red. El orden que menos guerra da:', 'convoca-publisher' ); ?></p>
				<ol class="cp-steps">
					<li>
						<strong><?php echo esc_html__( 'Facebook / Instagram', 'convoca-publisher' ); ?></strong> —
						<?php echo esc_html__( 'la página de Facebook del sitio y, si la usas, su cuenta de Instagram.', 'convoca-publisher' ); ?>
					</li>
					<li>
						<strong><?php echo esc_html__( 'Twitter / X', 'convoca-publisher' ); ?></strong> —
						<?php echo esc_html__( 'la cuenta de X del sitio.', 'convoca-publisher' ); ?>
					</li>
					<li>
						<strong><?php echo esc_html__( 'LinkedIn', 'convoca-publisher' ); ?></strong> —
						<?php echo esc_html__( 'la página de LinkedIn de la entidad.', 'convoca-publisher' ); ?>
					</li>
					<li>
						<strong><?php echo esc_html__( 'El resto', 'convoca-publisher' ); ?></strong> —
						<?php
						echo esc_html(
							$con_licencia
								? __( 'Telegram, Mastodon, TikTok y Google My Business.', 'convoca-publisher' )
								: __( 'Telegram, Mastodon, TikTok y Google My Business van con la licencia PRO del Publisher: con ella se activan solas.', 'convoca-publisher' )
						);
						?>
					</li>
				</ol>
				<?php if ( '' !== $primera ) : ?>
					<p><a class="button button-primary" href="
					<?php
					echo esc_url(
						self::tab_url(
							'channels',
							array(
								'canal' => $primera,
								'nueva' => 1,
							)
						)
					);
					?>
											"><?php echo esc_html__( 'Empezar por Facebook / Instagram', 'convoca-publisher' ); ?></a></p>
				<?php endif; ?>
			</div>
			<?php
		}

		?>
		<p class="description">
			<?php echo esc_html__( 'Una cuenta es una cuenta: puedes tener varias de la misma red (la página y el grupo de Facebook, dos canales de Telegram) cada una con sus credenciales y su plantilla.', 'convoca-publisher' ); ?>
		</p>

		<?php foreach ( $networks as $network_id => $network ) : ?>
			<?php
			$own  = array_values(
				array_filter(
					$accounts,
					static fn( object $account ): bool => $account instanceof Channel_Profile && $account->get_channel_id() === $network_id
				)
			);
			$free = Profile_Store::LIMIT_PER_NETWORK - count( $own );
			// Las redes PRO no se ofrecen sin licencia: ni tarjeta con «Añadir cuenta» ni alta
			// que acabe en una cuenta que el plugin no ve (publisher#134).
			$bloqueada = ! $con_licencia && in_array( (string) $network_id, Plugin::REDES_PRO, true );
			?>
			<div class="cp-section">
				<div class="cp-card__head">
					<h2><?php echo Icons::svg( (string) $network_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG propio. ?><?php echo esc_html( $network->get_name() ); ?></h2>
					<?php if ( $bloqueada ) : ?>
						<?php
						// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- marcado propio, ya escapado.
						echo self::status_badge(
							array(
								'key'   => 'pro',
								'class' => 'cp-status--off',
								'icon'  => '🔒',
								'label' => __( 'Licencia PRO', 'convoca-publisher' ),
							)
						);
						// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
						?>
					<?php elseif ( empty( $own ) ) : ?>
						<?php
						// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- marcado propio, ya escapado.
						echo self::status_badge(
							array(
								'key'   => 'sin-cuenta',
								'class' => 'cp-status--off',
								'icon'  => '➖',
								'label' => __( 'Sin cuenta', 'convoca-publisher' ),
							)
						);
						// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
						?>
					<?php else : ?>
						<span class="cp-status cp-status--ok">
							<?php
							printf(
								/* translators: %d: número de cuentas de esa red */
								esc_html( _n( '%d cuenta', '%d cuentas', count( $own ), 'convoca-publisher' ) ),
								(int) count( $own )
							);
							?>
						</span>
					<?php endif; ?>
				</div>

				<?php if ( $bloqueada ) : ?>
					<p class="description"><?php echo esc_html__( 'Esta red va con la licencia PRO del Publisher. Sin ella no se pueden añadir cuentas de esta red ni publicar en ella.', 'convoca-publisher' ); ?></p>
				<?php elseif ( empty( $own ) ) : ?>
					<p class="description"><?php echo esc_html__( 'Esta red no publica todavía: no tiene ninguna cuenta configurada.', 'convoca-publisher' ); ?></p>
					<?php if ( '' !== self::token_help( (string) $network_id ) ) : ?>
						<p class="description"><?php echo self::token_help( (string) $network_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- marcado propio, ya escapado en token_help(). ?></p>
					<?php endif; ?>
				<?php else : ?>
					<table class="wp-list-table widefat striped">
						<thead>
							<tr>
								<th scope="col"><?php echo esc_html__( 'Cuenta', 'convoca-publisher' ); ?></th>
								<th scope="col"><?php echo esc_html__( 'Estado', 'convoca-publisher' ); ?></th>
								<th scope="col"><?php echo esc_html__( 'Acciones', 'convoca-publisher' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $own as $account ) : ?>
								<tr>
									<td>
										<strong><?php echo esc_html( $account->get_name() ); ?></strong>
										<div class="description"><?php echo esc_html( $account->get_id() ); ?></div>
									</td>
									<td>
										<?php echo self::status_badge( self::channel_status( $account ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- marcado propio, ya escapado. ?>
									</td>
									<td>
										<a class="button" href="<?php echo esc_url( self::tab_url( 'channels', array( 'canal' => $account->get_id() ) ) ); ?>">
											<?php echo esc_html__( 'Configurar', 'convoca-publisher' ); ?>
										</a>
										<?php echo self::verify_button( $account ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- marcado propio, ya escapado. ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>

				<?php if ( $bloqueada ) : ?>
					<?php // Sin licencia PRO no se ofrece el alta: acabaría en una cuenta que Canales no ve. ?>
				<?php elseif ( $free > 0 ) : ?>
					<p>
						<a class="button" href="
						<?php
						echo esc_url(
							self::tab_url(
								'channels',
								array(
									'canal' => $network_id,
									'nueva' => 1,
								)
							)
						);
						?>
												">
							<?php echo esc_html__( 'Añadir cuenta', 'convoca-publisher' ); ?>
						</a>
					</p>
				<?php else : ?>
					<p class="description">
						<?php
						printf(
							/* translators: %d: límite de cuentas por red */
							esc_html__( 'Límite alcanzado: %d cuentas por red. Borra una para añadir otra.', 'convoca-publisher' ),
							(int) Profile_Store::LIMIT_PER_NETWORK
						);
						?>
					</p>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
		<?php
	}

	/**
	 * Pantalla de un canal: estado, campos, verificación, plantilla y su guía, todo
	 * junto. Es el sitio único de un canal: no hay que ir a otra pestaña a buscar nada.
	 */
	public static function render_channel_screen( \ConvocaPublisher\Channels\ChannelInterface $channel ): void {
		$account      = $channel instanceof Channel_Profile ? $channel : null;
		$networks     = Plugin::networks();
		$network_id   = $account ? $account->get_channel_id() : $channel->get_id();
		$network      = $networks[ $network_id ] ?? $channel;
		$fields       = $network->get_settings_fields();
		$template_key = 'convoca_publisher_' . $network_id . '_template';
		$settings     = $account ? $account->get_settings() : array();
		$status       = $account ? self::channel_status( $account ) : array();
		// Solo se usa como booleano: no se lee el valor, así que no hay nada que sanear (publisher#88).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo indica «se ha guardado» para el aviso; no ejecuta nada.
		$guardado    = isset( $_GET['guardado'] );
		$new_account = ! $account;

		// Aviso de un solo uso (alta fallida, cuenta borrada, red PRO…). Si el alta no pasó la
		// validación, trae los valores escritos y los errores para no perder lo tecleado (#141).
		$aviso   = self::tomar_aviso_canales();
		$valores = (array) ( $aviso['valores'] ?? array() );

		// Resultado de «Verificar conexión» en la propia ficha: la redirección trae
		// `convoca_publisher_verified` y el resultado está en el transient (publisher#142).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo decide si se pinta el resultado de la verificación que acaba de hacer admin-post.
		$verificado    = isset( $_GET['convoca_publisher_verified'] );
		$verify_result = $verificado ? get_transient( 'convoca_publisher_verify_result_' . get_current_user_id() ) : false;

		$nombre       = $account
			? $account->get_name()
			: $network->get_name();
		$nombre_campo = isset( $valores['cuenta_nombre'] ) ? (string) $valores['cuenta_nombre'] : ( $account ? $account->get_name() : '' );
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php echo Icons::svg( (string) $network_id, 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG propio. ?><?php echo esc_html( $nombre ); ?></h1>
			<?php if ( $account ) : ?>
				<?php echo self::status_badge( self::channel_status( $account ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- marcado propio, ya escapado. ?>
			<?php endif; ?>

			<p>
				<a href="<?php echo esc_url( self::tab_url( 'channels' ) ); ?>">&larr; <?php echo esc_html__( 'Todos los canales', 'convoca-publisher' ); ?></a>
			</p>

			<?php self::imprimir_aviso( $aviso ); ?>

			<?php if ( false !== $verify_result && is_array( $verify_result ) ) : ?>
				<?php
				delete_transient( 'convoca_publisher_verify_result_' . get_current_user_id() );

				$verificado_ok  = ! empty( $verify_result['success'] );
				$verificado_msg = Respuestas::mensaje( (string) ( $verify_result['message'] ?? '' ), '' );
				$verificado_txt = $verificado_ok
					? sprintf(
						/* translators: 1: mensaje de la red, 2: fecha y hora de la verificación. */
						__( 'Conexión correcta: %1$s (verificada el %2$s).', 'convoca-publisher' ),
						'' !== $verificado_msg ? $verificado_msg : __( 'la red ha confirmado la credencial', 'convoca-publisher' ),
						(string) wp_date( 'd/m/Y H:i' )
					)
					: sprintf(
						/* translators: %s: motivo del fallo. */
						__( 'La verificación falló: %s', 'convoca-publisher' ),
						'' !== $verificado_msg ? $verificado_msg : __( 'la red no ha explicado el motivo.', 'convoca-publisher' )
					);
				?>
				<div class="notice <?php echo $verificado_ok ? 'notice-success' : 'notice-error'; ?> is-dismissible">
					<p><?php echo esc_html( ( $verificado_ok ? '✅ ' : '❌ ' ) . $verificado_txt ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( $guardado ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Cuenta guardada.', 'convoca-publisher' ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! $account || ! $account->is_available() ) : ?>
				<div class="cp-notice cp-notice--warn">
					<p><?php echo esc_html__( 'Mientras falten datos, esta cuenta no publicará nada. Rellénalos, guarda y usa «Verificar conexión».', 'convoca-publisher' ); ?></p>
					<?php if ( '' !== self::token_help( (string) $network_id ) ) : ?>
						<p><?php echo self::token_help( (string) $network_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- marcado propio, ya escapado en token_help(). ?></p>
					<?php endif; ?>
				</div>
			<?php elseif ( ! empty( $status['detail'] ) ) : ?>
				<div class="cp-notice cp-notice--warn">
					<p><?php echo esc_html( $status['detail'] ); ?></p>
				</div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="convoca_publisher_save_account" />
				<input type="hidden" name="red" value="<?php echo esc_attr( $network_id ); ?>" />
				<input type="hidden" name="cuenta" value="<?php echo esc_attr( $account ? $account->get_id() : '' ); ?>" />
				<?php wp_nonce_field( 'convoca_publisher_save_account' ); ?>

				<div class="cp-section">
					<h2><?php echo esc_html__( 'Esta cuenta', 'convoca-publisher' ); ?></h2>
					<div class="cp-field">
						<label for="cuenta_nombre"><?php echo esc_html__( 'Nombre', 'convoca-publisher' ); ?></label>
						<input type="text" id="cuenta_nombre" name="cuenta_nombre" value="<?php echo esc_attr( $nombre_campo ); ?>" class="cp-input regular-text" placeholder="<?php echo esc_attr__( 'Por ejemplo: «Telegram — Cuenta principal»', 'convoca-publisher' ); ?>" />
						<p class="description"><?php echo esc_html__( 'Con qué nombre la reconoces. Por ejemplo: «Telegram — Cuenta principal», «Facebook — Grupo».', 'convoca-publisher' ); ?></p>
					</div>

					<?php if ( $account ) : ?>
						<p class="description">
							<?php
							printf(
								/* translators: %s: identificador de la cuenta */
								esc_html__( 'Identificador: %s (es el que usan la cola y el historial).', 'convoca-publisher' ),
								esc_html( $account->get_id() )
							);
							?>
						</p>
					<?php endif; ?>
				</div>

				<div class="cp-section">
					<h2><?php echo esc_html__( 'Credenciales y datos', 'convoca-publisher' ); ?></h2>
					<?php if ( empty( $fields ) ) : ?>
						<p><?php echo esc_html__( 'Esta red no necesita configuración.', 'convoca-publisher' ); ?></p>
					<?php endif; ?>

					<?php foreach ( $fields as $key => $field ) : ?>
						<?php if ( $key === $template_key ) : ?>
							<?php continue; ?>
						<?php endif; ?>

						<?php
						$type  = 'password' === $field['type'] ? 'password' : 'text';
						$value = (string) ( $settings[ $key ] ?? '' );
						// Un token no se pinta en el HTML: quedaba en la caché del navegador, en una
						// extensión o en una captura. El campo sale vacío y, si ya hay valor, se
						// avisa de que se conserva al guardar sin escribirlo (publisher#41 y #77).
						//
						// Si el formulario viene de un alta que no pasó la validación, se devuelve
						// lo que se escribió (también el token: lo acaba de teclear la persona en
						// esta misma pantalla) para no perderlo (publisher#141).
						$secreto  = 'password' === $type;
						$venia    = isset( $valores[ $key ] );
						$mostrado = $venia ? (string) $valores[ $key ] : ( $secreto ? '' : $value );
						$pista    = $secreto && ! $venia && '' !== $value ? __( 'Guardado. Déjalo en blanco para no cambiarlo.', 'convoca-publisher' ) : '';
						?>
						<div class="cp-field">
							<label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field['title'] ); ?></label>

							<input
								type="<?php echo esc_attr( $type ); ?>"
								id="<?php echo esc_attr( $key ); ?>"
								name="<?php echo esc_attr( $key ); ?>"
								value="<?php echo esc_attr( $mostrado ); ?>"
								class="cp-input regular-text"
								<?php if ( '' !== $pista ) : ?>
									placeholder="<?php echo esc_attr( $pista ); ?>"
								<?php endif; ?>
							/>

							<?php if ( 'password' === $type ) : ?>
								<button
									type="button"
									class="button-link"
									data-cp-toggle="#<?php echo esc_attr( $key ); ?>"
									data-cp-show="<?php echo esc_attr__( 'Mostrar', 'convoca-publisher' ); ?>"
									data-cp-hide="<?php echo esc_attr__( 'Ocultar', 'convoca-publisher' ); ?>"
									aria-pressed="false"
								><?php echo esc_html__( 'Mostrar', 'convoca-publisher' ); ?></button>
							<?php endif; ?>

							<?php if ( ! empty( $field['description'] ) ) : ?>
								<p class="description"><?php echo esc_html( $field['description'] ); ?></p>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>

				<?php /* Solo en la pantalla de una cuenta: en la del canal no hay plantilla propia que enseñar (la de la red se edita en la pestaña Plantillas) y salía un campo vacío que parecía no hacer nada. */ ?>
				<?php if ( isset( $fields[ $template_key ] ) && $account ) : ?>
					<div class="cp-section">
						<h2><?php echo esc_html__( 'Plantilla de esta cuenta', 'convoca-publisher' ); ?></h2>
						<div class="cp-field">
							<label for="cuenta_plantilla"><?php echo esc_html__( 'Mensaje', 'convoca-publisher' ); ?></label>
							<textarea
								id="cuenta_plantilla"
								name="cuenta_plantilla"
								rows="3"
								class="cp-input cp-input--wide"
								placeholder="<?php echo esc_attr__( 'Usar la plantilla de la red', 'convoca-publisher' ); ?>"
							><?php echo esc_textarea( isset( $valores['cuenta_plantilla'] ) ? (string) $valores['cuenta_plantilla'] : $account->get_template() ); ?></textarea>
							<p class="description">
								<?php echo esc_html__( 'Déjalo vacío para usar la plantilla de la red (pestaña Plantillas). Variables: {title}, {excerpt}, {url}, {hashtags}, {date}, {author}.', 'convoca-publisher' ); ?>
							</p>
						</div>
					</div>
				<?php endif; ?>

				<?php submit_button( $new_account ? __( 'Crear cuenta', 'convoca-publisher' ) : __( 'Guardar cambios', 'convoca-publisher' ) ); ?>
			</form>

			<?php if ( $account ) : ?>
				<div class="cp-section">
					<h2><?php echo esc_html__( 'Verificar la conexión', 'convoca-publisher' ); ?></h2>
					<p><?php echo esc_html__( 'Pregunta a la red si la credencial de esta cuenta sigue sirviendo. No publica nada ni gasta cuota de envío.', 'convoca-publisher' ); ?></p>
					<p><?php echo self::verify_button( $account ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- marcado propio, ya escapado. ?></p>
				</div>
			<?php endif; ?>

			<div class="cp-section">
				<h2><?php echo esc_html__( 'Cómo conseguir estas credenciales', 'convoca-publisher' ); ?></h2>
				<p>
					<a href="<?php echo esc_url( self::tab_url( 'guide' ) . '#canal-' . $network_id ); ?>">
						<?php
						printf(
							/* translators: %s: nombre de la red social */
							esc_html__( 'Guía paso a paso de %s', 'convoca-publisher' ),
							esc_html( $network->get_name() )
						);
						?>
					</a>
				</p>
			</div>

			<?php if ( $account ) : ?>
				<div class="cp-section">
					<h2><?php echo esc_html__( 'Borrar esta cuenta', 'convoca-publisher' ); ?></h2>
					<p class="description"><?php echo esc_html__( 'Se borra su configuración. Las entradas ya publicadas y el historial se quedan como están.', 'convoca-publisher' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="convoca_publisher_delete_account" />
						<input type="hidden" name="cuenta" value="<?php echo esc_attr( $account->get_id() ); ?>" />
						<?php wp_nonce_field( 'convoca_publisher_delete_account' ); ?>
						<button
							type="submit"
							class="button button-link-delete"
							data-cp-confirm="<?php echo esc_attr__( '¿Borrar esta cuenta?', 'convoca-publisher' ); ?>"
						><?php echo esc_html__( 'Borrar cuenta', 'convoca-publisher' ); ?></button>
					</form>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Estado de un canal, tal y como se ve en su tarjeta y en su pantalla.
	 *
	 * ✅ Configurado · ❌ Falta token · ⚠️ Error al verificar · 🔑 Necesita reconexión.
	 * El resultado de la última verificación solo cuenta si la configuración no ha
	 * cambiado desde entonces: si el token es otro, el estado viejo no vale.
	 *
	 * @return array{key: string, class: string, icon: string, label: string, detail?: string}
	 */
	public static function channel_status( \ConvocaPublisher\Channels\ChannelInterface $channel ): array {
		$channel_id = $channel->get_id();

		if ( ! $channel->is_available() ) {
			return array(
				'key'   => 'missing',
				'class' => 'cp-status--off',
				'icon'  => '❌',
				'label' => __( 'Falta token', 'convoca-publisher' ),
			);
		}

		$estados = (array) get_option( 'convoca_publisher_verify_status', array() );
		$estado  = isset( $estados[ $channel_id ] ) ? (array) $estados[ $channel_id ] : array();

		if ( $estado && ( $estado['fingerprint'] ?? '' ) !== self::channel_fingerprint( $channel ) ) {
			$estado = array(); // La configuración cambió: el resultado anterior ya no dice nada.
		}

		if ( $estado && empty( $estado['success'] ) ) {
			$detalle    = (string) ( $estado['message'] ?? '' );
			$reconectar = self::looks_like_auth_error( $detalle );

			return array(
				'key'    => $reconectar ? 'reconnect' : 'error',
				'class'  => $reconectar ? 'cp-status--warn' : 'cp-status--fail',
				'icon'   => $reconectar ? '🔑' : '⚠️',
				'label'  => $reconectar
					? __( 'Necesita reconexión', 'convoca-publisher' )
					: __( 'Error al verificar', 'convoca-publisher' ),
				'detail' => $detalle,
			);
		}

		// Verificada, sí, pero ¿cuándo? Las redes con token que caduca solo (Facebook y
		// LinkedIn, 60 días) fallan un día sin que nadie haya tocado nada: con la fecha de la
		// última comprobación se avisa antes, en vez de enterarse por un envío perdido.
		$verificado_en = 0;

		if ( isset( $estado['time'] ) && is_string( $estado['time'] ) && '' !== $estado['time'] ) {
			$fecha         = new \DateTimeImmutable( $estado['time'], wp_timezone() );
			$verificado_en = $fecha->getTimestamp();
		}

		$red = $channel instanceof Channel_Profile ? $channel->get_channel_id() : $channel->get_id();

		if ( Credential_Health::needs_attention( $red, $verificado_en ) ) {
			$caducada = 'caducada' === Credential_Health::state( $red, $verificado_en );

			return array(
				'key'    => $caducada ? 'reconnect' : 'expiring',
				'class'  => 'cp-status--warn',
				'icon'   => $caducada ? '🔑' : '⏳',
				'label'  => $caducada
					? __( 'Puede haber caducado', 'convoca-publisher' )
					: __( 'Caduca pronto', 'convoca-publisher' ),
				'detail' => Credential_Health::message( $red, $verificado_en ),
			);
		}

		// Nunca comprobada (publisher#10): tener el token guardado no es que funcione. Antes caía en el
		// ✅ «Configurado» sin haber hecho ni una llamada, que es justo lo que no puede decir la pantalla.
		if ( 0 === $verificado_en ) {
			return array(
				'key'    => 'unverified',
				'class'  => 'cp-status--warn',
				'icon'   => '⚠️',
				'label'  => __( 'Sin comprobar', 'convoca-publisher' ),
				'detail' => Credential_Health::message( $red, 0 ),
			);
		}

		return array(
			'key'   => 'ok',
			'class' => 'cp-status--ok',
			'icon'  => '✅',
			'label' => __( 'Configurado', 'convoca-publisher' ),
		);
	}

	/**
	 * Saca el aviso de un solo uso de la pantalla de Canales y lo borra.
	 *
	 * @return array{message?: string, error?: bool, errores?: string[], valores?: array<string, string>}
	 */
	private static function tomar_aviso_canales(): array {
		$clave = 'convoca_publisher_channels_notice_' . get_current_user_id();
		$aviso = get_transient( $clave );

		if ( false === $aviso || ! is_array( $aviso ) ) {
			return array();
		}

		delete_transient( $clave );

		return $aviso;
	}

	/**
	 * Pinta el aviso de un solo uso de la pantalla de Canales (alta fallida, cuenta borrada,
	 * red PRO…). Devuelve el aviso para que quien llama pueda usar valores y errores.
	 *
	 * @param array{message?: string, error?: bool, errores?: string[]} $aviso Aviso ya sacado.
	 */
	public static function imprimir_aviso( array $aviso ): void {
		$mensaje = (string) ( $aviso['message'] ?? '' );
		$errores = (array) ( $aviso['errores'] ?? array() );

		if ( '' === $mensaje && array() === $errores ) {
			return;
		}

		$lista = '';

		foreach ( $errores as $error ) {
			$lista .= '<li>' . esc_html( (string) $error ) . '</li>';
		}

		printf(
			'<div class="notice %1$s is-dismissible"><p>%2$s</p>%3$s</div>',
			! empty( $aviso['error'] ) ? 'notice-error' : 'notice-success',
			esc_html( $mensaje ),
			'' === $lista ? '' : '<ul>' . $lista . '</ul>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cada elemento va escapado arriba.
		);
	}

	/**
	 * Aviso de un solo uso de la pantalla de Canales: lo saca y lo pinta.
	 */
	public static function imprimir_aviso_canales(): void {
		self::imprimir_aviso( self::tomar_aviso_canales() );
	}

	/**
	 * URL de una pestaña del panel (una sola forma de construirla en todo el plugin).
	 *
	 * @param array<string, mixed> $extra
	 */
	public static function tab_url( string $tab, array $extra = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => 'convoca-publisher',
					'tab'  => $tab,
				),
				$extra
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Dónde se consigue el token de una red.
	 *
	 * El aviso «Falta token» era un callejón sin salida: decía qué faltaba y no de dónde sacarlo (issue #8).
	 * Aquí va el sitio concreto donde se genera, sin describir interfaces que cambian: el nombre del panel y
	 * su dirección. Lo que se pega en el campo es lo que dé esa herramienta.
	 *
	 * @param string $network_id Identificador de la red (`facebook`, `telegram`, …).
	 * @return string Marcado **ya escapado** (se imprime sin volver a escaparlo), o cadena vacía.
	 */
	public static function token_help( string $network_id ): string {
		$paneles = array(
			'facebook'         => array( 'Meta for Developers', 'https://developers.facebook.com/apps/' ),
			'googlemybusiness' => array( 'Google Cloud Console', 'https://console.cloud.google.com/apis/credentials' ),
			'linkedin'         => array( 'LinkedIn Developer Portal', 'https://www.linkedin.com/developers/apps' ),
			'mastodon'         => array( 'los ajustes de tu propia instancia (Preferencias → Desarrollo)', '' ),
			'telegram'         => array( '@BotFather, en Telegram', 'https://t.me/BotFather' ),
			'tiktok'           => array( 'TikTok for Developers', 'https://developers.tiktok.com/' ),
			'twitter'          => array( 'X Developer Portal', 'https://developer.x.com/' ),
		);

		if ( ! isset( $paneles[ $network_id ] ) ) {
			return '';
		}

		list( $panel, $url ) = $paneles[ $network_id ];

		if ( '' === $url ) {
			return sprintf(
				/* translators: %s: nombre del sitio donde se genera el token. */
				esc_html__( 'El token se genera en %s.', 'convoca-publisher' ),
				esc_html( $panel )
			);
		}

		return sprintf(
			/* translators: 1: nombre del panel de desarrollador, 2: enlace a ese panel. */
			esc_html__( 'El token se genera en %1$s: %2$s', 'convoca-publisher' ),
			esc_html( $panel ),
			'<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $url ) . '</a>'
		);
	}

	/**
	 * Botón de «Verificar conexión» de un canal (llama a su API y guarda el resultado).
	 */
	public static function verify_button( \ConvocaPublisher\Channels\ChannelInterface $channel ): string {
		$url = wp_nonce_url(
			admin_url( 'admin-post.php?action=convoca_publisher_verify_channel&channel=' . $channel->get_id() ),
			'convoca_publisher_verify_channel'
		);

		return sprintf(
			'<a href="%1$s" class="button">%2$s %3$s</a>',
			esc_url( $url ),
			esc_html( '🔍' ),
			esc_html__( 'Verificar conexión', 'convoca-publisher' )
		);
	}

	/**
	 * Etiqueta de estado (marcado ya escapado: no volver a escaparla).
	 *
	 * @param array<string, mixed> $status
	 */
	public static function status_badge( array $status ): string {
		return sprintf(
			'<span class="cp-status %1$s">%2$s %3$s</span>',
			esc_attr( $status['class'] ),
			esc_html( $status['icon'] ),
			esc_html( $status['label'] )
		);
	}

	/**
	 * Huella de la configuración de un canal: sirve para saber si el resultado de una
	 * verificación sigue siendo válido.
	 */
	public static function channel_fingerprint( \ConvocaPublisher\Channels\ChannelInterface $channel ): string {
		if ( $channel instanceof Channel_Profile ) {
			return md5( (string) wp_json_encode( $channel->get_settings() ) );
		}

		$valores = array();

		foreach ( array_keys( $channel->get_settings_fields() ) as $key ) {
			$valores[ $key ] = (string) get_option( (string) $key, '' );
		}

		return md5( (string) wp_json_encode( $valores ) );
	}

	/**
	 * ¿El error suena a credencial caducada o sin permiso?
	 */
	public static function looks_like_auth_error( string $message ): bool {
		$agujas = array( 'token', '401', '403', 'expired', 'caduc', 'invalid', 'unauthorized', 'permission', 'forbidden', 'oauth' );

		foreach ( $agujas as $aguja ) {
			if ( false !== stripos( $message, $aguja ) ) {
				return true;
			}
		}

		return false;
	}
}
