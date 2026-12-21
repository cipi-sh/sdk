<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * WordPress apps: what is installed and what has an update, updates with a
 * snapshot of code and database taken first, rollback to it, and a link that
 * signs in to wp-admin, good once for a minute.
 *
 * An app whose code comes from Git is not updated here: its updates are a
 * commit.
 *
 * API 1.63+, Cipi 6.0+.
 */
final class Wordpress extends Resource
{
    /**
     * Every WordPress on the server: its version, what is behind.
     * Ability: `wordpress-view`.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->client->get('/wordpress');
    }

    /**
     * An app's WordPress: core, plugins and themes with the updates that wait,
     * whether Cipi may update it (code kept in Git is updated by a deploy), its
     * snapshots.
     * Ability: `wordpress-view`.
     *
     * @return array<string, mixed>
     */
    public function status(string $app): array
    {
        return $this->client->get($this->appPath($app).'/wordpress');
    }

    /**
     * Update core, plugins, themes or all — a snapshot of the database and the
     * files first, a check that the site still answers after, and back by itself
     * when it does not.
     * Ability: `wordpress-manage`. Async job: poll the returned job_id.
     *
     * @param  list<string>|null  $only
     * @return array<string, mixed>
     */
    public function update(string $app, ?string $what = null, ?array $only = null, bool $noSnapshot = false): array
    {
        return $this->client->post($this->appPath($app).'/wordpress/update', $this->payload([
            'what' => $what,
            'only' => $only === null ? null : array_values($only),
            'no_snapshot' => $noSnapshot ?: null,
        ]));
    }

    /**
     * Run WordPress' database update, after a core update that asks for it.
     * Ability: `wordpress-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function updateDatabase(string $app): array
    {
        return $this->client->post($this->appPath($app).'/wordpress/update-db');
    }

    /**
     * The snapshots taken before updates: when, why, what they hold.
     * Ability: `wordpress-view`.
     *
     * @return array<string, mixed>
     */
    public function snapshots(string $app): array
    {
        return $this->client->get($this->appPath($app).'/wordpress/snapshots');
    }

    /**
     * Put a snapshot back — the last one, when none is named: the database and
     * the files as they were.
     * Ability: `wordpress-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function rollback(string $app, ?string $snapshot = null): array
    {
        return $this->client->post($this->appPath($app).'/wordpress/rollback', $this->payload(['snapshot' => $snapshot]));
    }

    /**
     * A link into wp-admin as an administrator: good once, for a minute. Notified
     * and logged.
     * Ability: `wordpress-manage`.
     *
     * @return array<string, mixed>
     */
    public function login(string $app, ?string $user = null): array
    {
        return $this->client->post($this->appPath($app).'/wordpress/login', $this->payload(['user' => $user]));
    }
}
