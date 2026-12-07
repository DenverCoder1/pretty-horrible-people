<?php
declare(strict_types=1);

namespace Pyx\Support;

final class AdminToken
{
    public static function issue(
        string $secret,
        string $sessionId,
        int $lifetimeSeconds = 3600,
    ): string {
        $payload = self::encode(
            json_encode(
                [
                    "sessionId" => $sessionId,
                    "expiresAt" => time() + $lifetimeSeconds,
                ],
                JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ),
        );
        return $payload .
            "." .
            self::encode(hash_hmac("sha256", $payload, $secret, true));
    }

    public static function verify(string $token, string $secret): bool
    {
        [$payload, $signature] = array_pad(explode(".", $token, 2), 2, "");
        if ($payload === "" || $signature === "") {
            return false;
        }
        $expected = self::encode(hash_hmac("sha256", $payload, $secret, true));
        if (!hash_equals($expected, $signature)) {
            return false;
        }
        $decoded = self::decode($payload);
        if ($decoded === null) {
            return false;
        }
        try {
            $data = json_decode($decoded, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }
        return is_array($data) &&
            is_string($data["sessionId"] ?? null) &&
            is_int($data["expiresAt"] ?? null) &&
            $data["expiresAt"] >= time();
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), "+/", "-_"), "=");
    }

    private static function decode(string $value): ?string
    {
        $decoded = base64_decode(
            strtr($value, "-_", "+/") .
                str_repeat("=", (4 - (strlen($value) % 4)) % 4),
            true,
        );
        return $decoded === false ? null : $decoded;
    }
}
