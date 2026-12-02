<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Creates the RSA key pair the login form encrypts passwords with
 * (LoginRsaService). The files live in storage/app/keys, which git ignores.
 */
class LoginGenerateKeys extends Command
{
    protected $signature = 'auth:login-keys {--force : Replace an existing key pair}';
    protected $description = 'Generate the RSA key pair used to encrypt login passwords';

    public function handle()
    {
        $private = config('auth.login_rsa.private_key');
        $public = config('auth.login_rsa.public_key');

        if (file_exists($private) && !$this->option('force')) {
            $this->error("{$private} already exists. Use --force to replace it.");
            return 1;
        }

        $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if (!$res || !openssl_pkey_export($res, $private_pem)) {
            $this->error('OpenSSL could not create the key: ' . openssl_error_string());
            return 1;
        }
        $public_pem = openssl_pkey_get_details($res)['key'];

        foreach ([dirname($private), dirname($public)] as $dir) {
            if (!is_dir($dir)) mkdir($dir, 0750, true);
        }
        file_put_contents($private, $private_pem);
        file_put_contents($public, $public_pem);
        @chmod($private, 0640);
        @chmod($public, 0644);

        $this->info("Login key pair written to {$private} and {$public}.");
        $this->line('Web clients pick up the new public key automatically (GET /api/login/public_key).');
        $this->line('Make sure the web server user can read the private key (e.g. chown www-data).');
        return 0;
    }
}
