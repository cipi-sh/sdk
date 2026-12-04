<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * The Go that Laravel Go apps are compiled with.
 *
 * Needs cipi/api ≥ 1.54.0 and Cipi ≥ 5.25.0; on an older core the panel
 * answers 503 (ServerException) and queues nothing. Abilities are the Node
 * family's: `node-view` to read, `node-runtimes-manage` to install and
 * update, `node-manage` for an app's caches. Removing Go is a command of the
 * server (`cipi go remove`), not of the API.
 */
final class Go extends Resource
{
    /**
     * `data`: `installed` and `version` of the server's stable Go,
     * `min_version` and `meets_minimum` (what Laravel Go asks for), and
     * `apps`: every Laravel Go app with `queue`, `scheduler`, `ssr` and
     * `ssr_port` (each app's SSR server has a localhost port of its own),
     * `reverb`, `main` (its main package) and `built_with` — the Go the
     * binary being served was built with: the server's, or the one its
     * go.mod asks for; null until the first deploy.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        return $this->client->get('/go');
    }

    /**
     * The latest stable Go, checked against the checksum go.dev publishes.
     * It also comes with the first Laravel Go app. Returns a job
     * (go-install).
     *
     * @return array<string, mixed>
     */
    public function install(): array
    {
        return $this->client->post('/go/install');
    }

    /**
     * The latest stable. Nothing restarts: each app keeps the binary it has
     * and is rebuilt by its next deploy. Returns a job (go-update).
     *
     * @return array<string, mixed>
     */
    public function update(): array
    {
        return $this->client->post('/go/update');
    }

    /**
     * Remove a Laravel Go app's module cache and build cache: the next
     * deploy downloads and compiles from the start. Returns a job
     * (go-clean); 409 (ConflictException) for an app that is not a Laravel
     * Go app.
     *
     * @return array<string, mixed>
     */
    public function clean(string $app): array
    {
        return $this->client->post($this->appPath($app).'/go/clean');
    }
}
