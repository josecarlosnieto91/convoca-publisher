<?php

/**
 * WordPress function stubs for unit tests.
 */

// --- Time constants (normalmente definidas por WP) ---
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);
define('WEEK_IN_SECONDS', 604800);
define('MONTH_IN_SECONDS', 2592000);
define('YEAR_IN_SECONDS', 31536000);

// --- Translation ---
function __(string $text, string $domain = 'default'): string
{
    return $text;
}
function _e(string $text, string $domain = 'default'): void
{
    echo esc_html($text);
}
function esc_html__(string $text, string $domain = 'default'): string
{
    return $text;
}
function esc_js(string $text): string
{
    return $text;
}
function esc_attr(string $text): string
{
    // El de verdad escapa para meterlo en un atributo: devolverlo tal cual dejaba pasar en
    // falso cualquier prueba sobre escapado.
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}
function esc_url(string $url): string
{
    // Aproximación. Lo que importa para las pruebas es que NO devuelve el original cuando el
    // protocolo no es de fiar (el de verdad filtra mucho más: protocolos, entidades, espacios).
    return preg_match('/^\s*javascript:/i', $url) ? '' : $url;
}
function esc_html(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

$GLOBALS['_cp_test_http'] = [];
$GLOBALS['_cp_test_http_queue'] = [];

// --- Options ---
$GLOBALS['_cp_test_options'] = [];

function get_option(string $option, mixed $default = false): mixed
{
    // Una prueba que deja el almacén a null no debe romper la siguiente: el arnés se repara solo.
    if (!is_array($GLOBALS['_cp_test_options'] ?? null)) {
        $GLOBALS['_cp_test_options'] = [];
    }

    // Lo que la prueba haya escrito manda (antes esta clave se devolvía siempre, y una prueba no
    // podía montar su propia clave heredada).
    if (array_key_exists($option, $GLOBALS['_cp_test_options'])) {
        return $GLOBALS['_cp_test_options'][$option];
    }

    if ($option === 'convoca_publisher_encryption_key') {
        return 'SISo4fW6aYd2QYYabknhj3S9no1GI8HOjX0OMOEmsGA=';
    }

    // Como WordPress: `pre_option_{$option}` puede cortocircuitar la lectura (lo usa el
    // perfil para poner SUS ajustes en su sitio mientras se llama al canal).
    $pre = apply_filters("pre_option_{$option}", false);
    if (false !== $pre) {
        return $pre;
    }

    return $GLOBALS['_cp_test_options'][$option] ?? $default;
}
$GLOBALS['_cp_test_option_writes'] = [];

function update_option(string $option, mixed $value, bool $autoload = false): bool
{
    // Se anota lo que se escribe: sin esto, un saneador que ESCRIBE su propia opción era
    // invisible para las pruebas (y en producción eso es una recursión sin fin).
    $GLOBALS['_cp_test_option_writes'][] = $option;
    $GLOBALS['_cp_test_options'][$option] = $value;
    return true;
}
function delete_option(string $option): bool
{
    unset($GLOBALS['_cp_test_options'][$option]);
    return true;
}
function add_option(string $option, mixed $value, string $deprecated = '', bool $autoload = true): bool
{
    // Como WordPress: si la opción ya existe, NO la sobrescribe y devuelve false. Es lo que
    // permite usarla como cerrojo (publisher#70).
    if (array_key_exists($option, $GLOBALS['_cp_test_options'])) {
        return false;
    }

    $GLOBALS['_cp_test_options'][$option] = $value;

    return true;
}
function register_setting(string $option_group, string $option_name, array $args = []): void
{
    // Se apunta: es la única forma de comprobar en qué grupo queda cada opción (options.php
    // guarda TODO lo registrado en el grupo que trae el formulario).
    $GLOBALS['_cp_test_settings'][$option_group][$option_name] = $args;
}

function add_menu_page(string $page_title, string $menu_title, string $capability, string $menu_slug, callable|string $callback = '', string $icon_url = '', int|float $position = null): string
{
    $GLOBALS['_cp_test_menus']['top'][] = compact('page_title', 'menu_title', 'capability', 'menu_slug', 'callback', 'icon_url', 'position');

    return 'toplevel_page_' . $menu_slug;
}

function add_submenu_page(string $parent_slug, string $page_title, string $menu_title, string $capability, string $menu_slug, callable|string $callback = '', int|float $position = null): string|false
{
    $GLOBALS['_cp_test_menus']['sub'][] = compact('parent_slug', 'page_title', 'menu_title', 'capability', 'menu_slug', 'callback', 'position');

    return $parent_slug . '_page_' . $menu_slug;
}

// --- WP Core ---
function wp_salt(string $scheme = 'auth'): string
{
    return 'test_salt_value_for_testing_only_32_chars__';
}
function wp_remote_post(string $url, array $args = []): array|WP_Error
{
    // Se apunta la llamada: hay pruebas que necesitan comprobar QUÉ se envió y con qué
    // credencial (por ejemplo, que cada cuenta use su propio token).
    $GLOBALS['_cp_test_http'][] = ['method' => 'POST', 'url' => $url, 'args' => $args];

    // Sin respuestas encoladas se devuelve vacío, como siempre: una prueba que quiera
    // simular una respuesta de Meta la encola (así ninguna que ya existía cambia).
    return $GLOBALS['_cp_test_http_queue'] ? array_shift($GLOBALS['_cp_test_http_queue']) : [];
}
function wp_remote_get(string $url, array $args = []): array|WP_Error
{
    $GLOBALS['_cp_test_http'][] = ['method' => 'GET', 'url' => $url, 'args' => $args];
    return $GLOBALS['_cp_test_http_queue'] ? array_shift($GLOBALS['_cp_test_http_queue']) : [];
}
function wp_safe_remote_get(string $url, array $args = []): array|WP_Error
{
    // Igual que wp_remote_get: el arnés apunta la llamada y sirve de la cola.
    return wp_remote_get($url, $args);
}
function wp_http_validate_url(string $url): string|false
{
    // Regla mínima equivalente a la de WordPress: http(s) y host público.
    $partes = wp_parse_url($url);
    if (!is_array($partes) || empty($partes['host'])) {
        return false;
    }
    if (!in_array($partes['scheme'] ?? '', ['http', 'https'], true)) {
        return false;
    }
    $host = strtolower((string) $partes['host']);
    if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
        return false;
    }
    if (preg_match('/^(10\.|192\.168\.|169\.254\.|172\.(1[6-9]|2\d|3[01])\.)/', $host)) {
        return false;
    }
    return $url;
}
/**
 * Cabecera de una respuesta HTTP, como WordPress.
 *
 * @param array|WP_Error $response Respuesta.
 * @param string         $header   Nombre.
 * @return string
 */
