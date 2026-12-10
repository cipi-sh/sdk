<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

use Cipi\Sdk\Exception\ConfigurationException;

/**
 * The addresses fail2ban and CrowdSec keep out (`cipi ban`): who is banned,
 * where one address is banned and until when, and lifting its bans — all
 * of them, or one source at a time.
 *
 * A source is a fail2ban jail — `sshd` (failed SSH logins), `recidive`
 * (repeat offenders: banned again and again within a day, kept out for a
 * week), any other jail fail2ban runs — or `crowdsec`. Lifting a ban in a
 * jail also clears the address's record there, so its next ban starts short.
 *
 * Ability: `firewall-view` to read, `firewall-manage` to lift. `check()` and
 * `lift()` with a source need cipi/api 1.59 and Cipi 5.31.0; `lift()` of every
 * ban works with any server the firewall API runs on (Cipi 5.14.0+).
 */
final class Bans extends Resource
{
    /**
     * `fail2ban` of `GET /firewall`: `running`, and `jails`, each with `jail`,
     * `banned` (the addresses), `repeat_offenders` and `bans` (each address
     * with `since`, `until`, `bantime`, `left` in seconds and `permanent`;
     * null times from a server that cannot say) — and `crowdsec_decisions`
     * (`ip`, `reason`, `duration`, `origin`).
     *
     * @return array{fail2ban: array<string, mixed>, crowdsec_decisions: list<array<string, mixed>>}
     */
    public function list(): array
    {
        $data = $this->client->get('/firewall')['data'] ?? [];

        return [
            'fail2ban' => is_array($data['fail2ban'] ?? null) ? $data['fail2ban'] : [],
            'crowdsec_decisions' => array_values(is_array($data['crowdsec']['decisions'] ?? null) ? $data['crowdsec']['decisions'] : []),
        ];
    }

    /**
     * Where an address is banned now: `{data: {ip, banned, bans: [{source:
     * fail2ban, jail, repeat_offenders, since, until, bantime, left,
     * permanent} | {source: crowdsec, reason, duration, origin}], fail2ban,
     * crowdsec}}`.
     *
     * @return array<string, mixed>
     */
    public function check(string $ip): array
    {
        $this->address($ip, false);

        return $this->client->get('/firewall/bans/'.$this->client->segment($ip));
    }

    /**
     * Lift the bans of an address: every one (fail2ban's jails and CrowdSec;
     * a CIDR for a CrowdSec range), or with `$from` the one of a source —
     * `recidive`, `sshd`, any jail, or `crowdsec`. Answers `{data: <the
     * firewall after it>, message}`; a 422 (ValidationException) when the
     * address is not banned there or the jail does not exist.
     *
     * @return array<string, mixed>
     */
    public function lift(string $ip, ?string $from = null): array
    {
        $this->address($ip, true);
        if ($from !== null) {
            if (preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $from) !== 1) {
                throw new ConfigurationException("from is a jail (sshd, recidive) or crowdsec, not {$from}");
            }
            if ($from !== 'crowdsec' && str_contains($ip, '/')) {
                throw new ConfigurationException('fail2ban bans addresses, not ranges: from crowdsec for a range');
            }
        }

        return $this->client->delete('/firewall/bans', ['ip' => $ip] + ($from !== null ? ['from' => $from] : []));
    }

    private function address(string $ip, bool $range): void
    {
        $ok = preg_match('/^[0-9A-Fa-f:.]+(\/[0-9]{1,3})?$/', $ip) === 1
            && (str_contains($ip, '.') || str_contains($ip, ':'))
            && ($range || ! str_contains($ip, '/'));
        if (! $ok) {
            throw new ConfigurationException($range ? "Not an IP address or range: {$ip}" : "Not an IP address: {$ip}");
        }
    }
}
