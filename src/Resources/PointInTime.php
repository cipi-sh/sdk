<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * Point-in-time recovery (MariaDB, MySQL): with the binary log on and a base
 * taken every night, a database can be brought back to any second of the last
 * days — always into a new database with a user of its own, never over the
 * one that is there.
 *
 * `recover()` takes a moment (`to`, on the server's clock) or how long ago
 * (`ago`: `15m`, `2h`, `1d`) — one of the two. The job's result has the new
 * database's name and password. Nothing here deletes the bases
 * (`sudo cipi db pitr off --purge`).
 *
 * API 1.63+, Cipi 6.0+.
 */
final class PointInTime extends Resource
{
    /**
     * Point-in-time recovery: on or off, the days kept, the binary log, and for
     * each database from when it can be brought back.
     * Ability: `dbs-view`.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        return $this->client->get('/dbs/pitr');
    }

    /**
     * Turn point-in-time recovery on: MariaDB restarts once to start its binary
     * log, then a base of every database is taken.
     * Ability: `dbs-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function enable(?int $days = null): array
    {
        return $this->client->post('/dbs/pitr', $this->payload(['days' => $days]));
    }

    /**
     * Turn point-in-time recovery off. The bases stay (deleting them is the
     * server's shell); with restart the database server stops writing its binary
     * log now.
     * Ability: `dbs-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function disable(bool $restart = false): array
    {
        return $this->client->delete('/dbs/pitr', $this->payload(['restart' => $restart ?: null]));
    }

    /**
     * Take a base now — of one database, or of every one.
     * Ability: `dbs-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function base(?string $database = null): array
    {
        return $this->client->post('/dbs/pitr/base', $this->payload(['database' => $database]));
    }

    /**
     * A database's bases, and from when it can be brought back.
     * Ability: `dbs-view`.
     *
     * @return array<string, mixed>
     */
    public function points(string $database): array
    {
        return $this->client->get('/dbs/'.$this->client->segment($database).'/pitr');
    }

    /**
     * A database as it was at a moment, into a new database beside it: the one in
     * use is never touched. The job's output has the new database's name, user and
     * password.
     * Ability: `dbs-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function recover(
        string $database,
        ?string $to = null,
        ?string $ago = null,
        ?string $as = null,
        bool $skipRefused = false,
    ): array {
        return $this->client->post('/dbs/'.$this->client->segment($database).'/pitr/recover', $this->payload(['to' => $to, 'ago' => $ago, 'as' => $as, 'skip_refused' => $skipRefused ?: null]));
    }
}
