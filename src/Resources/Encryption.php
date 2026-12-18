<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * Encryption at rest of the server's data: whether it is on, what is on the
 * encrypted volume, whether it is unlocked.
 *
 * Read-only. Enabling it, unlocking after a reboot, the passphrase and the
 * recovery key are `sudo cipi encryption …` at the server's shell: a disk's
 * key does not travel through a panel.
 *
 * API 1.63+, Cipi 6.0+.
 */
final class Encryption extends Resource
{
    /**
     * Encryption at rest: on or off, the volume, what is on it, how the key is
     * kept. Read-only: a disk's key does not go through a panel.
     * Ability: `status-view`.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        return $this->client->get('/encryption');
    }
}
