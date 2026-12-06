<?php

/**
 * Convoca Publisher — una cuenta concreta de una red.
 *
 * @package    Convoca\Publisher
 *
 * @copyright  Copyright (C) 2026 Jose Carlos Nieto Ramos
 * @license    GPL-2.0-or-later
 */

namespace ConvocaPublisher;

defined( 'ABSPATH' ) || exit;

/**
 * Perfil: una cuenta de una red, con sus credenciales y su plantilla.
 *
 * Envuelve al canal de la red y **pone sus ajustes en su sitio mientras se le llama**:
 * antes de publicar o verificar, se interceptan las lecturas de esos ajustes
 * (`pre_option_*`) para que devuelvan los de esta cuenta, y al terminar se retiran.
 * Así los canales siguen leyendo sus opciones como siempre y no hay que tocar ninguno
 * de los siete.
 */
final class Channel_Profile implements Channels\ChannelInterface {

	/**
	 * Perfil de la cuenta tal y como lo devuelve el almacen.
	 *
	 * @var array<string, mixed>
	 */
	private array $profile;

	private Channels\ChannelInterface $channel;

	/**
	 * Envuelve un perfil de cuenta para presentarlo como canal.
	 *
	 * @param array<string, mixed> $profile Perfil tal y como lo devuelve el almacén.
	 */
	public function __construct( array $profile, Channels\ChannelInterface $channel ) {
		$this->profile = $profile;

		// Copia por cuenta: el canal de la red se comparte entre perfiles y no puede quedarse
		// con las credenciales del último que lo usó. Si el canal sabe recibir ajustes, se los
		// damos; los demás siguen leyéndolos por `pre_option_*`.
		$this->channel = clone $channel;

		if ( method_exists( $this->channel, 'set_settings' ) ) {
			$this->channel->set_settings( (array) ( $profile['settings'] ?? array() ) );
		}
	}

	/**
	 * Id del perfil (es el que usan la cola, el historial y el editor).
	 */
	public function get_id(): string {
		return (string) $this->profile['id'];
	}

	/**
	 * Nombre visible de la cuenta («Telegram — Cuenta principal»).
	 */
	public function get_name(): string {
		return (string) $this->profile['name'];
	}

	/**
	 * Red a la que pertenece («telegram», «facebook»…).
	 */
	public function get_channel_id(): string {
		return (string) $this->profile['channel'];
	}

	/**
	 * Plantilla propia de esta cuenta (vacío = usar la global).
	 */
	public function get_template(): string {
		return (string) ( $this->profile['template'] ?? '' );
	}

	/**
	 * Perfil completo que hay detras de esta cuenta.
	 *
	 * @return array<string, mixed>
	 */
	public function get_profile(): array {
		return $this->profile;
	}

	/**
	 * Credenciales de esta cuenta (para la pantalla de administración).
	 *
	 * @return array<string, string>
	 */
	public function get_settings(): array {
		return (array) ( $this->profile['settings'] ?? array() );
	}

	public function is_available(): bool {
		return (bool) $this->with_profile_settings( fn(): bool => $this->channel->is_available() );
	}

	public function publish( int $post_id, string $message, string $url, string $image_url = '' ): array {
		/**
		 * Resultado con la forma que declara el canal.
		 *
		 * @var array{success: bool, post_id?: string, error?: string, networks?: string, notice?: string} $resultado
		 */
		$resultado = (array) $this->with_profile_settings(
			fn(): array => $this->channel->publish( $post_id, $message, $url, $image_url )
		);
		return $resultado;
	}

	public function get_settings_fields(): array {
		return $this->channel->get_settings_fields();
	}

	public function validate_settings( array $settings ): array {
		return $this->channel->validate_settings( $settings );
	}

	public function verify_connection(): array {
		/**
		 * Resultado con la forma que declara el canal.
		 *
		 * @var array{success: bool, message: string} $resultado
		 */
		$resultado = (array) $this->with_profile_settings( fn(): array => $this->channel->verify_connection() );
		return $resultado;
	}

	/**
	 * Niveles de anidamiento por opción: una publicación dentro de otra no debe quitar el filtro
	 * del nivel de fuera ni dejarlo colgado (publisher#40).
	 *
	 * @var array<string, int>
	 */
	private static array $profundidad = array();

	/**
	 * Ejecutar algo del canal con los ajustes de esta cuenta en su sitio.
	 */
	private function with_profile_settings( callable $callback ): mixed {
		$ganchos = array();
		$puestas = array();

		foreach ( $this->get_settings() as $option => $value ) {
			// El perfil guarda los tokens cifrados (`convoca_publisher_enc:…`). `pre_option_*` corre
			// ANTES que el `option_*` que descifra, así que sin esto el canal recibía el texto
			// cifrado y fallaba la publicación (publisher#40).
			$plano  = Crypto::decrypt_on_load( $value, (string) $option );
			$gancho = static fn(): string => (string) $plano;

			$clave = (string) $option;

			// Solo el primer nivel registra el filtro: los de dentro ya ven el valor puesto.
			if ( 0 === ( self::$profundidad[ $clave ] ?? 0 ) ) {
				add_filter( 'pre_option_' . $clave, $gancho, 100 );
				$ganchos[ $clave ] = $gancho;
			}

			self::$profundidad[ $clave ] = ( self::$profundidad[ $clave ] ?? 0 ) + 1;
			$puestas[]                   = $clave;
		}

		try {
			return $callback();
		} finally {
			foreach ( $puestas as $option ) {
				self::$profundidad[ $option ] = max( 0, ( self::$profundidad[ $option ] ?? 1 ) - 1 );

				if ( 0 === self::$profundidad[ $option ] ) {
					if ( isset( $ganchos[ $option ] ) ) {
						remove_filter( 'pre_option_' . $option, $ganchos[ $option ], 100 );
					}
					unset( self::$profundidad[ $option ] );
				}
			}
		}
	}
}