function wp_remote_retrieve_header(array|WP_Error $response, string $header): string
{
    if ($response instanceof WP_Error) {
        return '';
    }

    foreach ((array) ($response['headers'] ?? []) as $nombre => $valor) {
        if (strtolower((string) $nombre) === strtolower($header)) {
            return (string) (is_array($valor) ? reset($valor) : $valor);
        }
    }

    return (string) ($GLOBALS['_cp_test_http_header'] ?? '');
}

function wp_remote_retrieve_body(array|WP_Error $response): string
{
    return (string) ($response['body'] ?? '');
}
function wp_remote_retrieve_response_code(array|WP_Error $response): int
{
    return (int) ($response['response']['code'] ?? 200);
}
function is_wp_error(mixed $thing): bool
{
    return false;
}
function wp_json_encode(mixed $value, int $options = 0, int $depth = 512): string|false
{
    return json_encode($value, $options, $depth);
}
function wp_generate_password(int $length = 12, bool $special_chars = true, bool $extra_special_chars = false): string
{
    return str_repeat('x', $length);
}
function wp_strip_all_tags(string $text, bool $remove_breaks = false): string
{
    // Como el de verdad: además de las etiquetas, fuera el contenido de los scripts y estilos
    // y los comentarios (eso es lo que lo distingue de un strip_tags pelado).
    $text = (string) preg_replace('@<(script|style)[^>]*?>.*?</\\1>@is', '', $text);
    $text = (string) preg_replace('@<![^>]*?>@', '', $text);

    return trim(strip_tags($text));
}

function wp_trim_words(string $text, int $num_words = 55, string $more = '…'): string
{
    $words = preg_split('/\s+/', $text);
    if (count($words) > $num_words) {
        return implode(' ', array_slice($words, 0, $num_words)) . $more;
    }
    return $text;
}
function get_post(int|\WP_Post $post = null, ?string $output = null, string $filter = 'raw'): ?\WP_Post
{
    if ($post instanceof \WP_Post) {
        return $post;
    }
    if ($post === null || $post === 0) {
        // En el editor (admin_enqueue_scripts) get_post() va sin argumentos y devuelve la
        // entrada que se está editando. Sin esto, la carga de scripts del editor no se puede
        // probar de ninguna manera.
        return $GLOBALS['_cp_test_current_post'] ?? null;
    }
    // Un ID que la prueba marque como ausente devuelve null, como WordPress.
    if (in_array((int) $post, (array) ($GLOBALS['_cp_test_missing'] ?? []), true)) {
        return null;
    }

    $p = new \WP_Post((object) ['ID' => $post]);

    // El título que haya fijado la prueba (los canales lo usan para armar el mensaje).
    if (isset($GLOBALS['_cp_test_titles'][$post])) {
        $p->post_title = (string) $GLOBALS['_cp_test_titles'][$post];
    }

    // El estado también: sin esto TODA entrada salía "publish" y no se podía probar un rechazo.
    if (isset($GLOBALS['_cp_test_status'][$post])) {
        $p->post_status = (string) $GLOBALS['_cp_test_status'][$post];
    }

    return $p;
}
/**
 * Entero absoluto, como `absint()` de WordPress.
 *
 * @param mixed $valor Valor.
 * @return int
 */
function absint(mixed $valor): int
{
    return abs((int) $valor);
}

/**
 * ¿Es una revisión?
 *
 * @param int|\WP_Post $post Entrada.
 * @return bool
 */
function wp_is_post_revision(int|\WP_Post $post = 0): bool
{
    $id = $post instanceof \WP_Post ? (int) $post->ID : (int) $post;
    return in_array($id, (array) ($GLOBALS['_cp_test_revisiones'] ?? []), true);
}

/**
 * ¿Es un autoguardado?
 *
 * @param int|\WP_Post $post Entrada.
 * @return bool
 */
function wp_is_post_autosave(int|\WP_Post $post = 0): bool
{
    $id = $post instanceof \WP_Post ? (int) $post->ID : (int) $post;
    return in_array($id, (array) ($GLOBALS['_cp_test_autosaves'] ?? []), true);
}

/**
 * Tipo de contenido de una entrada.
 *
 * @param int $post_id Entrada.
 * @return string|false
 */
function get_post_type(int $post_id = 0)
{
    if (isset($GLOBALS['_cp_test_tipos'][$post_id])) {
        return (string) $GLOBALS['_cp_test_tipos'][$post_id];
    }

    return $post_id > 0 ? 'post' : false;
}

/**
 * Precarga la caché de posts, como WordPress.
 *
 * @param int[] $ids     Entradas.
 * @param bool  $update_meta_cache Metas.
 * @param bool  $update_term_cache Términos.
 * @return void
 */
/**
 * Saca una columna de una lista de arrays u objetos, como `wp_list_pluck()`.
 *
 * @param array  $lista  Lista.
 * @param string $campo  Campo.
 * @return array
 */
/**
 * Dimensiones de una imagen, como `wp_getimagesize()`.
 *
 * @param string $fichero Ruta.
 * @return array|false
 */
function wp_getimagesize(string $fichero)
{
    return @getimagesize($fichero);
}

function wp_list_pluck(array $lista, string $campo): array
{
    $salida = [];
    foreach ($lista as $elemento) {
        if (is_array($elemento)) {
            $salida[] = $elemento[$campo] ?? null;
        } elseif (is_object($elemento)) {
            $salida[] = $elemento->{$campo} ?? null;
        }
    }

    return $salida;
}

function _prime_post_caches(array $ids, bool $update_meta_cache = true, bool $update_term_cache = true): void
{
    $GLOBALS['_cp_test_primed'] = array_values(array_unique($ids));
}

