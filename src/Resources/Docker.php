<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * Services beside the apps — Mailpit, Gotenberg, RabbitMQ, MongoDB — run with
 * Docker from presets: their ports on 127.0.0.1 only, memory and CPU limits,
 * their data in a folder of their own.
 *
 * A preset only: an image of one's own, a port or a volume chosen by hand are
 * the server's shell (`sudo cipi docker add … --image=`).
 *
 * API 1.63+, Cipi 6.0+.
 */
final class Docker extends Resource
{
    /**
     * Docker installed or not, and every service: state, image, the ports it
     * answers on 127.0.0.1, limits.
     * Ability: `docker-view`.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->client->get('/docker');
    }

    /**
     * The services ready to add: mailpit, gotenberg, rabbitmq, mongodb.
     * Ability: `docker-view`.
     *
     * @return array<string, mixed>
     */
    public function presets(): array
    {
        return $this->client->get('/docker/presets');
    }

    /**
     * Install Docker from Ubuntu's own packages, set to publish on 127.0.0.1.
     * Ability: `docker-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function install(): array
    {
        return $this->client->post('/docker/install');
    }

    /**
     * Add a service from a preset and start it. Its ports are published on
     * 127.0.0.1 only. An image that is not a preset is the server's shell.
     * Ability: `docker-manage`. Async job: poll the returned job_id.
     *
     * @param  array<string, string>|null  $env
     * @return array<string, mixed>
     */
    public function add(
        string $name,
        string $preset,
        ?string $tag = null,
        ?string $memory = null,
        ?string $cpus = null,
        ?string $app = null,
        ?array $env = null,
    ): array {
        return $this->client->post('/docker/services', $this->payload([
            'name' => $name,
            'preset' => $preset,
            'tag' => $tag,
            'memory' => $memory,
            'cpus' => $cpus,
            'app' => $app,
            'env' => $env,
        ]));
    }

    /**
     * A service: state, image, ports, limits, the names of its variables, the
     * lines for the app's .env (values hidden).
     * Ability: `docker-view`.
     *
     * @return array<string, mixed>
     */
    public function get(string $service): array
    {
        return $this->client->get('/docker/services/'.$this->client->segment($service));
    }

    /**
     * A service with the values of its variables — the passwords a preset made.
     * Ability: `docker-manage`.
     *
     * @return array<string, mixed>
     */
    public function env(string $service): array
    {
        return $this->client->get('/docker/services/'.$this->client->segment($service).'/env');
    }

    /**
     * Start a service.
     * Ability: `docker-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function start(string $service): array
    {
        return $this->client->post('/docker/services/'.$this->client->segment($service).'/start');
    }

    /**
     * Stop a service.
     * Ability: `docker-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function stop(string $service): array
    {
        return $this->client->post('/docker/services/'.$this->client->segment($service).'/stop');
    }

    /**
     * Restart a service.
     * Ability: `docker-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function restart(string $service): array
    {
        return $this->client->post('/docker/services/'.$this->client->segment($service).'/restart');
    }

    /**
     * What a service wrote.
     * Ability: `docker-view`.
     *
     * @return array<string, mixed>
     */
    public function logs(string $service, ?int $lines = null): array
    {
        return $this->client->get('/docker/services/'.$this->client->segment($service).'/logs', ['lines' => $lines]);
    }

    /**
     * Pull a service's image again and restart on it.
     * Ability: `docker-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function pull(string $service): array
    {
        return $this->client->post('/docker/services/'.$this->client->segment($service).'/pull');
    }

    /**
     * Remove a service. Its data stays, unless purge.
     * Ability: `docker-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function remove(string $service, bool $purge = false): array
    {
        return $this->client->delete('/docker/services/'.$this->client->segment($service), $this->payload(['purge' => $purge ?: null]));
    }
}
