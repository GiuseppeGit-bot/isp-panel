<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('relay:generate-keys {--force : Sovrascrive una coppia di chiavi esistente}')]
#[Description('Genera la coppia RSA usata per cifrare i report sul relay cloud')]
class GenerateRelayKeys extends Command
{
    public function handle(): int
    {
        $directory = storage_path('app/relay');
        $privatePath = $directory.'/private.pem';
        $publicPath = $directory.'/public.pem';
        if (! $this->option('force') && (is_file($privatePath) || is_file($publicPath))) {
            $this->error('Le chiavi relay esistono già. Usa --force solo per sostituirle consapevolmente.');

            return self::FAILURE;
        }

        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            $this->error('Impossibile creare la directory delle chiavi relay.');

            return self::FAILURE;
        }

        $opensslOptions = [
            'private_key_bits' => 3072,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];
        $bundledOpenSslConfig = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (is_file($bundledOpenSslConfig)) {
            $opensslOptions['config'] = $bundledOpenSslConfig;
        }
        $key = openssl_pkey_new($opensslOptions);
        if ($key === false || ! openssl_pkey_export($key, $privateKey, null, $opensslOptions)) {
            $this->error('Generazione della chiave privata relay fallita.');

            return self::FAILURE;
        }

        $details = openssl_pkey_get_details($key);
        if ($details === false || blank($details['key'] ?? null)) {
            $this->error('Generazione della chiave pubblica relay fallita.');

            return self::FAILURE;
        }

        file_put_contents($privatePath, $privateKey, LOCK_EX);
        file_put_contents($publicPath, $details['key'], LOCK_EX);
        @chmod($privatePath, 0600);
        @chmod($publicPath, 0644);

        $this->info('Chiavi relay generate. La privata resta soltanto nel gestionale locale.');
        $this->line('RELAY_PRIVATE_KEY_PATH='.$privatePath);
        $this->line('RELAY_PUBLIC_KEY_PATH='.$publicPath);

        return self::SUCCESS;
    }
}