function get_post_status(int|\WP_Post|null $post = null): string|false
{
    $id = $post instanceof \WP_Post ? (int) $post->ID : (int) $post;
    if ($id <= 0) {
        return false;
    }
    return (string) ($GLOBALS['_cp_test_status'][$id] ?? 'publish');
}
function get_permalink(\WP_Post|int $post): string
{
    return 'https://example.com/?p=' . ($post instanceof \WP_Post ? $post->ID : $post);
}
function get_the_date(string $format = '', \WP_Post|int $post = null): string
{
    return '2026-06-13';
}
function get_the_author_meta(string $field, int $user_id = 0): string
{
    return 'Test Author';
}
function get_the_excerpt(\WP_Post|int $post = null): string
{
    return 'Test excerpt.';
}
function get_post_thumbnail_id(\WP_Post|int $post = null): int|false
{
    unset($post);
    return $GLOBALS['_cp_test_thumbnail_id'] ?? false;
}
function get_the_post_thumbnail_url(\WP_Post|int $post = null, string|array $size = 'post-thumbnail'): string|false
{
    return false;
}
function wp_get_attachment_image_src(int $attachment_id, string|array $size = 'thumbnail'): array|false
{
    return false;
}
$GLOBALS['_cp_test_postmeta'] = [];
$GLOBALS['_cp_test_posts']    = [];
$GLOBALS['_cp_test_categories'] = [];
$GLOBALS['_cp_test_tags']       = [];
$GLOBALS['_cp_test_titles']   = [];

/**
 * WordPress precarga la meta de una lista de posts en una sola consulta.
 *
 * En el arnés no hay caché que llenar, pero se anota la llamada: así una prueba puede exigir que
 * la meta se precargue de una vez en lugar de ir post a post (publisher#91).
 */
function update_meta_cache(string $tipo, array $ids): bool
{
    $GLOBALS['_cp_test_meta_cache_calls'][] = ['tipo' => $tipo, 'ids' => array_map('intval', $ids)];

    return true;
}

/**
 * Quita los shortcodes como WordPress: `[algo ...]` fuera del texto.
 */
function strip_shortcodes(string $content): string
{
    // Como WordPress de verdad: solo quita los shortcodes **registrados**. Si el doble quitara
    // cualquier corchete, una prueba daría por bueno un extracto que en el sitio lleva
    // `[galeria ids="1,2"]` dentro (pasó en publisher#76).
    $registrados = array_keys($GLOBALS['_cp_test_shortcodes'] ?? []);

    if ([] === $registrados) {
        return $content;
    }

    $regex = '/\[(\/?)(' . implode('|', array_map('preg_quote', $registrados)) . ')(?=[\s\/\]])[^\]]*\]/i';

    return (string) preg_replace($regex, '', $content);
}

function get_post_meta(int $post_id, string $key = '', bool $single = false): mixed
{
    if ('' === $key) {
        // Como WordPress: sin clave devuelve TODA la meta, cada clave con su lista de valores.
        return $GLOBALS['_cp_test_postmeta'][$post_id] ?? [];
    }

    $valor = $GLOBALS['_cp_test_postmeta'][$post_id][$key] ?? '';

    return $single ? $valor : ('' === $valor ? [] : [$valor]);
}
function update_post_meta(int $post_id, string $meta_key, mixed $meta_value, mixed $prev_value = ''): int|bool
{
    $GLOBALS['_cp_test_postmeta'][$post_id][$meta_key] = $meta_value;

    return true;
}
function delete_post_meta(int $post_id, string $meta_key, mixed $meta_value = ''): bool
{
    $existia = isset($GLOBALS['_cp_test_postmeta'][$post_id][$meta_key]);
    unset($GLOBALS['_cp_test_postmeta'][$post_id][$meta_key]);

    return $existia;
}
function get_edit_post_link(int $post_id = 0, string $context = 'display'): ?string
{
    unset($context);
    return 'http://example.com/wp-admin/post.php?post=' . $post_id . '&action=edit';
}
function get_posts(array $args = []): array
{
    // El harness no tiene base de datos, pero sí tiene que **mirar los argumentos**: si
    // devuelve todo lo que la prueba dejó puesto, una consulta con rango de fechas o con
    // meta_query pasa por buena y las pruebas miden cosas que en producción no saldrían.
    $ids  = array_map('intval', $GLOBALS['_cp_test_posts']);
    $meta = $GLOBALS['_cp_test_postmeta'];

    // Se anotan los argumentos: así una prueba puede exigir que el límite llegue a la consulta y no
    // se aplique después, recortando una lista que ya se trajo entera (publisher#90).
    $GLOBALS['_cp_test_get_posts_args'][] = $args;

    $cumple = static function (int $id) use ($args, $meta): bool {
        if (isset($args['meta_key'])) {
            $tiene    = null !== ($meta[$id][$args['meta_key']] ?? null);
            $comparar = strtoupper((string) ($args['meta_compare'] ?? '='));

            if ('EXISTS' === $comparar && !$tiene) {
                return false;
            }

            if ('NOT EXISTS' === $comparar && $tiene) {
                return false;
            }
        }

        foreach ((array) ($args['meta_query'] ?? []) as $clausula) {
            $clausula = (array) $clausula;
            $valor    = $meta[$id][$clausula['key'] ?? ''] ?? null;

            if (null === $valor) {
                return false;
            }

            if ('BETWEEN' === strtoupper((string) ($clausula['compare'] ?? '='))) {
                [$min, $max] = array_values((array) $clausula['value']);

                if ((int) $valor < (int) $min || (int) $valor > (int) $max) {
                    return false;
                }
            }
        }

        return true;
    };

    $encontrados = array_values(array_filter($ids, $cumple));
    $estados     = (array) ($args['post_status'] ?? 'publish');

    // Las entradas del arnés son todas «publicadas»: si se piden otros estados, no hay.
    if (!in_array('publish', $estados, true) && !in_array('any', $estados, true)) {
        $encontrados = [];
    }

    $limite = (int) ($args['posts_per_page'] ?? -1);

    return $limite > 0 ? array_slice($encontrados, 0, $limite) : $encontrados;
}
function get_the_title(int|WP_Post $post = 0): string
{
    $id = $post instanceof WP_Post ? $post->ID : (int) $post;

    return (string) ($GLOBALS['_cp_test_titles'][$id] ?? 'Test Post');
}
function wp_clear_scheduled_hook(string $hook, array $args = []): bool
{
    // Se anota lo que se limpia: sin esto, una migración que limpia ganchos heredados era
    // invisible para las pruebas.
    $GLOBALS['_cp_test_cleared_hooks'][] = $hook;
    return true;
}
function wp_schedule_event(int $timestamp, string $recurrence, string $hook, array $args = []): bool
{
    return true;
}
function wp_next_scheduled(string $hook, array $args = []): int|false
{
    return false;
}
function get_author_posts_url(int $author_id, string $author_nicename = ''): string
{
    return 'https://example.com/author/autor/';
}
function get_cat_name(int $cat_id): string
{
    return $GLOBALS['_cp_test_cat_names'][$cat_id] ?? 'Uncategorized';
}
function get_bloginfo(string $show = '', string $filter = 'raw'): string
{
    return 'Sitio de pruebas';
}
function wp_get_post_categories(int $post_id = 0, array $args = []): array
{
    return $GLOBALS['_cp_test_categories'][$post_id] ?? [];
}
function wp_get_post_tags(int $post_id, array $args = []): array
{
    return $GLOBALS['_cp_test_tags'][$post_id] ?? [];
}
function get_terms(array|string $args = [], array $deprecated = []): array|WP_Error
{
    unset($deprecated);
    $taxonomy = is_array($args) ? (string) ($args['taxonomy'] ?? '') : (string) $args;
    return $GLOBALS['_cp_test_terms'][$taxonomy] ?? [];
}
function wp_get_attachment_image_url(int $attachment_id, string|array $size = 'thumbnail'): string|false
{
    unset($attachment_id, $size);
    return $GLOBALS['_cp_test_attachment_url'] ?? '';
}
function wp_get_attachment_metadata(int $attachment_id): array|false
{
    unset($attachment_id);
    return $GLOBALS['_cp_test_attachment_meta'] ?? [];
}
function get_post_mime_type(\WP_Post|int $post = null): string|false
{
    unset($post);
    return $GLOBALS['_cp_test_mime'] ?? '';
}
function wp_remote_head(string $url, array $args = []): array|WP_Error
{
    $GLOBALS['_cp_test_http'][] = ['method' => 'HEAD', 'url' => $url, 'args' => $args];
    return $GLOBALS['_cp_test_head_response'] ?? ['response' => ['code' => 200]];
}
/**
 * Igual que `wp_remote_head()`, pero rechazando destinos no públicos.
 *
 * @param string $url  URL.
 * @param array  $args Argumentos.
 * @return array|WP_Error
 */
