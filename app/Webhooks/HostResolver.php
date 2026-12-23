<?php

namespace App\Webhooks;

/**
 * Looks up the addresses of a webhook host. Bound in the container so tests
 * can answer without the network.
 */
class HostResolver
{
    /** @return list<string> IPv4 and IPv6 addresses; empty when the name does not resolve */
    public function lookup(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $ips = [];
        foreach ([DNS_A => 'ip', DNS_AAAA => 'ipv6'] as $type => $field) {
            foreach (@dns_get_record($host, $type) ?: [] as $record) {
                if (! empty($record[$field])) {
                    $ips[] = $record[$field];
                }
            }
        }

        if (! $ips) {
            $ips = @gethostbynamel($host) ?: [];
        }

        return array_values(array_unique($ips));
    }
}
