<?php

/**
 * Comprobación de contrato: los catálogos de traducción compilan, el `.mo` que se publica es el suyo
 * y el `.pot` es lo que sale del código de verdad.
 *
 * Por qué existe: medido el 15/10/2026, `languages/convoca-publisher-en_US.po` **no compilaba**. Dos entradas
 * plural tenían el `msgstr` sin el índice `[0]`/`[1]`, que es error de sintaxis: `msgfmt` fallaba con dos
 * errores fatales y el `.mo` no se podía reconstruir con la herramienta estándar. El `.mo` que viajaba en el
 * repo lo había escrito WP-CLI, que lo tolera, así que el fallo no se veía por ningún lado: un catálogo roto
 * podía viajar, publicarse y dejar la traducción a medias sin que nada lo dijera.
 *
 * Qué comprueba:
 *   1. `msgfmt -c` (con comprobación de formato) compila cada `.po` y cada `.pot` de `languages/`.
 *   2. El `.mo` de cada `.po` está en el repo y coincide byte a byte con el recién compilado. `msgfmt` es
 *      determinista —verificado el 15/10/2026 con dos compilaciones del mismo fichero— así que la comparación
 *      es exacta y un `.mo` desfasado se ve.
 *   3. Toda cadena traducible del código (`__(…)`, `esc_html__(…)`, `_n(…)`, …) con el dominio del plugin
 *      está en el `.pot`. Sin esto, una cadena nueva en el código sin regenerar el catálogo no hacía fallar
 *      nada: el test solo miraba lo que ya había dentro de `languages/` (publisher#157). Se extraen con el
 *      propio analizador de PHP (`token_get_all`), así que no hace falta WP-CLI en el CI.
 *
 * Prueba en negativo: un `.po` con el `msgstr` sin índice de plural (el fallo real que esto vigila) hace
 * fallar la comprobación; y un `.mo` que no corresponda a su `.po`, también.
 *
 * Si `msgfmt` no está instalado la comprobación FALLA, con el motivo escrito: un contrato que se salta a sí
 * mismo cuando falta la herramienta no vigila nada.
 *
 * @package ConvocaPublisher\Tests
 */

namespace ConvocaPublisher\Tests;

use PHPUnit\Framework\TestCase;

class CatalogoDeTraduccionTest extends TestCase
{
    /** Dominio del plugin. */
    private const DOMINIO = 'convoca-publisher';

    /**
     * Funciones de traducción de WordPress y en qué argumento va cada cosa.
     *
     * Se enumeran las que se usan en el plugin y las hermanas de la misma familia: si aparece una
     * nueva, se añade aquí (el test avisa mientras tanto con una cadena fuera del `.pot`).
     *
     * @return array<string, array{dominio: int, plural?: int, contexto?: int}>
     */
    private function funciones_traducibles(): array
    {
        return array(
            '__'         => array( 'dominio' => 1 ),
            '_e'         => array( 'dominio' => 1 ),
            'esc_html__' => array( 'dominio' => 1 ),
            'esc_html_e' => array( 'dominio' => 1 ),
            'esc_attr__' => array( 'dominio' => 1 ),
            'esc_attr_e' => array( 'dominio' => 1 ),
            'esc_xml__'  => array( 'dominio' => 1 ),
            'esc_xml_e'  => array( 'dominio' => 1 ),
            '_x'         => array( 'dominio' => 2, 'contexto' => 1 ),
            '_ex'        => array( 'dominio' => 2, 'contexto' => 1 ),
            'esc_html_x' => array( 'dominio' => 2, 'contexto' => 1 ),
            'esc_attr_x' => array( 'dominio' => 2, 'contexto' => 1 ),
            '_n'         => array( 'dominio' => 3, 'plural' => 1 ),
            '_nx'        => array( 'dominio' => 4, 'plural' => 1, 'contexto' => 3 ),
            '_n_noop'    => array( 'dominio' => 2, 'plural' => 1 ),
            '_nx_noop'   => array( 'dominio' => 3, 'plural' => 1, 'contexto' => 2 ),
        );
    }

