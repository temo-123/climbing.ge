<?php

namespace App\Services\Payment;

use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Crypt\RSA;

/**
 * Keepz hybrid encryption (developers.keepz.me → eCommerce → Encryption guide):
 *
 *   encryptedData = base64( AES-256-CBC(json, key, iv) )
 *   encryptedKeys = base64( RSA-OAEP-SHA256-MGF1-SHA256( base64(key) . "." . base64(iv) ) )
 *
 * Requests are sealed with Keepz's public key; responses come back sealed with
 * ours and are opened with our private key. phpseclib is needed because PHP's
 * openssl_* only does OAEP with SHA-1.
 */
class KeepzCrypto
{
    /** @return array{encryptedData: string, encryptedKeys: string, aes: true} */
    public static function encrypt(array $payload, string $publicKeyPem): array
    {
        $key = random_bytes(32);
        $iv  = random_bytes(16);

        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new \RuntimeException('Keepz: payload is not JSON-encodable: ' . json_last_error_msg());
        }

        $data = openssl_encrypt($json, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        if ($data === false) {
            throw new \RuntimeException('Keepz: AES encryption failed');
        }

        $keys = self::rsa($publicKeyPem)->encrypt(base64_encode($key) . '.' . base64_encode($iv));

        return [
            'encryptedData' => base64_encode($data),
            'encryptedKeys' => base64_encode($keys),
            'aes'           => true,
        ];
    }

    /** Opens an {encryptedData, encryptedKeys} envelope → decoded JSON array. */
    public static function decrypt(array $envelope, string $privateKeyPem): array
    {
        $data = $envelope['encryptedData'] ?? null;
        $keys = $envelope['encryptedKeys'] ?? null;
        if (!is_string($data) || !is_string($keys)) {
            throw new \RuntimeException('Keepz: envelope is missing encryptedData / encryptedKeys');
        }

        try {
            $sealed = self::rsa($privateKeyPem)->decrypt(base64_decode($keys));
        } catch (\Throwable $e) {
            throw new \RuntimeException('Keepz: RSA decryption failed (wrong private key?): ' . $e->getMessage(), 0, $e);
        }
        if (!is_string($sealed) || !str_contains($sealed, '.')) {
            throw new \RuntimeException('Keepz: RSA decryption failed (wrong private key?)');
        }

        [$k, $i] = explode('.', $sealed, 2);
        $json = openssl_decrypt(base64_decode($data), 'AES-256-CBC', base64_decode($k), OPENSSL_RAW_DATA, base64_decode($i));
        if ($json === false) {
            throw new \RuntimeException('Keepz: AES decryption failed');
        }

        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Keepz: decrypted data is not JSON');
        }

        return $decoded;
    }

    /** Throws when the PEM can't be loaded as an RSA key. */
    public static function assertKey(string $pem): void
    {
        self::rsa($pem);
    }

    private static function rsa(string $pem)
    {
        $key = PublicKeyLoader::load($pem);
        if (!$key instanceof RSA) {
            throw new \RuntimeException('Keepz: key is not an RSA key');
        }
        // Docs: RSA/ECB/OAEPWithSHA-256AndMGF1Padding — MGF1 digest must match Keepz's side
        $mgf = strtolower((string) config('services.keepz.rsa_mgf1_hash', 'sha256')) === 'sha1' ? 'sha1' : 'sha256';
        return $key->withPadding(RSA::ENCRYPTION_OAEP)->withHash('sha256')->withMGFHash($mgf);
    }
}
