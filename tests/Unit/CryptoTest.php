<?php

namespace ConvocaPublisher\Tests;

use ConvocaPublisher\Crypto;
use PHPUnit\Framework\TestCase;

class CryptoTest extends TestCase
{
    /**
     * @test
     * encrypt produces different, non-empty output.
     */
    public function testEncryptProducesDifferentNonEmptyOutput(): void
    {
        $plaintext = 'my_secret_token_12345';

        $encrypted = Crypto::encrypt($plaintext);

        $this->assertNotEmpty($encrypted, 'Encrypted output should not be empty.');
        $this->assertNotEquals($plaintext, $encrypted, 'Encrypted output must differ from plaintext.');
    }

    /**
     * El filtro genérico pasa ( valor, opción, valor_anterior ): el nombre va SEGUNDO.
     */
    public function test_encrypt_on_save_cifra_con_el_orden_de_wordpress(): void
    {
        $GLOBALS['_cp_test_filters'] = [];
        add_filter('pre_update_option', [Crypto::class, 'encrypt_on_save'], 10, 2);

        $guardado = apply_filters('pre_update_option', 'secreto-de-prueba', 'convoca_publisher_x_token', array('viejo'));

        $this->assertIsString($guardado);
        $this->assertStringStartsWith('convoca_publisher_enc:', $guardado, 'el token tiene que salir cifrado');
        $this->assertSame(
            'secreto-de-prueba',
            Crypto::decrypt(substr($guardado, strlen('convoca_publisher_enc:'))),
            'y tiene que poder descifrarse'
        );
    }

    /**
     * Regresión de 1.24.0: con el valor anterior (un array) en tercer lugar, el guardado no
     * puede lanzar un TypeError ni dejar la opción ajena sin tocar.
     */
    public function test_un_valor_anterior_array_no_tumba_el_guardado(): void
    {
        $resultado = Crypto::encrypt_on_save(array('a' => 1), 'otra_opcion_cualquiera', array('viejo' => true));

        $this->assertSame(array('a' => 1), $resultado);
    }

    /**
     * El registro tiene que aceptar dos argumentos: con tres, el tercero no es la opción.
     */
    public function test_el_hook_se_registra_con_dos_argumentos(): void
    {
        $plugin = file_get_contents(__DIR__ . '/../../includes/class-plugin.php');

        $this->assertMatchesRegularExpression(
            "/add_action\(\s*'pre_update_option'\s*,\s*array\(\s*Crypto::class\s*,\s*'encrypt_on_save'\s*\)\s*,\s*10\s*,\s*2\s*\)/",
            (string) $plugin,
            'WordPress pasa la opción como SEGUNDO argumento'
        );
    }

    /**
     * Los secretos (client_secret) se cifran igual que los tokens.
     */
    public function test_un_secreto_tambien_se_cifra(): void
    {
        $guardado = Crypto::encrypt_on_save('client-secret', 'convoca_publisher_gmb_client_secret');

        $this->assertStringStartsWith('convoca_publisher_enc:', (string) $guardado);
    }

    /**
     * La lista de opciones secretas cubre todo lo que el plugin guarda como token o secreto.
     *
     * Antes el guardado cifraba por sufijo y la lectura solo las de una lista: `api_bearer_token`
     * y `x_token` quedaban cifradas y nunca se descifraban (publisher#63).
     */
    public function test_la_lista_cubre_las_opciones_cifradas(): void
    {
        $lista = Crypto::opciones_secretas();

        foreach (['convoca_publisher_api_bearer_token', 'convoca_publisher_x_token'] as $clave) {
            $this->assertContains($clave, $lista, 'se cifra al guardar y se descifra al leer');
        }

        // Cifrar y descifrar usan la misma lista: una opción fuera de ella se guarda en claro.
        $this->assertStringStartsWith('convoca_publisher_enc:', (string) Crypto::encrypt_on_save('x', 'convoca_publisher_api_bearer_token'));
        $this->assertSame('x', Crypto::encrypt_on_save('x', 'convoca_publisher_opcion_normal'));
    }

