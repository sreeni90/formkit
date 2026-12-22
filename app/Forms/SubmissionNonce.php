<?php

namespace App\Forms;

use App\Models\Form;
use App\Models\FormVersion;
use Illuminate\Support\Str;

/**
 * A short-lived, signed token issued with each public form view. It binds the
 * form, the version the visitor saw and a request key, so the public endpoint
 * needs no session or cookie, and a retry of the same submission can be
 * recognised and answered with the same receipt.
 */
class SubmissionNonce
{
    /** @return array{request_key: string, version: int, expires: int, signature: string} */
    public static function issue(Form $form, FormVersion $version, ?int $now = null): array
    {
        $requestKey = Str::lower(Str::random(32));
        $expires = ($now ?? now()->getTimestamp()) + 60 * (int) config('formkit.nonce_ttl_minutes');

        return [
            'request_key' => $requestKey,
            'version' => (int) $version->getKey(),
            'expires' => $expires,
            'signature' => self::sign($form->getKey(), $version->getKey(), $requestKey, $expires),
        ];
    }

    /**
     * Returns the verified token, or null when it is missing, altered or for
     * another form. Expiry is reported separately so the visitor can be told.
     *
     * @return array{request_key: string, version: int, expires: int, expired: bool}|null
     */
    public static function verify(Form $form, array $input): ?array
    {
        $requestKey = $input['request_key'] ?? null;
        $version = $input['version'] ?? null;
        $expires = $input['expires'] ?? null;
        $signature = $input['signature'] ?? null;

        if (! is_string($requestKey) || ! preg_match('/^[a-z0-9]{32}$/', $requestKey)
            || ! is_scalar($version) || ! ctype_digit((string) $version)
            || ! is_scalar($expires) || ! ctype_digit((string) $expires)
            || ! is_string($signature)) {
            return null;
        }

        $expected = self::sign($form->getKey(), (int) $version, $requestKey, (int) $expires);
        if (! hash_equals($expected, $signature)) {
            return null;
        }

        return [
            'request_key' => $requestKey,
            'version' => (int) $version,
            'expires' => (int) $expires,
            'expired' => (int) $expires < now()->getTimestamp(),
        ];
    }

    private static function sign(int|string $formId, int|string $versionId, string $requestKey, int $expires): string
    {
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7));
        }

        return hash_hmac('sha256', implode('|', ['formkit-submission', $formId, $versionId, $requestKey, $expires]), $key);
    }
}