function wp_safe_remote_head(string $url, array $args = []): array|WP_Error
{
    if (!wp_http_validate_url($url)) {
        return new WP_Error('http_request_failed', 'Destino no permitido.');
    }

    return wp_remote_head($url, $args);
}

function sanitize_title(string $title): string
{
    // Como WordPress: quita las tildes y la ñ (remove_accents), pasa a minúsculas, codifica
    // en porcentaje lo que no es ASCII (utf8_uri_encode: un emoji queda `%f0%9f%8d%8a`) y
    // lo que no es alfanumérico pasa a guion y se recorta.
    $title = strtr($title, [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ç' => 'c',
        'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n', 'Ç' => 'c',
        '—' => '-', '–' => '-',
    ]);
    $title = strtolower($title);
    $title = (string) preg_replace_callback(
        '/[^\x20-\x7E]/',
        static fn(array $m): string => '%' . bin2hex($m[0]),
        $title
    );
    $title = (string) preg_replace('/%(?![0-9a-f]{2})/', '', $title);
    $title = preg_replace('/[^a-z0-9%]+/', '-', $title) ?? '';

    return trim($title, '-');
}

// --- Hooks ---
function add_action(string $hook_name, callable $callback, int $priority = 10, int $accepted_args = 1): void
{
    // Los enganches se APUNTAN: con un no-op, ni una sola prueba podía afirmar qué queda enganchado.
    unset($accepted_args);
    $GLOBALS['_cp_test_actions'][$hook_name][(int) $priority][] = $callback;
}
$GLOBALS['_cp_test_filters'] = [];

function add_filter(string $hook_name, callable $callback, int $priority = 10, int $accepted_args = 1): bool
{
    $GLOBALS['_cp_test_filters'][$hook_name][$priority][] = ['callback' => $callback, 'accepted' => $accepted_args];
    return true;
}
function remove_filter(string $hook_name, callable $callback, int $priority = 10): bool
{
    if (empty($GLOBALS['_cp_test_filters'][$hook_name][$priority])) {
        return false;
    }

    $antes = $GLOBALS['_cp_test_filters'][$hook_name][$priority];
    $quedan = array_values(array_filter(
        $antes,
        static fn(array $entry): bool => $entry['callback'] !== $callback && $entry['callback'] != $callback
    ));

    $GLOBALS['_cp_test_filters'][$hook_name][$priority] = $quedan;

    return count($quedan) < count($antes);
}
function has_filter(string $hook_name, callable|false $callback = false): bool
{
    return !empty($GLOBALS['_cp_test_filters'][$hook_name]);
}
function apply_filters(string $hook_name, mixed $value, mixed ...$args): mixed
{
    if (empty($GLOBALS['_cp_test_filters'][$hook_name])) {
        return $value;
    }

    $porPrioridad = $GLOBALS['_cp_test_filters'][$hook_name];
    ksort($porPrioridad);

    foreach ($porPrioridad as $entradas) {
        foreach ($entradas as $entrada) {
            $valores = array_slice(array_merge([$value], $args), 0, max(1, (int) $entrada['accepted']));
            $value   = ($entrada['callback'])(...$valores);
        }
    }

    return $value;
}
function do_action(string $hook_name, mixed ...$args): void {}
function current_user_can(string $capability, mixed ...$args): bool
{
    // Por capacidad si la prueba montó el mapa; si no, la bandera general.
    if (isset($GLOBALS['_cp_test_caps'][$capability])) {
        return (bool) $GLOBALS['_cp_test_caps'][$capability];
    }

    // Configurable: hay rutas que solo deben existir para quien administra el sitio.
    if (isset($GLOBALS['_cp_test_can_manage'])) {
        return (bool) $GLOBALS['_cp_test_can_manage'];
    }

    return true;
}
function wp_die(string|WP_Error $message = '', string $title = '', array $args = []): void
{
    // En WordPress esto MATA la petición; aquí se apunta y se corta con una excepción para poder medirlo.
    unset($title, $args);
    $GLOBALS['_cp_test_wp_die'] = is_string($message) ? $message : '';
    throw new \RuntimeException('wp_die: ' . $GLOBALS['_cp_test_wp_die']);
}
function check_admin_referer(string $action = '-1', string $query_arg = '_wpnonce'): int|false
{
    return 1;
}
function check_ajax_referer(string $action = '-1', string $query_arg = '_wpnonce', bool $die = true): int|false
{
    return 1;
}
function wp_verify_nonce(string $nonce, string $action = '-1'): int|false
{
    return 1;
}
function wp_create_nonce(string $action = '-1'): string
{
    return 'test_nonce_value';
}
function wp_nonce_field(string $action = '-1', string $name = '_wpnonce', bool $referer = true, bool $display = true): string
{
    $campo = '<input type="hidden" name="' . $name . '" value="test_nonce_value" />';
    $GLOBALS['_cp_test_nonce_fields'][] = ['action' => $action, 'name' => $name];

    if ($display) {
        echo $campo;
    }

    return $campo;
}
function wp_send_json(mixed $response, int $status_code = 200): void
{
    throw new \RuntimeException('wp_send_json called: ' . json_encode($response));
}
function current_time(string $type, bool $gmt = false): string|int
{
    return '2026-06-13 08:00:00';
}
function wp_schedule_single_event(int $timestamp, string $hook, array $args = []): bool
{
    return true;
}
function wp_enqueue_style(string $handle, string $src = '', array $deps = [], $ver = null, string $media = 'all'): void {}
function wp_add_inline_style(string $handle, string $data): void {}
function plugin_dir_path(string $file): string
{
    return '/tmp/test/wp-content/plugins/convoca-publisher/';
}
function plugin_dir_url(string $file): string
{
    return 'http://example.com/wp-content/plugins/convoca-publisher/';
}

