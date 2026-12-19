<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * The swap file of the server.
 *
 * API 1.63+, Cipi 6.0+.
 */
final class Swap extends Resource
{
    /**
     * The server's swap: size, in use, swappiness.
     * Ability: `status-view`.
     *
     * @return array<string, mixed>
     */
    public function get(): array
    {
        return $this->client->get('/swap');
    }

    /**
     * Make the swap file again at another size (2G, 4096M).
     * Ability: `services-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function resize(string $size): array
    {
        return $this->client->put('/swap/size', ['size' => $size]);
    }

    /**
     * Turn swap on or off.
     * Ability: `services-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function setEnabled(bool $enabled): array
    {
        return $this->client->put('/swap', ['enabled' => $enabled]);
    }

    /**
     * How readily the kernel swaps: 0 to 100.
     * Ability: `services-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function swappiness(int $value): array
    {
        return $this->client->put('/swap/swappiness', ['value' => $value]);
    }
}
