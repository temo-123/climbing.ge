<?php

namespace Tests\Unit;

use App\Services\Payment\KeepzCrypto;
use App\Services\Payment\KeepzGateway;
use phpseclib3\Crypt\RSA;
use Tests\TestCase;

/** Keepz hybrid encryption (AES-256-CBC + RSA-OAEP-SHA256) — format per developers.keepz.me. */
class KeepzCryptoTest extends TestCase
{
    private static ?RSA\PrivateKey $key = null;

    private function key(): RSA\PrivateKey
    {
        return self::$key ??= RSA::createKey(2048);
    }

    public function test_round_trip(): void
    {
        $payload = ['amount' => 140.5, 'integratorOrderId' => '3fa85f64-5717-4562-b3fc-2c963f66afa6', 'note' => 'ქართული ტექსტი'];

        $env = KeepzCrypto::encrypt($payload, $this->key()->getPublicKey()->toString('PKCS8'));

        $this->assertTrue($env['aes']);
        $this->assertSame($payload, KeepzCrypto::decrypt($env, $this->key()->toString('PKCS8')));
    }

    public function test_envelope_matches_the_documented_format(): void
    {
        $env = KeepzCrypto::encrypt(['a' => 1], $this->key()->getPublicKey()->toString('PKCS8'));

        // encryptedKeys = RSA-OAEP(SHA-256, MGF1 SHA-256) of "base64(key).base64(iv)"
        $plain = $this->key()->withPadding(RSA::ENCRYPTION_OAEP)->withHash('sha256')->withMGFHash('sha256')
            ->decrypt(base64_decode($env['encryptedKeys']));
        [$k, $iv] = explode('.', $plain);
        $this->assertSame(32, strlen(base64_decode($k)), 'AES-256 key');
        $this->assertSame(16, strlen(base64_decode($iv)), '128-bit IV');

        $json = openssl_decrypt(base64_decode($env['encryptedData']), 'AES-256-CBC', base64_decode($k), OPENSSL_RAW_DATA, base64_decode($iv));
        $this->assertSame('{"a":1}', $json);
    }

    public function test_fresh_key_and_iv_every_time(): void
    {
        $pub = $this->key()->getPublicKey()->toString('PKCS8');
        $this->assertNotSame(KeepzCrypto::encrypt(['a' => 1], $pub)['encryptedData'], KeepzCrypto::encrypt(['a' => 1], $pub)['encryptedData']);
    }

    public function test_wrong_private_key_throws(): void
    {
        $env = KeepzCrypto::encrypt(['a' => 1], $this->key()->getPublicKey()->toString('PKCS8'));

        $this->expectException(\RuntimeException::class);
        KeepzCrypto::decrypt($env, RSA::createKey(2048)->toString('PKCS8'));
    }

    public function test_sha1_mgf_setting_is_honoured(): void
    {
        config(['services.keepz.rsa_mgf1_hash' => 'sha1']);
        $env = KeepzCrypto::encrypt(['a' => 1], $this->key()->getPublicKey()->toString('PKCS8'));

        $plain = $this->key()->withPadding(RSA::ENCRYPTION_OAEP)->withHash('sha256')->withMGFHash('sha1')
            ->decrypt(base64_decode($env['encryptedKeys']));
        $this->assertStringContainsString('.', $plain);
    }

    public function test_keys_load_from_pem_escaped_pem_or_file(): void
    {
        $pem = $this->key()->toString('PKCS8');
        $this->assertSame($pem, KeepzGateway::loadKey($pem));
        $this->assertSame($pem, KeepzGateway::loadKey(str_replace("\n", '\n', $pem)), '.env one-liner with \n');

        $file = tempnam(sys_get_temp_dir(), 'kz');
        file_put_contents($file, $pem . "\n");
        $this->assertSame($pem, KeepzGateway::loadKey($file));
        unlink($file);

        $this->assertSame('', KeepzGateway::loadKey('storage/keepz/definitely-missing.pem'));
        $this->assertSame('', KeepzGateway::loadKey(null));
    }
}
