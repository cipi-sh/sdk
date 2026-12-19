<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * The slow query log (MariaDB, MySQL): on with a threshold, read as a digest
 * — the same query with different values counted as one, by total time.
 *
 * API 1.63+, Cipi 6.0+.
 */
final class SlowQueries extends Resource
{
    /**
     * The slow query log: on or off, its limit, its size.
     * Ability: `dbs-view`.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        return $this->client->get('/dbs/slowlog');
    }

    /**
     * Write down the queries that take longer than seconds — and, with no_index,
     * the ones that use no index. No restart.
     * Ability: `dbs-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function enable(?string $seconds = null, bool $noIndex = false): array
    {
        return $this->client->put('/dbs/slowlog', $this->payload(['seconds' => $seconds, 'no_index' => $noIndex ?: null]));
    }

    /**
     * Stop writing the slow query log.
     * Ability: `dbs-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function disable(): array
    {
        return $this->client->delete('/dbs/slowlog');
    }

    /**
     * Which queries cost the time, by database and app: their shape, never their
     * values — count, total and worst time, rows read for rows returned.
     * Ability: `dbs-view`.
     *
     * @return array<string, mixed>
     */
    public function digest(?string $app = null, ?string $db = null, ?string $range = null, ?int $top = null): array
    {
        return $this->client->get('/dbs/slowlog/digest', ['app' => $app, 'db' => $db, 'range' => $range, 'top' => $top]);
    }

    /**
     * Empty the slow query log.
     * Ability: `dbs-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function clear(): array
    {
        return $this->client->post('/dbs/slowlog/clear');
    }
}
