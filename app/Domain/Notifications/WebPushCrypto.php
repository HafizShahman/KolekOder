<?php

namespace App\Domain\Notifications;

use RuntimeException;

/**
 * Web Push message encryption (RFC 8291, aes128gcm) and VAPID signing
 * (RFC 8292) with PHP's openssl, on P-256. Keys are base64url: public keys
 * are the 65-byte uncompressed point, private keys the 32-byte scalar.
 */
class WebPushCrypto
{
    private const SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    /**
     * Encrypt a payload for one subscription. `$salt` and `$serverKeys`
     * (['public' => raw65, 'private' => raw32]) are only passed by tests.
     */
    public static function encrypt(string $payload, string $uaPublicB64, string $authB64, ?string $salt = null, ?array $serverKeys = null): string
    {
        $uaPublic = self::b64d($uaPublicB64);
        $auth = self::b64d($authB64);
        if (strlen($uaPublic) !== 65 || strlen($auth) !== 16) {
            throw new RuntimeException('Invalid subscription keys.');
        }

        $salt ??= random_bytes(16);
        $server = $serverKeys ?? self::newKeyPair();

        $shared = openssl_pkey_derive(self::publicPem($uaPublic), self::privatePem($server['private'], $server['public']));
        if ($shared === false) {
            throw new RuntimeException('ECDH failed.');
        }

        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$uaPublic.$server['public'], $auth);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);

        $cipher = openssl_encrypt($payload."\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);

        return $salt.pack('N', 4096).chr(65).$server['public'].$cipher.$tag;
    }

    /** The Authorization header value for a push service origin. */
    public static function vapidHeader(string $audience, string $subject, string $publicB64, string $privateB64, int $expiresAt): string
    {
        $public = self::b64d($publicB64);
        $input = self::b64e(json_encode(['typ' => 'JWT', 'alg' => 'ES256']))
            .'.'.self::b64e(json_encode(['aud' => $audience, 'exp' => $expiresAt, 'sub' => $subject], JSON_UNESCAPED_SLASHES));

        if (! openssl_sign($input, $der, self::privatePem(self::b64d($privateB64), $public), OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('VAPID signing failed.');
        }

        return 'vapid t='.$input.'.'.self::b64e(self::derToRaw($der)).', k='.self::b64e($public);
    }

    /** @return array{public: string, private: string} base64url */
    public static function generateVapidKeys(): array
    {
        $pair = self::newKeyPair();

        return ['public' => self::b64e($pair['public']), 'private' => self::b64e($pair['private'])];
    }

    /** @return array{public: string, private: string} raw bytes */
    private static function newKeyPair(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $ec = openssl_pkey_get_details($key)['ec'];

        return [
            'public' => "\x04".self::pad($ec['x']).self::pad($ec['y']),
            'private' => self::pad($ec['d']),
        ];
    }

    private static function publicPem(string $raw): string
    {
        return self::pem('PUBLIC KEY', hex2bin(self::SPKI_PREFIX).$raw);
    }

    private static function privatePem(string $d, string $public): string
    {
        // ECPrivateKey (RFC 5915) on prime256v1 with its public key.
        $der = hex2bin('30770201010420').$d.hex2bin('a00a06082a8648ce3d030107a144034200').$public;

        return self::pem('EC PRIVATE KEY', $der);
    }

    private static function pem(string $label, string $der): string
    {
        return "-----BEGIN {$label}-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END {$label}-----\n";
    }

    /** ECDSA DER signature → the 64-byte r||s that JWS uses. */
    private static function derToRaw(string $der): string
    {
        $offset = 2;
        if (ord($der[1]) & 0x80) {
            $offset += ord($der[1]) & 0x7F;
        }
        $parts = [];
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$offset + 1]);
            $parts[] = self::pad(ltrim(substr($der, $offset + 2, $len), "\x00"));
            $offset += 2 + $len;
        }

        return $parts[0].$parts[1];
    }

    private static function pad(string $bytes): string
    {
        return str_pad($bytes, 32, "\x00", STR_PAD_LEFT);
    }

    public static function b64e(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function b64d(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'), true);
    }
}
