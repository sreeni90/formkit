<?php

namespace App\Forms;

/**
 * Websites allowed to show a form in an iframe. Each entry is an origin:
 * scheme, host and optional port, with no path.
 */
class EmbedOrigins
{
    /**
     * @return array{0: list<string>, 1: list<string>} [valid origins, rejected lines]
     */
    public static function parse(?string $text): array
    {
        $valid = [];
        $rejected = [];

        foreach (preg_split('/[\r\n,]+/', (string) $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $origin = self::normalize($line);
            $origin === null ? $rejected[] = $line : $valid[$origin] = true;
        }

        return [array_keys($valid), $rejected];
    }

    public static function normalize(string $value): ?string
    {
        if (strlen($value) > 255 || preg_match('/[\s\'";*]/', $value)) {
            return null;
        }

        $parts = parse_url(rtrim($value, '/'));
        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        if (! in_array($scheme, ['https', 'http'], true)
            || isset($parts['path']) || isset($parts['query']) || isset($parts['fragment']) || isset($parts['user'])
            || ! preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/', $host)) {
            return null;
        }

        $port = isset($parts['port']) ? ':'.(int) $parts['port'] : '';

        return $scheme.'://'.$host.$port;
    }

    /** The Content-Security-Policy frame-ancestors value for a form. */
    public static function frameAncestors(array $origins): string
    {
        $origins = array_values(array_filter(array_map(fn ($o) => is_string($o) ? self::normalize($o) : null, $origins)));

        return $origins ? "'self' ".implode(' ', $origins) : "'self'";
    }
}
