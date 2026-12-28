<?php

namespace App\Support\Dns;

use App\Enums\DnsRecordType;

/**
 * Asks DNS for one record type of a host (Faz 16). Nothing is stored. The answer comes from
 * {@see PublicResolver}; the server's own resolver is used only when neither public one can be reached (G-19.4).
 * Tests fake it, so no test asks a real name server.
 */
class DnsLookup
{
    public function __construct(private readonly PublicResolver $resolver = new PublicResolver) {}

    /**
     * The records as display strings (an MX as "10 mail.example.com", a TXT as its text). An empty
     * list when the host has none; null when the lookup itself failed (invalid host, no answer, or
     * DNS functions are disabled).
     *
     * @return list<string>|null
     */
    public function records(string $host, DnsRecordType $type): ?array
    {
        $name = $this->recordName($host);

        if ($name === null) {
            return null;
        }

        $records = $this->resolver->records($name, $type) ?? $this->systemRecords($name, $type);

        return $records === false ? null : $this->format($type, $records);
    }

    /**
     * A host name, which here may sit under service labels such as `_dmarc.` or `default._domainkey.`.
     */
    private function recordName(string $name): ?string
    {
        $name = rtrim(mb_strtolower(trim($name)), '.');
        $prefix = '';

        if (preg_match('/^((?:[a-z0-9-]+\.)?_[a-z0-9-]+\.)(.+)$/', $name, $parts) === 1) {
            [, $prefix, $name] = $parts;
        }

        $host = HostName::normalize($name);

        return $host === null ? null : $prefix.$host;
    }

    /**
     * @return list<array<string, mixed>>|false
     */
    protected function systemRecords(string $name, DnsRecordType $type): array|false
    {
        return function_exists('dns_get_record') ? @dns_get_record($name, $type->constant()) : false;
    }

    /**
     * @param  list<array<string, mixed>>  $records  the rows `dns_get_record` returns
     * @return list<string>
     */
    public function format(DnsRecordType $type, array $records): array
    {
        if ($type === DnsRecordType::Mx) {
            usort($records, fn (array $a, array $b): int => (int) ($a['pri'] ?? 0) <=> (int) ($b['pri'] ?? 0));
        }

        $values = [];

        foreach ($records as $record) {
            $value = match ($type) {
                DnsRecordType::A => (string) ($record['ip'] ?? ''),
                DnsRecordType::Aaaa => mb_strtolower((string) ($record['ipv6'] ?? '')),
                DnsRecordType::Ns, DnsRecordType::Cname => mb_strtolower(rtrim((string) ($record['target'] ?? ''), '.')),
                DnsRecordType::Mx => trim(((int) ($record['pri'] ?? 0)).' '.mb_strtolower(rtrim((string) ($record['target'] ?? ''), '.'))),
                DnsRecordType::Txt => (string) ($record['txt'] ?? implode('', (array) ($record['entries'] ?? []))),
            };

            if ($value !== '') {
                $values[] = $value;
            }
        }

        return $values;
    }
}