// --- Admin ---
function get_current_screen(): ?object
{
    // Doble configurable: los avisos solo salen en su pantalla, así que hay que poder decir cuál es.
    if (empty($GLOBALS['_cp_test_screen_id'])) {
        return null;
    }

    return new class {
        public string $id = '';

        public function __construct()
        {
            $this->id = (string) $GLOBALS['_cp_test_screen_id'];
        }
    };
}
function get_current_user_id(): int
{
    return 1;
}
function get_user_meta(int $user_id, string $key = '', bool $single = false): mixed
{
    return $single ? false : [];
}
function update_user_meta(int $user_id, string $meta_key, mixed $meta_value, mixed $prev_value = ''): int|bool
{
    return true;
}
function admin_url(string $path = '', string $scheme = 'admin'): string
{
    return 'http://example.com/wp-admin/' . $path;
}
function wp_dropdown_pages(array $args = []): void
{
    // Como el de verdad: usa get_pages(), que solo devuelve tipos jerárquicos. Con
    // 'post_type' => 'post' no pinta nada. Si el doble pintara el select igualmente, un
    // desplegable vacío en producción pasaría por bueno en las pruebas (pasó: la prueba de
    // publicación no listaba las entradas y ningún test lo vio).
    // El único tipo jerárquico que trae WordPress de serie es `page`: con `post`, el de
    // verdad no pinta nada.
    if ('page' !== (string) ($args['post_type'] ?? 'page')) {
        return;
    }
    echo '<select></select>';
}
function checked(mixed $checked, mixed $current = true, bool $echo = false): string
{
    // Como WordPress: devuelve el atributo SOLO si coinciden.
    $atributo = ((string) $checked === (string) $current || (true === $checked && true === $current)) ? " checked='checked'" : '';
    if ($echo) {
        echo $atributo;
    }
    return $atributo;
}
function disabled(mixed $disabled, mixed $current = true, bool $echo = true): string
{
    // Como WordPress: escribe el atributo (o lo devuelve si $echo es false).
    $atributo = ((string) $disabled === (string) $current || (true === $disabled && true === $current)) ? " disabled='disabled'" : '';
    if ($echo) {
        echo $atributo;
    }
    return $atributo;
}
function submit_button(string $text = '', string $type = 'primary', string $name = 'submit', bool $wrap = true, array|string $other_attributes = []): void
{
    echo '<button type="submit">' . esc_html($text) . '</button>';
}
function settings_fields(string $option_group): void
{
    echo '<input type="hidden" name="option_page" value="' . esc_attr($option_group) . '" />';
}
function wp_kses_post(string $data): string
{
    // Aproximación: quita el HTML que no pintaría nada en un texto de ajustes. kses de verdad
    // es mucho más fino (atributos, protocolos), así que el saneado delicado se verifica EN
    // VIVO contra el sitio, no con este doble.
    return strip_tags($data, '<a><strong><em><br><p><ul><ol><li><h2><h3>');
}
/**
 * `wp_kses()` con lista blanca de etiquetas y atributos.
 *
 * Los dobles de los canales necesitan comprobar qué se cuela en el texto de un envío: se
 * descartan las etiquetas fuera de la lista y los atributos que no estén permitidos.
 *
 * @param string $data      Texto.
 * @param array  $permitido Etiquetas permitidas, con sus atributos.
 * @return string
 */
function wp_kses(string $data, array $permitido): string
{
    return (string) preg_replace_callback(
        '/<(\/?)([a-zA-Z][a-zA-Z0-9]*)([^>]*)>/',
        static function (array $m) use ($permitido): string {
            $tag = strtolower($m[2]);
            if (!isset($permitido[$tag])) {
                return '';
            }
            if ('/' === $m[1]) {
                return '</' . $tag . '>';
            }
            $attrs = '';
            foreach ($permitido[$tag] as $nombre => $permitido_attr) {
                if (true === $permitido_attr && preg_match('/\s' . preg_quote((string) $nombre, '/') . '="([^"]*)"/', $m[3], $a)) {
                    $attrs .= ' ' . $nombre . '="' . $a[1] . '"';
                }
            }
            return '<' . $tag . $attrs . '>';
        },
        $data
    );
}

