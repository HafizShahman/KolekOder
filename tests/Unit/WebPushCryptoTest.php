<?php

namespace Tests\Unit;

use App\Domain\Notifications\WebPushCrypto as C;
use PHPUnit\Framework\TestCase;

class WebPushCryptoTest extends TestCase
{
    /** RFC 8291 Section 5 / Appendix A. */
    public function test_matches_the_rfc_8291_example(): void
    {
        $body = C::encrypt(
            'When I grow up, I want to be a watermelon',
            'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4',
            'BTBZMqHH6r4Tts7J_aSIgg',
            C::b64d('DGv6ra1nlYgDCS1FRnbzlw'),
            [
                'public' => C::b64d('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8'),
                'private' => C::b64d('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'),
            ],
        );

        // The 86-byte header, then the AES-GCM output, as Appendix A lists them.
        $header = C::b64d('DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8');
        $cipher = C::b64d('8pfeW0KbunFT06SuDKoJH9Ql87S1QUrdirN6GcG7sFz1y1sqLgVi1VhjVkHsUoEsbI_0LpXMuGvnzQ');

        $this->assertSame(86, strlen($header));
        $this->assertSame(bin2hex($header.$cipher), bin2hex($body));
    }

    public function test_vapid_token_verifies_with_the_public_key(): void
    {
        $keys = C::generateVapidKeys();
        $header = C::vapidHeader('https://push.example.net', 'mailto:a@b.c', $keys['public'], $keys['private'], 1_900_000_000);

        $this->assertMatchesRegularExpression('/^vapid t=[\w-]+\.[\w-]+\.[\w-]+, k=[\w-]+$/', $header);
        preg_match('/t=([\w-]+\.[\w-]+)\.([\w-]+), k=([\w-]+)/', $header, $m);
        $this->assertSame($keys['public'], $m[3]);
        $this->assertSame(['aud' => 'https://push.example.net', 'exp' => 1_900_000_000, 'sub' => 'mailto:a@b.c'], json_decode(C::b64d(explode('.', $m[1])[1]), true));

        // r||s back to DER, then verify with the public key.
        $raw = C::b64d($m[2]);
        $int = fn ($b) => (ord(($b = ltrim($b, "\x00") ?: "\x00")[0]) & 0x80 ? "\x00".$b : $b);
        [$r, $s] = [$int(substr($raw, 0, 32)), $int(substr($raw, 32))];
        $seq = "\x02".chr(strlen($r)).$r."\x02".chr(strlen($s)).$s;
        $der = "\x30".chr(strlen($seq)).$seq;
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').C::b64d($keys['public'])), 64, "\n")."-----END PUBLIC KEY-----\n";

        $this->assertSame(1, openssl_verify($m[1], $der, $pem, OPENSSL_ALGO_SHA256));
    }
}
