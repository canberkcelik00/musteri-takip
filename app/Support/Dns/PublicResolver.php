<?php

namespace App\Support\Dns;

use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Asks Cloudflare, then Google, for the IPv4 addresses of a host over DNS-over-HTTPS (G-19.3). The resolver of the
 * hosting server answers "no such name" for existing domains at times, which made sites look down. Both are addressed
 * by IP, so asking them never needs that resolver.
 */
class PublicResolver
{
    private const array ENDPOINTS = ['https://1.1.1.1/dns-query', 'https://8.8.8.8/resolve'];

    private const int NO_ERROR = 0;

    private const int NO_SUCH_NAME = 3;

    private const int A_RECORD = 1;

    /**
     * The addresses of the host; an empty list when it has none, null when neither resolver could be reached.
     *
     * @return list<string>|null
     */
    public function addresses(string $host): ?array
    {
        $answered = false;

        foreach (self::ENDPOINTS as $endpoint) {
            try {
                $response = Http::timeout(5)
                    ->connectTimeout(3)
                    ->accept('application/dns-json')
                    ->get($endpoint, ['name' => $host, 'type' => 'A']);
            } catch (ConnectionException|TransferException) {
                continue;
            }

            $status = $response->successful() ? $response->json('Status') : null;

            if (! is_int($status)) {
                continue;
            }

            if ($status === self::NO_ERROR || $status === self::NO_SUCH_NAME) {
                return $this->addressesIn((array) $response->json('Answer'));
            }

            // A failure such as SERVFAIL: the other resolver may still know the name.
            $answered = true;
        }

        return $answered ? [] : null;
    }

    /**
     * The IPv4 addresses among the answer records; a CNAME on the way is left out.
     *
     * @param  array<mixed>  $records
     * @return list<string>
     */
    private function addressesIn(array $records): array
    {
        $addresses = [];

        foreach ($records as $record) {
            if (! is_array($record) || ($record['type'] ?? null) !== self::A_RECORD) {
                continue;
            }

            $address = $record['data'] ?? null;

            if (is_string($address) && filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }
}