    /**
     * Lo ya cifrado con la clave antigua se sigue leyendo.
     */
    public function test_descifra_con_la_clave_antigua(): void
    {
        $antigua = hash('sha256', wp_salt('auth') . wp_salt('secure_auth'), true);
        update_option('convoca_publisher_encryption_key', base64_encode($antigua));

        $iv = random_bytes(12);
        $tag = '';
        $cifrado = openssl_encrypt('token-viejo', 'aes-256-gcm', $antigua, OPENSSL_RAW_DATA, $iv, $tag, '', 16);

        $this->assertSame('token-viejo', Crypto::decrypt(base64_encode($iv . $tag . $cifrado)), 'los tokens ya guardados siguen valiendo');

        delete_option('convoca_publisher_encryption_key');
    }

    /**
     * Si no se puede descifrar, no se devuelve el texto cifrado como si fuera el token.
     */
    public function test_un_valor_ilegible_no_se_devuelve_como_token(): void
    {
        delete_option('convoca_publisher_encryption_key');

        $iv = random_bytes(12);
        $tag = str_repeat('0', 16);
        $basura = base64_encode($iv . $tag . 'no-es-un-token');

        $this->assertSame('', Crypto::decrypt($basura), 'mejor vacío que basura enviada a la red social');
    }

    /**
     * @test
     * decrypt(encrypt(x)) === x (roundtrip).
     */
    public function testDecryptEncryptRoundtrip(): void
    {
        $testCases = [
            'simple_ascii',
            'UTF-8: áéíóú ñ € —',
            'mixed with numbers 12345',
            'special !@#$%^&*()_+{}|:"<>?',
            'long_string_' . str_repeat('a', 500),
            'a',           // single char
            '   spaced  ', // leading/trailing spaces
        ];

        foreach ($testCases as $original) {
            $encrypted = Crypto::encrypt($original);
            $decrypted = Crypto::decrypt($encrypted);

            $this->assertSame(
                $original,
                $decrypted,
                "Roundtrip failed for input: {$original}"
            );
        }
    }

    /**
     * @test
     * encrypt returns different ciphertexts for the same plaintext
     * due to random IV (non-deterministic encryption).
     */
    public function testEncryptIsNonDeterministic(): void
    {
        $plaintext = 'same_input_twice';

        $cipher1 = Crypto::encrypt($plaintext);
        $cipher2 = Crypto::encrypt($plaintext);

        $this->assertNotEquals(
            $cipher1,
            $cipher2,
            'Two encryptions of the same plaintext should produce different ciphertexts (random IV).'
        );
    }

    /**
     * @test
     * decrypt of plain text returns original (graceful degradation).
     */
    public function testDecryptPlainTextReturnsOriginal(): void
    {
        $plain = 'this is never encrypted, just plain text';

        $result = Crypto::decrypt($plain);

        $this->assertSame($plain, $result, 'Decrypting plain text should return the original string.');
    }

    /**
     * @test
     * encrypt / decrypt empty string.
     */
    public function testEncryptDecryptEmptyString(): void
    {
        // Encrypt empty string
        $encrypted = Crypto::encrypt('');
        $this->assertNotEmpty($encrypted, 'Encrypting empty string should still produce output (IV + tag + no ciphertext).');

        // Roundtrip
        $decrypted = Crypto::decrypt($encrypted);
        $this->assertSame('', $decrypted, 'Decrypting encrypted empty string should return empty string.');

        // Decrypt plain empty string
        $this->assertSame('', Crypto::decrypt(''), 'Decrypting plain empty string should return empty string.');
    }

    /**
     * @test
     * decrypt invalid base64 returns original.
     */
    public function testDecryptInvalidBase64ReturnsOriginal(): void
    {
        $invalidBase64Cases = [
            '!!!not-valid-base64!!!',
            '{}[]',
            '====',
            "with\nnewline",
            'convoca_publisher_enc:' . base64_encode('real-looking-but-not-encrypted'),
        ];

        foreach ($invalidBase64Cases as $input) {
            $result = Crypto::decrypt($input);
            $this->assertSame(
                $input,
                $result,
                "Decrypting invalid base64 '{$input}' should return the original string."
            );
        }
    }

