<?php

/**
 * Convoca Publisher
 *
 * @package    Convoca\Publisher
 * @subpackage Channels
 *
 * @copyright  Copyright (C) 2026 Jose Carlos Nieto Ramos
 * @license    GPL-2.0-or-later
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 */

namespace ConvocaPublisher\Channels;

defined( 'ABSPATH' ) || exit;

interface ChannelInterface {

	public function get_id(): string;
	public function get_name(): string;
	public function is_available(): bool;

	/**
	 * Publica el contenido en la red y devuelve el resultado del envio.
	 *
	 * @param int    $post_id
	 * @param string $message
	 * @param string $url
	 * @param string $image_url
	 *
	 * El texto alternativo de la imagen (el `alt` de la Mediateca) NO viaja en la firma: lo
	 * reciben por `set_image_alt()` las redes que lo admiten (Mastodon y X) y el publicador se
	 * lo deja puesto antes de llamar a `publish()` (publisher#156). Así el contrato de todos
	 * los canales sigue con cuatro parámetros.
	 * `notice` es para los envíos que salen bien a medias: el muro de Facebook se publica y
	 * Instagram falla, por ejemplo. No es un fallo (reintentar duplicaría lo ya publicado),
	 * pero hay que contarlo.
	 *
	 * @return array{success: bool, post_id?: string, error?: string, networks?: string, notice?: string}
	 */
	public function publish( int $post_id, string $message, string $url, string $image_url = '' ): array;

	/**
	 * Ajustes que necesita esta red en el panel (campos, tipo y ayuda).
	 *
	 * @return array<string, array{title: string, type: string, description: string}>
	 */
	public function get_settings_fields(): array;

	/**
	 * Comprueba que los ajustes guardados sirven para esta red.
	 *
	 * @param array<string, string> $settings
	 * @return array<int, string>
	 */
	public function validate_settings( array $settings ): array;

	/**
	 * Verifies the connection to the channel's API or validates stored credentials.
	 *
	 * @return array{success: bool, message: string}
	 */
	public function verify_connection(): array;
}