function set_transient(string $transient, mixed $value, int $expiration = 0): bool
{
    $GLOBALS['_cp_test_transients'][$transient] = $value;
    return true;
}
function get_transient(string $transient): mixed
{
    return $GLOBALS['_cp_test_transients'][$transient] ?? false;
}
function wp_safe_redirect(string $location, int $status = 302, string $x_redirect_by = 'WordPress'): bool
{
    return true;
}
function add_query_arg(string|array $key, string $value = '', string $url = ''): string
{
    if (is_array($key)) {
        $params = $key;
        $url    = (string) $value;
    } else {
        $params = [$key => $value];
    }

    $trozos = [];

    foreach ($params as $k => $v) {
        $trozos[] = rawurlencode((string) $k) . '=' . rawurlencode((string) $v);
    }

    return $url . (str_contains($url, '?') ? '&' : '?') . implode('&', $trozos);
}
function wp_get_referer(): string|false
{
    return 'http://example.com/wp-admin/admin.php?page=convoca-publisher';
}

// --- WP_Error ---
class WP_Error
{
    private array $errors = [];
    public function __construct(string $code = '', string $message = '', mixed $data = '') {}
    public function get_error_message(): string
    {
        return '';
    }
}

// --- wpdb (mínimo para probar la cola de reintentos/moderación) ---
/**
 * Deja el arnés como recién arrancado.
 *
 * Cada prueba empieza por aquí: lo que una deje puesto —un `$wpdb` falso, una opción, la
 * pantalla actual, un plugin de mentira— no puede llegar a la siguiente. Sin esto, la suite
 * pasa en su orden y falla en aleatorio.
 */
function cp_test_reset(): void
{
    $GLOBALS['_cp_test_options']   = [];
    $GLOBALS['_cp_test_postmeta']  = [];
    $GLOBALS['_cp_test_posts']     = [];
    $GLOBALS['_cp_test_titles']    = [];
    $GLOBALS['_cp_test_db']        = ['rows' => [], 'inserts' => [], 'results' => []];
    $GLOBALS['_cp_test_locks']     = [];
    unset($GLOBALS['_cp_test_insert_fail']);
    $GLOBALS['_cp_test_screen_id'] = '';
    $GLOBALS['_cp_test_http']       = [];
    $GLOBALS['_cp_test_http_queue'] = [];
    $GLOBALS['_cp_test_envios']    = [];
    $GLOBALS['_cp_test_mail']      = [];
    $GLOBALS['_cp_test_timezone']  = 'UTC';
    $GLOBALS['_cp_test_widgets']   = [];
    unset($GLOBALS['_cp_test_can_manage']);
    $GLOBALS['wpdb']               = new wpdb();
    $_GET                          = [];
    $_POST                         = [];
    $GLOBALS['_cp_test_filters']   = [];
    $GLOBALS['_cp_test_transients'] = [];

    unset($GLOBALS['_convoca_publisher_test_stub']);

    // El publicador es un singleton y `init()` solo crea la instancia si no la hay: sin
    // soltarla, la prueba siguiente publica con los canales de la anterior y el resultado
    // (¿salió o no?) sale del test equivocado. Se suelta por reflexión, que la instancia
    // es privada, en vez de abrir una puerta en el plugin solo para las pruebas.
    $instancia = new \ReflectionProperty(\ConvocaPublisher\Publisher::class, 'instance');
    $instancia->setValue(null, null);
}

class wpdb
{
    public string $prefix = 'wp_';
    public int $insert_id = 0;

    // Propiedades de tabla: WordPress las declara en su clase wpdb, así que el doble tiene que
    // declararlas también. Sin esto, leer `$wpdb->postmeta` desde el plugin avisa de «undefined
    // property» solo en las pruebas, y parece un fallo del código cuando es un hueco del doble.
    public string $posts    = 'wp_posts';
    public string $postmeta = 'wp_postmeta';
    public string $options  = 'wp_options';
    public string $usermeta = 'wp_usermeta';

    /**
     * Consulta suelta: se apunta para poder afirmar qué se ejecutó.
     *
     * @param string $query SQL.
     * @return int
     */
    public function query(string $query = ''): int
    {
        $GLOBALS['_cp_test_db']['queries'][] = $query;

        // Una prueba puede decir cuántas filas toca la siguiente consulta (claim del programado).
        if (isset($GLOBALS['_cp_test_db']['affected'])) {
            return (int) $GLOBALS['_cp_test_db']['affected'];
        }

        return 1;
    }

    /**
     * Escapa `_` y `%` para un LIKE, como el `$wpdb` de verdad.
     *
     * @param string $texto Texto.
     * @return string
     */
    public function esc_like(string $texto): string
    {
        return addcslashes($texto, '_%\\');
    }


    /**
     * Columna de resultados: la prueba decide qué devuelve.
     *
     * @param string $query SQL.
     * @return array
     */
    public function get_col(string $query = null, int $x = 0): array
    {
        $GLOBALS['_cp_test_db']['calls'][] = 'get_col';
        unset($query, $x);
        return $GLOBALS['__pub_col'] ?? [];
    }

    public function prepare(string $query, mixed ...$args): string
    {
        // Como WordPress: los marcadores se sustituyen de verdad, para que el doble pueda
        // reconocer las consultas (GET_LOCK, etc.) igual que en producción.
        if (1 === count($args) && is_array($args[0])) {
            $args = array_values($args[0]);
        }

        $i = 0;

        return preg_replace_callback(
            '/%[sdf]/',
            static function (array $m) use (&$i, $args): string {
                $valor = $args[$i++] ?? '';

                return '%s' === $m[0] ? "'" . addslashes((string) $valor) . "'" : (string) $valor;
            },
            $query
        );
    }

    public function insert(string $table, array $data, array|string $format = null): int|false
    {
        $GLOBALS['_cp_test_db']['calls'][] = 'insert';
        if (!empty($GLOBALS['_cp_test_insert_fail'])) {
            return false;
        }
        $this->insert_id++;
        $row = $data;
        $row['id'] = $this->insert_id;
        $GLOBALS['_cp_test_db']['rows'][$table][] = $row;
        $GLOBALS['_cp_test_db']['inserts'][] = ['table' => $table, 'data' => $data];
        return 1;
    }

    public function get_results(string $query = null, string $output = 'OBJECT'): array
    {
        $GLOBALS['_cp_test_db']['calls'][] = 'get_results';
        // La prueba puede dejar filas en `_cp_test_db['results']` (cola de reintentos).
        return $GLOBALS['_cp_test_db']['results'] ?? [];
    }

