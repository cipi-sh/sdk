<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * What each app is doing right now and over the last days, read from nginx's
 * own access log: requests, statuses, bytes, top paths and addresses. Nothing
 * is stored beyond the logs. For visitors, countries and months of history,
 * see `analytics()`.
 *
 * API 1.63+, Cipi 6.0+.
 */
final class Traffic extends Resource
{
    /**
     * Every app: requests, bandwidth, errors — from nginx's access logs.
     * Ability: `metrics-view`.
     *
     * @return array<string, mixed>
     */
    public function all(?string $range = null): array
    {
        return $this->client->get('/traffic', ['range' => $range]);
    }

    /**
     * An app's traffic: requests, bandwidth, visitors, statuses, bots, the most
     * asked and the heaviest addresses, 404s, 5xx, a timeline.
     * Ability: `metrics-view`.
     *
     * @return array<string, mixed>
     */
    public function app(string $app, ?string $range = null, ?int $top = null): array
    {
        return $this->client->get($this->appPath($app).'/traffic', ['range' => $range, 'top' => $top]);
    }

    /**
     * Whether the access logs say how long each request took.
     * Ability: `metrics-view`.
     *
     * @return array<string, mixed>
     */
    public function timing(): array
    {
        return $this->client->get('/traffic/timing');
    }

    /**
     * Add (or take away) the time each request took at the end of every app's log
     * line.
     * Ability: `metrics-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function setTiming(bool $enabled): array
    {
        return $this->client->put('/traffic/timing', ['enabled' => $enabled]);
    }
}
