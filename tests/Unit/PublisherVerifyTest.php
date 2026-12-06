<?php

namespace ConvocaPublisher\Tests;

use PHPUnit\Framework\TestCase;

class PublisherVerifyTest extends TestCase
{
    public function testFacebookVerifyWithoutTokenReturnsError(): void
    {
        $channel = new \ConvocaPublisher\Channels\Facebook();
        $result = $channel->verify_connection();

        $this->assertIsArray($result);
        $this->assertArrayHasKey('success', $result);
        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('message', $result);
        $this->assertNotEmpty($result['message']);
    }

    /**
     * El token de Facebook viaja en la cabecera, no en la URL (publisher#93).
     */
    public function testFacebookVerifyMandaElTokenEnLaCabecera(): void
    {
        $GLOBALS['_cp_test_options']['convoca_publisher_facebook_token']   = 'EAAG-token-con-caracteres+raros';
        $GLOBALS['_cp_test_options']['convoca_publisher_facebook_page_id'] = '1234567890';
        $GLOBALS['_cp_test_http'] = array();
        $GLOBALS['_cp_test_http_queue'] = array(
            array('response' => array('code' => 200), 'body' => '{"name":"Mi página"}'),
        );

        $resultado = (new \ConvocaPublisher\Channels\Facebook())->verify_connection();

        $this->assertTrue($resultado['success']);

        $llamada = $GLOBALS['_cp_test_http'][0];
        $this->assertStringNotContainsString('EAAG-token', (string) $llamada['url'], 'el token no va en la URL');
        $this->assertSame('Bearer EAAG-token-con-caracteres+raros', $llamada['args']['headers']['Authorization'] ?? '');
    }

    public function testTelegramVerifyWithoutTokenReturnsError(): void
    {
        $channel = new \ConvocaPublisher\Channels\Telegram();
        $result = $channel->verify_connection();

        $this->assertIsArray($result);
        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('message', $result);
        $this->assertNotEmpty($result['message']);
    }

    public function testLinkedInVerifyWithoutTokenReturnsError(): void
    {
        $channel = new \ConvocaPublisher\Channels\Linkedin();
        $result = $channel->verify_connection();

        $this->assertIsArray($result);
        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('message', $result);
        $this->assertNotEmpty($result['message']);
    }

    public function testTwitterVerifyWithoutTokenReturnsError(): void
    {
        $channel = new \ConvocaPublisher\Channels\Twitter();
        $result = $channel->verify_connection();

        $this->assertIsArray($result);
        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('message', $result);
        $this->assertNotEmpty($result['message']);
    }

    public function testTikTokVerifyWithoutTokenReturnsError(): void
    {
        $channel = new \ConvocaPublisher\Channels\Tiktok();
        $result = $channel->verify_connection();

        $this->assertIsArray($result);
        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('message', $result);
        $this->assertNotEmpty($result['message']);
    }

    public function testGMBVerifyWithoutTokenReturnsError(): void
    {
        $channel = new \ConvocaPublisher\Channels\Googlemybusiness();
        $result = $channel->verify_connection();

        $this->assertIsArray($result);
        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('message', $result);
        $this->assertNotEmpty($result['message']);
    }

    public function testMastodonVerifyWithoutTokenReturnsError(): void
    {
        $channel = new \ConvocaPublisher\Channels\Mastodon();
        $result = $channel->verify_connection();

        $this->assertIsArray($result);
        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('message', $result);
        $this->assertNotEmpty($result['message']);
    }
}