    public function get_row(string $query = null, string $output = 'OBJECT', int $y = 0): object|array|null
    {
        $GLOBALS['_cp_test_db']['calls'][] = 'get_row';

        // La fila que la prueba quiera devolver (cola de reintentos, entrada de moderación...).
        return $GLOBALS['_cp_test_db']['row'] ?? null;
    }

    public function get_var(string $query = null, int $x = 0, int $y = 0): mixed
{
    $GLOBALS['_cp_test_db']['calls'][] = 'get_var';

    // Cerrojos asesores de MySQL: el doble los modela para probar dos trabajadores.
    if (null !== $query && preg_match("/GET_LOCK\\('([^']+)'/", $query, $m)) {
        if (!empty($GLOBALS['_cp_test_locks'][$m[1]])) {
            return '0';
        }
        $GLOBALS['_cp_test_locks'][$m[1]] = true;
        return '1';
    }
    if (null !== $query && preg_match("/RELEASE_LOCK\\('([^']+)'/", $query, $m)) {
        unset($GLOBALS['_cp_test_locks'][$m[1]]);
        return '1';
    }

    // Contadores de la cola: la prueba decide qué devuelve cada consulta.
    return $GLOBALS['_cp_test_db']['var'] ?? null;
}

    public function update(string $table, array $data, array $where, array|string $format = null, array|string $where_format = null): int|false
    {
        $GLOBALS['_cp_test_db']['calls'][] = 'update';
        $GLOBALS['_cp_test_db']['updates'][] = ['data' => $data, 'where' => $where];

        // 0 = nadie reclamó la fila (otro cron se la llevó), false = error de base de datos.
        return $GLOBALS['_cp_test_db']['update_rc'] ?? 1;
    }

    public function delete(string $table, array $where, array|string $where_format = null): int|false
    {
        $GLOBALS['_cp_test_db']['calls'][] = 'delete';
        $GLOBALS['_cp_test_db']['deletes'][] = $where;

        return $GLOBALS['_cp_test_db']['delete_rc'] ?? 1;
    }

    public function get_charset_collate(): string
    {
        return '';
    }
}

function wp_add_dashboard_widget(string $id, string $name, callable $callback, callable $control = null): void
{
    // Se apunta: una prueba que dice «sale en el escritorio» tiene que poder comprobarlo.
    $GLOBALS['_cp_test_widgets'][$id] = $name;
}
function wp_mail(string|array $to, string $subject, string $message, string|array $headers = '', string|array $attachments = []): bool
{
    // Se apunta: una prueba que dice «se avisó por correo» tiene que poder comprobarlo.
    $GLOBALS['_cp_test_mail'][] = compact('to', 'subject', 'message');

    return true;
}
function wp_specialchars_decode(string $text, int $quote_style = ENT_NOQUOTES): string
{
    return html_entity_decode($text, $quote_style, 'UTF-8');
}

// --- WP_Post ---
class WP_Post
{
    // Propiedades SIN tipar, como en WordPress, y constructor que EXIGE el objeto con los
    // datos. Tenerlo sin argumentos y con tipos dejaba montar una entrada de una forma que en
    // WordPress revienta con un fatal (`new WP_Post()` sin argumentos): una prueba podía pasar
    // aquí y no en producción, que es exactamente lo que un doble no debe permitir.
    public $ID = 0;
    public $post_author = 1;
    public $post_title = 'Test Post';
    public $post_content = 'Test content for the post.';
    public $post_excerpt = 'Test excerpt.';
    public $post_status = 'publish';
    public $post_type = 'post';
    public $post_date = '2026-06-13 08:00:00';

    /** @param object|array<string, mixed> $post Datos de la entrada, como en WordPress. */
    public function __construct(object|array $post)
    {
        foreach ((array) $post as $campo => $valor) {
            if (property_exists($this, (string) $campo)) {
                $this->{$campo} = $valor;
            }
        }
    }
}

// --- Dobles que necesitan las pantallas del panel ---
function esc_attr__(string $text, string $domain = 'default'): string
{
    return $text;
}
function esc_html_e(string $text, string $domain = 'default'): void
{
    echo $text;
}
function wp_localize_script(string $handle, string $object_name, array $l10n = []): bool
{
    // Se anota lo localizado: así una prueba puede comprobar que el JS recibe con qué
    // llamar (sin esto, un fallo de encolado solo se veía en el navegador).
    $GLOBALS['_cp_test_localized'][$handle][$object_name] = $l10n;

    return true;
}
function selected(mixed $selected, mixed $current = true, bool $echo = true): string
{
    return $echo ? (string) $selected === (string) $current ? 'selected' : '' : '';
}
function wp_nonce_url(string $actionurl, string|int $action = -1, string $name = '_wpnonce'): string
{
    return add_query_arg($name, 'nonce-de-prueba', $actionurl);
}
function sanitize_key(string $key): string
{
    return preg_replace('/[^a-z0-9_\-]/', '', strtolower($key)) ?? '';
}
function wp_unslash(mixed $value): mixed
{
    return is_string($value) ? stripslashes($value) : $value;
}
function delete_transient(string $transient): bool
{
    unset($GLOBALS['_cp_test_transients'][$transient]);
    return true;
}
function number_format_i18n(float $number, int $decimals = 0): string
{
    return number_format($number, $decimals);
}
function _n(string $single, string $plural, int $number, string $domain = 'default'): string
{
    return 1 === $number ? $single : $plural;
}

// --- Dobles del panel de cuentas ---
function sanitize_text_field(string $str): string
{
    // Como el de verdad, incluido lo que hizo difícil ver el fallo de las plantillas: los
    // saltos de línea se convierten en espacios, así que un área de texto guardada así vuelve
    // hecha una sola línea. El doble anterior los conservaba y por eso ninguna prueba lo vio.
    $str = strip_tags($str);
    $str = (string) preg_replace('/[\r\n\t ]+/', ' ', $str);

    return trim($str);
}

// --- Dobles del calendario ---
function wp_timezone(): DateTimeZone
{
    // Configurable: la aritmética de fechas depende de la zona del sitio, y hay que poder
    // probar una que no sea UTC (que es lo que corre en producción).
    return new DateTimeZone($GLOBALS['_cp_test_timezone'] ?? 'UTC');
}
function wp_date(string $format, ?int $timestamp = null, ?DateTimeZone $timezone = null): string
{
    return gmdate($format, $timestamp ?? time());
}

