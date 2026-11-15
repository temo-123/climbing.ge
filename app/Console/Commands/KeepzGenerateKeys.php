<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use phpseclib3\Crypt\RSA;

/**
 * Creates OUR RSA key pair for Keepz (docs/KEEPZ_PAYMENT_SETUP.md, Step 3):
 * Keepz encrypts its responses with our public key, we decrypt them with the
 * private key. Only needed when Keepz asks for your public key — if they hand
 * you a ready key pair, save theirs instead.
 */
class KeepzGenerateKeys extends Command
{
    protected $signature   = 'app:keepz-generate-keys {--force : Overwrite an existing key pair} {--bits=2048}';
    protected $description = 'Generate the RSA key pair for Keepz (storage/keepz/private.pem + public.pem)';

    public function handle(): int
    {
        $dir     = storage_path('keepz');
        $private = $dir . '/private.pem';
        $public  = $dir . '/public.pem';

        if (file_exists($private) && !$this->option('force')) {
            $this->error("{$private} already exists. Use --force to replace it (Keepz must then get the new public key).");
            return self::FAILURE;
        }

        if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
            $this->error("Could not create {$dir}");
            return self::FAILURE;
        }

        $key = RSA::createKey((int) $this->option('bits'));
        file_put_contents($private, $key->toString('PKCS8'));
        file_put_contents($public, $key->getPublicKey()->toString('PKCS8'));
        chmod($private, 0600);
        chmod($public, 0644);

        $this->info('Key pair created:');
        $this->line("  private: {$private}   ← keep secret, never commit");
        $this->line("  public:  {$public}    ← send this file to Keepz");
        $this->newLine();
        $this->line('Keepz\'s OWN public key (they send it to you) goes to storage/keepz/keepz_public.pem.');

        return self::SUCCESS;
    }
}