    /**
     * @test
     * decrypt too-short data returns original.
     * Minimum valid encrypted payload = IV(12) + tag(16) = 28 bytes.
     * So anything less than 28 bytes after base64 decode should be returned as-is.
     */
    public function testDecryptTooShortDataReturnsOriginal(): void
    {
        // Base64 of 1, 10, and 27 bytes (all less than 28)
        $tooShortCases = [
            base64_encode('x'),                          // 1 byte
            base64_encode(str_repeat('a', 10)),          // 10 bytes
            base64_encode(str_repeat('b', 27)),          // 27 bytes (just under the 28-byte threshold)
        ];

        foreach ($tooShortCases as $input) {
            $result = Crypto::decrypt($input);
            $this->assertSame(
                $input,
                $result,
                "Decrypting too-short data should return the original string: {$input}"
            );
        }
    }

    /**
     * @test
     * Un valor cifrado ilegible no se devuelve tal cual como si fuera el token.
     *
     * Antes se devolvía el texto cifrado y el canal lo mandaba a la red social: el fallo era
     * invisible (publisher#39). Ahora se devuelve vacío, que el canal lee como «sin credencial».
     */
    public function testDecryptGarbageWithMinimumLengthReturnsEmpty(): void
    {
        $basura = base64_encode(str_repeat("\x00", 28));

        $this->assertSame('', Crypto::decrypt($basura));
    }

    /**
     * @test
     * encrypt_on_save only encrypts token options.
     */
    public function testEncryptOnSaveOnlyEncryptsTokenOptions(): void
    {
        $value = 'sensitive-data-here';

        // Plugin token options ending in _token should be prefixed.
        $result = Crypto::encrypt_on_save($value, 'convoca_publisher_facebook_token');
        $this->assertStringStartsWith('convoca_publisher_enc:', $result);
        $this->assertNotEquals($value, $result);

        // Plugin options ending in _bearer_token should be prefixed.
        $result2 = Crypto::encrypt_on_save($value, 'convoca_publisher_api_bearer_token');
        $this->assertStringStartsWith('convoca_publisher_enc:', $result2);

        // Non-token options should NOT be modified
        $result3 = Crypto::encrypt_on_save($value, 'some_other_option');
        $this->assertSame($value, $result3);
    }

    /**
     * @test
     * encrypt_on_save gracefully handles non-strings.
     */
    public function testEncryptOnSaveHandlesNonStrings(): void
    {
        $this->assertSame(42, Crypto::encrypt_on_save(42, 'my_token'));
        $this->assertSame([], Crypto::encrypt_on_save([], 'my_token'));
        $this->assertNull(Crypto::encrypt_on_save(null, 'my_token'));
    }

    /**
     * @test
     * encrypt_on_save skips empty values and already-prefixed values.
     */
    public function testEncryptOnSaveSkipsEmptyAndAlreadyPrefixed(): void
    {
        // Empty value
        $this->assertSame('', Crypto::encrypt_on_save('', 'my_token'));

        // Already prefixed
        $already = 'convoca_publisher_enc:some_already_encrypted_data';
        $this->assertSame($already, Crypto::encrypt_on_save($already, 'my_token'));
    }

    /**
     * @test
     * decrypt_on_load only decrypts convoca_publisher_enc: prefixed values.
     */
    public function testDecryptOnLoadRoundtrip(): void
    {
        $original = 'my_sensitive_bearer_token_value';

        // Simulate save -> load roundtrip
        $saved = Crypto::encrypt_on_save($original, 'facebook_token');
        $loaded = Crypto::decrypt_on_load($saved, 'facebook_token');

        $this->assertSame($original, $loaded);

        // Non-prefixed values pass through unchanged
        $this->assertSame('plain_text', Crypto::decrypt_on_load('plain_text', 'some_option'));

        // Non-string pass through
        $this->assertSame(123, Crypto::decrypt_on_load(123, 'facebook_token'));
    }
}