/**
 * Doble del acceso al plugin. Vive aquí, y no en cada fichero de pruebas, porque una
 * función global se define una sola vez: si cada fichero traía la suya, ganaba la del
 * que cargara primero y en orden aleatorio las pruebas se encontraban el doble de otra.
 *
 * `_cp_publisher_stub` es la vía para inyectar un plugin de mentira concreto
 * (`RetryAndModerationTest` lo usa para servir un canal concreto).
 */
function convoca_publisher(): object
{
    if (isset($GLOBALS['_cp_publisher_stub'])) {
        return $GLOBALS['_cp_publisher_stub'];
    }

    return new class {
        public function get_channels(): array
        {
            return ConvocaPublisher\Plugin::accounts();
        }

        public function get_channel(string $channel_id): ?object
        {
            $accounts = ConvocaPublisher\Plugin::accounts();

            return $accounts[$channel_id] ?? ConvocaPublisher\Plugin::networks()[$channel_id] ?? null;
        }
    };
}

function esc_textarea(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}
function sanitize_textarea_field(string $text): string
{
    // Como el del core: quita etiquetas, conserva los saltos de línea y recorta.
    return trim(strip_tags(str_replace("\0", '', $text)));
}

// --- REST (lo que usa includes/class-rest.php) -------------------------------------------
//
// Sin estos dobles la clase Rest no se puede ni tocar en el arnés: sus firmas tipan contra
// clases de WordPress y ninguna existía aquí, así que el fichero entero estaba a 0 % de
// cobertura (192 statements) sin ningún motivo escrito.

class WP_REST_Request
{
    public function __construct(private array $params = [])
    {
    }

    public function get_param(string $key): mixed
    {
        return $this->params[$key] ?? null;
    }

    public function set_param(string $key, mixed $value): void
    {
        $this->params[$key] = $value;
    }
}

class WP_REST_Response
{
    public function __construct(private mixed $data = null, private int $status = 200)
    {
    }

    public function get_data(): mixed
    {
        return $this->data;
    }

    public function get_status(): int
    {
        return $this->status;
    }
}

/**
 * Registro de rutas: guarda lo que el plugin declara para poder afirmarlo en las pruebas.
 */
function register_rest_route(string $namespace, string $route, array $args = []): bool
{
    $GLOBALS['_cp_rest_routes'][$namespace . $route] = $args;

    return true;
}

// --- Editor: metabox -------------------------------------------------------------------------
function add_meta_box(string $id, string $title, callable $callback, string|array $screen = 'post', string $context = 'advanced', string $priority = 'default'): void
{
    // Se apunta: una prueba tiene que poder decir en qué sitio del editor sale la caja.
    $GLOBALS['_cp_test_metaboxes'][$id] = compact('title', 'screen', 'context', 'priority');
}
function wp_enqueue_script(string $handle, string $src = '', array $deps = [], string|bool|null $ver = false, bool $in_footer = false): void
{
    $GLOBALS['_cp_test_scripts'][$handle] = compact('src', 'deps', 'ver', 'in_footer');
}
function wp_send_json_error(mixed $value = null, int $status_code = 200): void
{
    $GLOBALS['_cp_test_json'] = ['ok' => false, 'value' => $value, 'status' => $status_code];
    throw new \RuntimeException('wp_send_json_error:' . $status_code);
}

// ─── Arranque del plugin (hooks de activación y cabecera) ──────────
function register_activation_hook(string $file, callable $callback): void
{
    unset($file);
    $GLOBALS['_cp_test_activacion'] = $callback;
}

function register_deactivation_hook(string $file, callable $callback): void
{
    unset($file);
    $GLOBALS['_cp_test_desactivacion'] = $callback;
}

function get_file_data(string $file, array $headers = [], string $context = ''): array
{
    unset($context);
    $salida = [];
    if (array_key_exists('Version', $headers)) {
        $contenido = (string) file_get_contents($file);
        preg_match('/^ \* Version: (.+)$/m', $contenido, $m);
        $salida['Version'] = trim($m[1] ?? '');
    }
    return $salida;
}

function load_plugin_textdomain(string $domain, bool $deprecated = false, string $path = ''): bool
{
    unset($deprecated, $path);
    $GLOBALS['_cp_test_textdomains'][] = $domain;
    return true;
}

function deactivate_plugins(string|array $plugins, bool $silent = false, bool $network = false): void
{
    unset($silent, $network);
    foreach ((array) $plugins as $plugin) {
        $GLOBALS['_cp_test_desactivados'][] = $plugin;
    }
}

function plugin_basename(string $file): string
{
    return 'convoca-publisher/' . basename($file);
}

if (!function_exists('wp_parse_url')) {
    /**
     * Como WordPress: parse_url con el mismo retorno que espera el plugin.
     */
    function wp_parse_url(string $url, int $component = -1): mixed
    {
        return -1 === $component ? parse_url($url) : parse_url($url, $component);
    }
}


if (!function_exists('attachment_url_to_postid')) {
    function attachment_url_to_postid(string $url): int
    {
        return (int) ($GLOBALS['_cp_test_attachment_urls'][$url] ?? 0);
    }
}

if (!function_exists('wp_get_original_image_url')) {
    function wp_get_original_image_url(int $attachment_id): string
    {
        return (string) ($GLOBALS['_cp_test_original_urls'][$attachment_id] ?? '');
    }
}

if (!function_exists('get_attached_file')) {
    function get_attached_file(int $attachment_id): string|false
    {
        return $GLOBALS['_cp_test_attached_files'][$attachment_id] ?? false;
    }
}

if (!function_exists('wp_upload_dir')) {
    /**
     * @return array<string, string>
     */
    function wp_upload_dir(): array
    {
        return $GLOBALS['_cp_test_upload_dir'] ?? [
            'basedir' => '/var/www/uploads',
            'baseurl' => 'https://example.com/uploads',
        ];
    }
}

if (!function_exists('wp_get_image_editor')) {
    function wp_get_image_editor(string $path): mixed
    {
        return $GLOBALS['_cp_test_image_editor'] ?? new WP_Error('sin_editor', 'no hay editor');
    }
}

function esc_sql(string $text): string
{
    return addslashes($text);
}
