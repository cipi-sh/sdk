<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

final class Run extends Resource
{
    /**
     * Binaries the panel will execute as the app user.
     *
     * @return array<string, mixed>
     */
    public function commands(): array
    {
        return $this->client->get('/run-commands');
    }

    /**
     * The whitelist with what is worth running in this app, by its type
     * (API 1.53+): `data.type` — laravel, wordpress, symfony, laravel-rust, laravel-go,
     * node or custom — and `data.suggested`: WP-CLI for a WordPress app
     * (`wp plugin list`…), the console for a Symfony one
     * (`php bin/console cache:clear`…), npm for a Node app. A suggestion is
     * only a text: what runs is checked like any other command.
     *
     * @return array<string, mixed>
     */
    public function commandsFor(string $app): array
    {
        return $this->client->get($this->appPath($app).'/run-commands');
    }

    /**
     * Run one whitelisted non-interactive command as an async job.
     *
     * @return array<string, mixed>
     */
    public function execute(string $app, string $command): array
    {
        return $this->client->post($this->appPath($app).'/run', [
            'command' => $command,
        ]);
    }
}
