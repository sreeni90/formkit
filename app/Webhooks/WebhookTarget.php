<?php

namespace App\Webhooks;

/**
 * Decides whether a webhook address may be called, and pins the address it
 * resolved to, so a name that changes after the check cannot point the
 * request at the server's own network.
 */
class WebhookTarget
{
    public function __construct(
        public readonly string $url,
        public readonly string $host,
        public readonly int $port,
        public readonly string $ip,
    ) {}

    /** A reason the address is refused, for the manager, or null. */
    public static function problemWith(string $url): ?string
    {
        try {
            self::resolve($url);

            return null;
        } catch (WebhookRefused $e) {
            return $e->getMessage();
        }
    }

    /** @throws WebhookRefused */
    public static function resolve(string $url): self
    {
        $parts = parse_url(trim($url));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        $allowHttp = (bool) config('formkit.webhooks.allow_http');
        $allowPrivate = (bool) config('formkit.webhooks.allow_private_networks');

        if ($parts === false || $host === '' || ! in_array($scheme, $allowHttp ? ['https', 'http'] : ['https'], true)) {
            throw new WebhookRefused('Use a full https:// address, like https://example.com/hooks/formkit.', 'invalid_url');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new WebhookRefused('Leave the user name and password out of the address. Check the signature instead.', 'invalid_url');
        }

        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $ports = array_map('intval', (array) config('formkit.webhooks.allowed_ports'));
        if ($allowHttp) {
            $ports = array_merge($ports, [80, 8080]);
        }
        if (! $allowPrivate && ! in_array($port, $ports, true)) {
            throw new WebhookRefused('Use the standard port (443) or one of: '.implode(', ', $ports).'.', 'invalid_port');
        }

        $ips = app(HostResolver::class)->lookup($host);
        if (! $ips) {
            throw new WebhookRefused('This address could not be found. Check the host name.', 'dns_failed');
        }
        if (! $allowPrivate) {
            foreach ($ips as $ip) {
                if (! self::isPublic($ip)) {
                    throw new WebhookRefused('This address points to a private or local network, which FormKit does not call.', 'blocked_address');
                }
            }
        }

        return new self(trim($url), $host, $port, $ips[0]);
    }

    public static function isPublic(string $ip): bool
    {
        // IPv4 written inside IPv6 (::ffff:10.0.0.1) is checked as IPv4.
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m)) {
            $ip = $m[1];
        }
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($ip);
            foreach (['100.64.0.0/10', '192.0.0.0/24', '198.18.0.0/15', '224.0.0.0/4'] as $range) {
                [$base, $bits] = explode('/', $range);
                $mask = -1 << (32 - (int) $bits);
                if (($long & $mask) === (ip2long($base) & $mask)) {
                    return false;
                }
            }
        }

        return true;
    }

    /** The value for curl's resolve list, so the request goes to the checked address. */
    public function curlResolve(): string
    {
        $ip = str_contains($this->ip, ':') ? '['.$this->ip.']' : $this->ip;

        return $this->host.':'.$this->port.':'.$ip;
    }
}
