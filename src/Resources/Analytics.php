<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * Statistics per app, on the server, from nginx's log: requests, statuses,
 * unique and returning visitors, countries, top paths, referrers and addresses.
 * Off until turned on for an app; kept as long as its retention says, 24
 * months at most; in a store of its own, apart from the apps' databases.
 *
 * A period is a `range` (`today`, `yesterday`, `24h`, `7d`, `30d`, `90d`,
 * `12m`, `24m`) or `from` and `to` (YYYY-MM-DD).
 *
 * API 1.63+, Cipi 6.0+.
 */
final class Analytics extends Resource
{
    /**
     * Every app's analytics: on or off, since when, how much is kept.
     * Ability: `analytics-view`.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->client->get('/analytics');
    }

    /**
     * An app's analytics for a period: requests, bandwidth, statuses, visitors
     * (new, returning), countries, addresses, paths, referrers, browsers, systems,
     * devices, a timeline — and the period before, to compare.
     * Ability: `analytics-view`.
     *
     * @return array<string, mixed>
     */
    public function get(
        string $app,
        ?string $range = null,
        ?string $from = null,
        ?string $to = null,
        ?int $top = null,
    ): array {
        return $this->client->get($this->appPath($app).'/analytics', ['range' => $range, 'from' => $from, 'to' => $to, 'top' => $top]);
    }

    /**
     * Turn analytics on for an app: months kept (24 at most), days client
     * addresses are kept (0: never), whether they are cut to their network.
     * Ability: `analytics-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function enable(
        string $app,
        ?int $retention = null,
        ?int $ipDays = null,
        ?int $returningDays = null,
        bool $anonymize = false,
    ): array {
        return $this->client->post($this->appPath($app).'/analytics', $this->payload([
            'retention' => $retention,
            'ip_days' => $ipDays,
            'returning_days' => $returningDays,
            'anonymize' => $anonymize ?: null,
        ]));
    }

    /**
     * Change an app's analytics settings: retention, ip_days, returning_days,
     * anonymize.
     * Ability: `analytics-manage`.
     *
     * @param  array<string, string|int|bool>  $settings
     * @return array<string, mixed>
     */
    public function set(string $app, array $settings): array
    {
        return $this->client->put($this->appPath($app).'/analytics', ['settings' => $settings]);
    }

    /**
     * Turn analytics off for an app; purge also deletes what was collected.
     * Ability: `analytics-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function disable(string $app, bool $purge = false): array
    {
        return $this->client->delete($this->appPath($app).'/analytics', $this->payload(['purge' => $purge ?: null]));
    }

    /**
     * Delete what was collected for an app — all of it, or what is older than a
     * day.
     * Ability: `analytics-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function purge(string $app, ?string $before = null): array
    {
        return $this->client->post($this->appPath($app).'/analytics/purge', $this->payload(['before' => $before]));
    }

    /**
     * The list that tells the country of an address: there or not, how old.
     * Ability: `analytics-view`.
     *
     * @return array<string, mixed>
     */
    public function geo(): array
    {
        return $this->client->get('/analytics/geo');
    }

    /**
     * Download DB-IP's free country list (CC BY 4.0).
     * Ability: `analytics-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function updateGeo(): array
    {
        return $this->client->post('/analytics/geo/update');
    }
}
