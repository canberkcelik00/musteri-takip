<?php

namespace App\Support\Dns;

use App\Enums\DnsRecordType;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Asks Cloudflare, then Google, about a host over DNS-over-HTTPS (G-19.3, G-19.4). The resolver of the
 * hosting server answers "no such name" for existing domains at times, which made sites look down. Both are addressed
 * by IP, so asking them never needs that resolver.
 */
class PublicResolver
{
    private const array ENDPOINTS = ['https://1.1.1.1/dns-query', 'https://8.8.8.8/resolve'];

    private const int NO_ERROR = 0;

    private const int NO_SUCH_NAME = 3;

    private const int A_RECORD = 1;

    /** The record type numbers of a DNS answer. */
    private const array TYPE_NUMBERS = ['a' => 1, 'aaaa' => 28, 'mx' => 15, 'ns' => 2, 'txt' => 16, 'cname' => 5];

    /**
     * The addresses of the host; an empty list when it has none, null when neither resolver could be reached.
     *
     * @return list<string>|null
     */
    public function addresses(string $host): ?array
    {
        $answer = $this->ask($host, 'A');

        if (is_array($answer)) {
            return $this->addressesIn($answer);
        }

        return $answer === false ? [] : null;
    }

    /**
     * The records of one type, in the row shape `dns_get_record` returns; false when the resolvers answered with a
     * failure, null when neither could be reached.
     *
     * @return list<array<string, mixed>>|false|null
     */
    public function records(string $host, DnsRecordType $type): array|false|null
    {
        $answer = $this->ask($host, strtoupper($type->value));

        if (! is_array($answer)) {
            return $answer;
        }

        $rows = [];

        foreach ($answer as $record) {
            if (! is_array($record) || ($record['type'] ?? null) !== self::TYPE_NUMBERS[$type->value] || ! is_string($record['data'] ?? null)) {
                continue;
            }

            $rows[] = $this->row($type, $record['data']);
        }

        return $rows;
    }

    /**
     * The answer records; false when a resolver was reached but none could answer, null when none was reached.
     *
     * @return array<mixed>|false|null
     */
    private function ask(string $host, string $type): array|false|null
    {
        $answered = false;

        foreach (self::ENDPOINTS as $endpoint) {
            try {
                $response = Http::timeout(5)
                    ->connectTimeout(3)
                    ->accept('application/dns-json')
                    ->get($endpoint, ['name' => $host, 'type' => $type]);
            } catch (ConnectionException|TransferException) {
                continue;
            }

            $status = $response->successful() ? $response->json('Status') : null;

            if (! is_int($status)) {
                continue;
            }

            if ($status === self::NO_ERROR || $status === self::NO_SUCH_NAME) {
                return (array) $response->json('Answer');
            }

            // A failure such as SERVFAIL: the other resolver may still know the name.
            $answered = true;
        }

        return $answered ? false : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(DnsRecordType $type, string $data): array
    {
        if ($type === DnsRecordType::Mx) {
            [$priority, $target] = array_pad(explode(' ', $data, 2), 2, '');

            return ['pri' => (int) $priority, 'target' => $target];
        }

        return match ($type) {
            DnsRecordType::A => ['ip' => $data],
            DnsRecordType::Aaaa => ['ipv6' => $data],
            DnsRecordType::Ns, DnsRecordType::Cname => ['target' => $data],
            DnsRecordType::Txt => ['txt' => $this->text($data)],
        };
    }

    /**
     * Cloudflare gives a TXT record as quoted chunks ("v=spf1 " "-all"), Google as plain text.
     */
    private function text(string $data): string
    {
        if (! str_starts_with($data, '"')) {
            return $data;
        }

        preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $data, $chunks);

        return stripslashes(implode('', $chunks[1]));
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
