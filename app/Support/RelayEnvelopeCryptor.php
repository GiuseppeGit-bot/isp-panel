<?php

namespace App\Support;

use RuntimeException;

class RelayEnvelopeCryptor
{
    /** @param array{version:int,wrapped_key:string,nonce:string,ciphertext:string} $envelope */
    public function decryptString(array $envelope): string
    {
        if (($envelope['version'] ?? null) !== 1) {
            throw new RuntimeException('Versione busta relay non supportata.');
        }

        $privateKeyPath = (string) config('services.relay.private_key_path');
        if ($privateKeyPath === '' || ! is_file($privateKeyPath)) {
            throw new RuntimeException('Chiave privata relay non configurata.');
        }

        $privateKey = openssl_pkey_get_private(
            file_get_contents($privateKeyPath),
            (string) config('services.relay.private_key_passphrase'),
        );
        if ($privateKey === false) {
            throw new RuntimeException('Chiave privata relay non valida.');
        }

        $wrappedKey = $this->decode($envelope['wrapped_key'] ?? '');
        $nonce = $this->decode($envelope['nonce'] ?? '');
        $encrypted = $this->decode($envelope['ciphertext'] ?? '');
        if (strlen($nonce) !== 12 || strlen($encrypted) <= 16) {
            throw new RuntimeException('Busta relay non valida.');
        }

        $symmetricKey = '';
        if (! openssl_private_decrypt($wrappedKey, $symmetricKey, $privateKey, OPENSSL_PKCS1_OAEP_PADDING)) {
            throw new RuntimeException('Impossibile decifrare la chiave del report.');
        }

        $tag = substr($encrypted, -16);
        $ciphertext = substr($encrypted, 0, -16);
        $plaintext = openssl_decrypt(
            $ciphertext,
            'aes-256-gcm',
            $symmetricKey,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
        );
        if ($plaintext === false) {
            throw new RuntimeException('Integrità del report relay non valida.');
        }

        return $plaintext;
    }

    private function decode(string $value): string
    {
        $decoded = base64_decode($value, true);
        if ($decoded === false) {
            throw new RuntimeException('Codifica base64 relay non valida.');
        }

        return $decoded;
    }
}