    /**
     * Raíz del plugin (donde están `languages/` y `composer.json`).
     */
    private function raiz(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * Ficheros de catálogo de una extensión, dentro de `languages/`.
     *
     * @param string $extension po, pot o mo.
     * @return array<int, string> Rutas absolutas.
     */
    private function catalogos(string $extension): array
    {
        return array_values(array_filter((array) glob($this->raiz() . '/languages/*.' . $extension), 'is_file'));
    }

    /**
     * Ejecuta msgfmt y devuelve el código de salida y la salida completa (sin perder el porqué del fallo).
     *
     * @param array<int, string> $argumentos Argumentos, sin el propio `msgfmt`.
     * @return array{0: int, 1: string}
     */
    private function msgfmt(array $argumentos): array
    {
        $comando = 'msgfmt ' . implode(' ', array_map('escapeshellarg', $argumentos)) . ' 2>&1';
        $salida  = [];
        $codigo  = 0;
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- herramienta de compilación en un test, sin entrada de usuario.
        exec($comando, $salida, $codigo);
        return [ $codigo, implode("\n", $salida) ];
    }

    /**
     * Mensajes de un catálogo gettext, con el texto decodificado.
     *
     * Lee también los `msgid` partidos en varias líneas (`msgid ""` y tantas líneas `"…"` como haga
     * falta), que son los que llevan saltos de línea en el texto. La cabecera —el primer `msgid`, que
     * siempre es vacío— no cuenta.
     *
     * @param string $fichero Ruta del `.pot` o `.po`.
     * @return array{msgid: array<string, true>, msgid_plural: array<string, true>}
     */
    private function catalogo(string $fichero): array
    {
        $ids      = array();
        $plurales = array();
        $tipo     = '';
        $texto    = null;
        $primero  = true;

        $cerrar = static function () use (&$ids, &$plurales, &$tipo, &$texto): void {
            if (null === $texto || '' === $texto) {
                return;
            }
            if ('msgid' === $tipo) {
                $ids[$texto] = true;
            } elseif ('msgid_plural' === $tipo) {
                $plurales[$texto] = true;
            }
        };

        foreach ((array) file($fichero, FILE_IGNORE_NEW_LINES) as $linea) {
            if (preg_match('/^(msgid_plural|msgid|msgstr|msgctxt)(?:\[[0-9]+\])? "(.*)"$/', (string) $linea, $m)) {
                $cerrar();
                $tipo  = $m[1];
                $texto = stripcslashes($m[2]);

                if ('msgid' === $tipo && $primero) {
                    $primero = false;
                    $tipo    = 'cabecera';
                }
                continue;
            }

            if (null !== $texto && preg_match('/^"(.*)"$/', (string) $linea, $m)) {
                $texto .= stripcslashes($m[1]);
                continue;
            }

            $cerrar();
            $tipo  = '';
            $texto = null;
        }

        $cerrar();

        return array(
            'msgid'        => $ids,
            'msgid_plural' => $plurales,
        );
    }

    /**
     * Texto de un argumento si es una cadena literal de PHP, o null si no lo es.
     *
     * @param array<int, mixed> $tokens Tokens del argumento.
     */
    private function cadena_literal(array $tokens): ?string
    {
        $utiles = array();

        foreach ($tokens as $token) {
            if (is_array($token) && in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
                continue;
            }
            $utiles[] = $token;
        }

        if (1 !== count($utiles) || ! is_array($utiles[0]) || T_CONSTANT_ENCAPSED_STRING !== $utiles[0][0]) {
            return null;
        }

        $texto    = (string) $utiles[0][1];
        $comilla  = $texto[0];
        $interior = substr($texto, 1, -1);

        if ("'" === $comilla) {
            // En comillas simples PHP solo reconoce `\\` y `\'`.
            return (string) preg_replace_callback(
                '/\\\\([\\\\\'])/',
                static function (array $m): string {
                    return $m[1];
                },
                $interior
            );
        }

        return stripcslashes($interior);
    }

    /**
     * Argumentos de una llamada, partidos por las comas de primer nivel.
     *
     * @param array<int, mixed> $tokens Tokens del fichero.
     * @param int               $abre   Índice del `(` que abre la llamada.
     * @return array<int, array<int, mixed>>
     */
    private function argumentos(array $tokens, int $abre): array
    {
        $args   = array();
        $actual = array();
        $nivel  = 0;
        $total  = count($tokens);

        for ($i = $abre + 1; $i < $total; ++$i) {
            $token = $tokens[$i];
            $texto = is_array($token) ? (string) $token[1] : (string) $token;

            if (in_array($texto, array('(', '[', '{'), true)) {
                ++$nivel;
            }

            if (in_array($texto, array(')', ']', '}'), true)) {
                if (0 === $nivel && ')' === $texto) {
                    $args[] = $actual;
                    return $args;
                }
                --$nivel;
            }

            if (0 === $nivel && ',' === $texto) {
                $args[] = $actual;
                $actual = array();
                continue;
            }

            $actual[] = $token;
        }

        return $args;
    }

    /**
     * Índice del siguiente token que no sea espacio ni comentario.
     *
     * @param array<int, mixed> $tokens Tokens.
     * @param int               $desde  Índice de partida.
     * @param int               $paso   1 hacia delante, -1 hacia atrás.
     */
    private function siguiente_util(array $tokens, int $desde, int $paso): int
    {
        $i = $desde;

        while (isset($tokens[$i]) && is_array($tokens[$i]) && in_array($tokens[$i][0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
            $i += $paso;
        }

        return $i;
    }

    /**
     * Cadenas traducibles con el dominio del plugin que hay en un código PHP.
     *
     * Se usa el analizador de PHP (`token_get_all`), no una expresión regular: así un `__(…)` dentro de
     * un comentario o de una cadena no cuenta, y se ven las llamadas partidas en varias líneas.
     *
     * @param string $codigo Código PHP.
     * @param string $donde  Nombre del fichero, para señalar dónde está cada cadena.
     * @return array{cadenas: array<string, string>, plurales: array<string, string>, sin_comprobar: array<int, string>}
     */
    private function cadenas_de_php(string $codigo, string $donde): array
    {
        $mapa          = $this->funciones_traducibles();
        $cadenas       = array();
        $plurales      = array();
        $sin_comprobar = array();
        $tokens        = token_get_all($codigo);
        $total         = count($tokens);

        for ($i = 0; $i < $total; ++$i) {
            $token = $tokens[$i];

            if (! is_array($token) || T_STRING !== $token[0]) {
                continue;
            }

            $nombre = strtolower((string) $token[1]);

            if (! isset($mapa[$nombre])) {
                continue;
            }

            $abre = $this->siguiente_util($tokens, $i + 1, 1);

            if (! isset($tokens[$abre]) || '(' !== $tokens[$abre]) {
                continue;
            }

            // Una declaración (`function __(`) o un método (`$x->__(`) no son llamadas a traducir.
            $antes = $this->siguiente_util($tokens, $i - 1, -1);

            if (isset($tokens[$antes]) && is_array($tokens[$antes]) && in_array($tokens[$antes][0], array(T_FUNCTION, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW), true)) {
                continue;
            }

            $args    = $this->argumentos($tokens, $abre);
            $config  = $mapa[$nombre];
            $dominio = $this->cadena_literal($args[$config['dominio']] ?? array());
            $linea   = $donde . ':' . $token[2];

            if (self::DOMINIO !== $dominio) {
                $sin_comprobar[] = $linea . ' ' . $nombre . '() sin el dominio del plugin';
                continue;
            }

            $texto = $this->cadena_literal($args[0] ?? array());

            if (null === $texto) {
                $sin_comprobar[] = $linea . ' ' . $nombre . '() con un texto que no es literal';
                continue;
            }

            $cadenas[$texto] = $linea;

            if (isset($config['plural'])) {
                $plural = $this->cadena_literal($args[$config['plural']] ?? array());

                if (null !== $plural) {
                    $plurales[$plural] = $linea;
                }
            }
        }

        return array(
            'cadenas'       => $cadenas,
            'plurales'      => $plurales,
            'sin_comprobar' => $sin_comprobar,
        );
    }

    /**
     * Ficheros PHP del plugin que make-pot recorre: la raíz y `includes/`.
     *
     * @return array<int, string>
     */
    private function ficheros_del_plugin(): array
    {
        $ficheros = array(
            $this->raiz() . '/convoca-publisher.php',
            $this->raiz() . '/uninstall.php',
        );

        $iterador = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->raiz() . '/includes', \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterador as $fichero) {
            if ($fichero->isFile() && 'php' === strtolower($fichero->getExtension())) {
                $ficheros[] = $fichero->getPathname();
            }
        }

        return $ficheros;
    }

    /**
     * Todas las cadenas traducibles del código del plugin.
     *
     * @return array{cadenas: array<string, string>, plurales: array<string, string>, sin_comprobar: array<int, string>}
     */
    private function cadenas_del_codigo(): array
    {
        $total = array(
            'cadenas'       => array(),
            'plurales'      => array(),
            'sin_comprobar' => array(),
        );

        foreach ($this->ficheros_del_plugin() as $fichero) {
            if (! is_file($fichero)) {
                continue;
            }

            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local del propio plugin.
            $codigo   = (string) file_get_contents($fichero);
            $donde    = str_replace($this->raiz() . '/', '', $fichero);
            $extraido = $this->cadenas_de_php($codigo, $donde);

            $total['cadenas']       += $extraido['cadenas'];
            $total['plurales']      += $extraido['plurales'];
            $total['sin_comprobar'] = array_merge($total['sin_comprobar'], $extraido['sin_comprobar']);
        }

        return $total;
    }

    public function test_msgfmt_esta_disponible(): void
    {
        [$codigo, $salida] = $this->msgfmt([ '--version' ]);
        $this->assertSame(
            0,
            $codigo,
            'Sin gettext (msgfmt) este contrato no puede vigilar nada, así que se dice en vez de saltarse: ' . $salida
        );
    }

    public function test_los_catalogos_compilan(): void
    {
        $ficheros = array_merge($this->catalogos('po'), $this->catalogos('pot'));
        $this->assertNotEmpty($ficheros, 'No hay ningún catálogo en languages/: si se han movido, este contrato ya no vigila nada.');

        foreach ($ficheros as $fichero) {
            [$codigo, $salida] = $this->msgfmt([ '-c', '-o', '/dev/null', $fichero ]);
            $this->assertSame(
                0,
                $codigo,
                'msgfmt no compila ' . basename($fichero) . ":\n" . $salida
            );
        }
    }

    public function test_el_mo_corresponde_a_su_po(): void
    {
        foreach ($this->catalogos('po') as $po) {
            $mo = preg_replace('/\.po$/', '.mo', $po);
            $this->assertFileExists(
                $mo,
                'Hay un .po sin su .mo: el catálogo no llegaría al sitio. Regenéralo con msgfmt -o.'
            );

            $temporal = tempnam(sys_get_temp_dir(), 'convoca-mo-');
            [$codigo, $salida] = $this->msgfmt([ '-c', '-o', $temporal, $po ]);
            $this->assertSame(0, $codigo, 'msgfmt no compila ' . basename($po) . ":\n" . $salida);

            $this->assertSame(
                md5_file($temporal),
                md5_file($mo),
                basename($mo) . ' no corresponde a ' . basename($po) . ': se quedó viejo. Regenéralo con msgfmt -o.'
            );
            unlink($temporal);
        }
    }

    public function test_todas_las_cadenas_del_pot_estan_en_el_po(): void
    {
        $pot = $this->catalogo($this->raiz() . '/languages/convoca-publisher.pot');
        $po  = $this->catalogo($this->raiz() . '/languages/convoca-publisher-en_US.po');

        $faltan = array_keys(array_diff_key($pot['msgid'], $po['msgid']));
        $faltan_plural = array_keys(array_diff_key($pot['msgid_plural'], $po['msgid_plural']));

        $this->assertNotEmpty($pot['msgid'], 'el .pot está vacío o no se ha podido leer');
        $this->assertSame(
            array(),
            $faltan,
            'Cadenas del POT sin traducir en el PO: ' . implode(' | ', array_slice($faltan, 0, 5))
        );
        $this->assertSame(
            array(),
            $faltan_plural,
            'Plurales del POT sin traducir en el PO: ' . implode(' | ', array_slice($faltan_plural, 0, 5))
        );
    }

    /**
     * El `.pot` del repo es lo que sale del código: si una cadena traducible del código no está en el
     * `.pot`, esto falla (publisher#157).
     *
     * Antes este contrato solo miraba dentro de `languages/`, así que una cadena `__()` nueva en el
     * código sin regenerar el catálogo pasaba sin que nada lo dijera.
     */
    public function test_todas_las_cadenas_del_codigo_estan_en_el_pot(): void
    {
        $codigo = $this->cadenas_del_codigo();
        $pot    = $this->catalogo($this->raiz() . '/languages/convoca-publisher.pot');

        // Sanidad del propio escáner: si no ve el código, no vigila nada.
        $this->assertGreaterThan(500, count($codigo['cadenas']), 'el escáner de cadenas no está viendo el código');
        $this->assertNotEmpty($pot['msgid'], 'el .pot está vacío o no se ha podido leer');

        $faltan = array_diff_key($codigo['cadenas'], $pot['msgid']);

        $detalle = array();
        foreach (array_slice($faltan, 0, 10, true) as $texto => $donde) {
            $detalle[] = '[' . $donde . '] ' . str_replace("\n", '\\n', (string) $texto);
        }

        $this->assertSame(
            array(),
            array_keys($faltan),
            "Cadenas del código que no están en languages/convoca-publisher.pot (regenera con `wp i18n make-pot`):\n"
                . implode("\n", $detalle)
        );

        $faltan_plural = array_diff_key($codigo['plurales'], $pot['msgid_plural']);
        $detalle_plural = array();
        foreach (array_slice($faltan_plural, 0, 10, true) as $texto => $donde) {
            $detalle_plural[] = '[' . $donde . '] ' . str_replace("\n", '\\n', (string) $texto);
        }

        $this->assertSame(
            array(),
            array_keys($faltan_plural),
            "Plurales del código que no están en languages/convoca-publisher.pot:\n" . implode("\n", $detalle_plural)
        );

        $this->assertSame(
            array(),
            $codigo['sin_comprobar'],
            'Llamadas de traducción que el escáner no puede comprobar (dominio o texto no literales): '
                . implode(' | ', $codigo['sin_comprobar'])
        );
    }

    /**
     * Prueba en negativo del guardián: una cadena nueva en el código se ve, y no está en el `.pot`.
     */
    public function test_el_guardian_ve_una_cadena_nueva_que_no_esta_en_el_pot(): void
    {
        $codigo = $this->cadenas_de_php(
            "<?php\necho esc_html__( 'Cadena nueva de prueba sin pot ni po', 'convoca-publisher' );\n",
            'prueba.php'
        );
        $pot = $this->catalogo($this->raiz() . '/languages/convoca-publisher.pot');

        $this->assertArrayHasKey('Cadena nueva de prueba sin pot ni po', $codigo['cadenas'], 'el escáner la ve');
        $this->assertArrayNotHasKey(
            'Cadena nueva de prueba sin pot ni po',
            $pot['msgid'],
            'y el .pot del repo no la tiene: el guardián fallaría'
        );
    }

    /**
     * El escáner no se traga comentarios, cadenas, otros dominios ni textos no literales.
     */
    public function test_el_escáner_ignora_lo_que_no_es_una_llamada_con_texto_literal(): void
    {
        $codigo = $this->cadenas_de_php(
            "<?php\n"
                . "// __( 'en un comentario', 'convoca-publisher' );\n"
                . "\$texto = \"__( 'dentro de una cadena', 'convoca-publisher' )\";\n"
                . "__( 'otro dominio', 'otro-texto' );\n"
                . "\$clase->__( 'llamada a un método', 'convoca-publisher' );\n"
                . "__(\$variable, 'convoca-publisher' );\n",
            'prueba.php'
        );

        $this->assertSame(array(), $codigo['cadenas']);
        $this->assertCount(2, $codigo['sin_comprobar'], 'el dominio de otro plugin y el texto no literal se apuntan');
    }

    /**
     * El guardián entiende los `msgid` partidos en varias líneas (los que llevan saltos de línea).
     */
    public function test_el_catalogo_lee_los_msgid_de_varias_lineas(): void
    {
        $pot = $this->catalogo($this->raiz() . '/languages/convoca-publisher.pot');
        $mensaje = "La entrada «%1\$s» no ha salido después de %2\$d intentos.\n";

        $encontrado = false;
        foreach (array_keys($pot['msgid']) as $msgid) {
            if (str_starts_with((string) $msgid, $mensaje)) {
                $encontrado = true;
                break;
            }
        }

        $this->assertTrue($encontrado, 'un msgid con saltos de línea está en el .pot y se lee entero');
    }

    public function test_el_pot_apunta_al_soporte_del_plugin(): void
    {
        $pot = (string) file_get_contents($this->raiz() . '/languages/convoca-publisher.pot');

        $this->assertStringNotContainsString('pub-src2', $pot, 'el slug pub-src2 no es el del plugin');
        $this->assertStringContainsString('Report-Msgid-Bugs-To: https://getconvoca.app', $pot);
    }

    public function test_el_paquete_excluye_la_documentacion_interna(): void
    {
        $dist = (string) file_get_contents($this->raiz() . '/.distignore');

        $this->assertMatchesRegularExpression('/^\.hermes\/$/m', $dist, '.hermes/ no puede viajar en el paquete');
        $this->assertMatchesRegularExpression('/^bin\/$/m', $dist, 'bin/ no puede viajar en el paquete');
    }
}
