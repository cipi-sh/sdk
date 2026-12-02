<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * The Rust toolchain Laravel Rust apps are compiled with.
 *
 * Needs cipi/api ≥ 1.52.0 and Cipi ≥ 5.23.0; on an older core the panel
 * answers 503 (ServerException) and queues nothing. Abilities are the Node
 * family's: `node-view` to read, `node-runtimes-manage` to install, update
 * and prune, `node-manage` for an app's build cache. Removing Rust is a
 * command of the server (`cipi rust remove`), not of the API.
 */
final class Rust extends Resource
{
    /**
     * `data`: `installed`, `version` and `cargo` of the server's stable Rust,
     * `min_version` and `meets_minimum` (what Laravel Rust asks for),
     * `toolchains` — the ones an app's rust-toolchain.toml pins, each with
     * the `apps` that build with it — and `apps`: every Laravel Rust app
     * with `queue`, `scheduler`, `ssr`, `reverb` and its `toolchain`.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        return $this->client->get('/rust');
    }

    /**
     * Stable Rust through rustup, with the build tools. It also comes with
     * the first Laravel Rust app. Returns a job (rust-install).
     *
     * @return array<string, mixed>
     */
    public function install(): array
    {
        return $this->client->post('/rust/install');
    }

    /**
     * The latest stable, and a beta or nightly an app pins. Nothing
     * restarts: each app is rebuilt by its next deploy. Returns a job
     * (rust-update).
     *
     * @return array<string, mixed>
     */
    public function update(): array
    {
        return $this->client->post('/rust/update');
    }

    /**
     * Remove the pinned toolchains no app builds with any more; stable
     * stays. Returns a job (rust-prune).
     *
     * @return array<string, mixed>
     */
    public function prune(): array
    {
        return $this->client->post('/rust/prune');
    }

    /**
     * Remove a Laravel Rust app's build cache (cargo's target directory and
     * registry): the next deploy compiles every crate again. Returns a job
     * (rust-clean); 409 (ConflictException) for an app that is not a Laravel
     * Rust app.
     *
     * @return array<string, mixed>
     */
    public function clean(string $app): array
    {
        return $this->client->post($this->appPath($app).'/rust/clean');
    }
}
