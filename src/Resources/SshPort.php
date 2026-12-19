<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * The port SSH listens on. It moves in two steps: `move()` opens the new port
 * beside the old one and waits; `confirm()` — after signing in on the new one
 * — closes the old. Without a confirm the server goes back by itself, and
 * `revert()` does it at once. There is no one-step move here.
 *
 * API 1.63+, Cipi 6.0+.
 */
final class SshPort extends Resource
{
    /**
     * The port SSH answers on, and a change that waits to be confirmed.
     * Ability: `ssh-view`.
     *
     * @return array<string, mixed>
     */
    public function get(): array
    {
        return $this->client->get('/ssh/port');
    }

    /**
     * Move SSH: it answers the old port and the new one until the change is
     * confirmed; unconfirmed, it goes back by itself after ten minutes.
     * Ability: `ssh-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function move(int $port): array
    {
        return $this->client->put('/ssh/port', ['port' => $port]);
    }

    /**
     * Close the old port. Only once someone has signed in through the new one: the
     * panel cannot see that.
     * Ability: `ssh-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function confirm(): array
    {
        return $this->client->post('/ssh/port/confirm');
    }

    /**
     * Give the change up: back to the port of before.
     * Ability: `ssh-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function revert(): array
    {
        return $this->client->post('/ssh/port/revert');
    }
}
