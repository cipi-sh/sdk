<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * Services beside the apps, run with Docker: a preset (Mailpit, Gotenberg,
 * RabbitMQ, MongoDB), any image — a private registry's too, after login() —
 * or a Compose project of your own, from Git or from a compose file sent
 * with stage(). Their ports on 127.0.0.1 only, memory and CPU limits, their
 * data in a folder of their own; a project's compose file is read and checked
 * by the server first (no privileged, no capabilities, no device, no host
 * network, nothing mounted from outside its folder).
 *
 * API 1.63+, Cipi 6.0+.
 */
final class Docker extends Resource
{
    /**
     * Docker installed or not, every service — a preset, an image or a project
     * with its containers: state, the ports it answers on 127.0.0.1, limits —
     * and the registries Docker is signed in to.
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
     * 127.0.0.1 only; the job's output has the lines for the app's .env.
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
     * Add any image and start it: the ports it listens on in its container
     * (published on 127.0.0.1, on ports Cipi chooses), the folder of the
     * container whose content is kept, the command it runs.
     * Ability: `docker-manage`. Async job: poll the returned job_id.
     *
     * @param  list<int>|int  $ports
     * @param  array<string, string>|null  $env
     * @return array<string, mixed>
     */
    public function addImage(
        string $name,
        string $image,
        array|int $ports,
        ?string $volume = null,
        ?string $command = null,
        ?string $memory = null,
        ?string $cpus = null,
        ?string $app = null,
        ?array $env = null,
    ): array {
        return $this->client->post('/docker/services', $this->payload([
            'name' => $name,
            'image' => $image,
            'port' => implode(',', array_map('strval', (array) $ports)),
            'volume' => $volume,
            'command' => $command,
            'memory' => $memory,
            'cpus' => $cpus,
            'app' => $app,
            'env' => $env,
        ]));
    }

    /**
     * Add a Compose project from a Git repository and start it: cloned, its
     * compose file (at $path, a file or a folder of the repository) read and
     * checked, what it builds built. A private repository is read over SSH
     * with the key deployKey() gives. $env feeds its ${VARIABLES}; $memory and
     * $cpus are the limits of each container that sets none.
     * Ability: `docker-manage`. Async job: poll the returned job_id.
     *
     * @param  array<string, string>|null  $env
     * @return array<string, mixed>
     */
    public function addFromGit(
        string $name,
        string $repository,
        ?string $branch = null,
        ?string $path = null,
        ?string $memory = null,
        ?string $cpus = null,
        ?string $app = null,
        ?array $env = null,
    ): array {
        return $this->client->post('/docker/services', $this->payload([
            'name' => $name,
            'git' => $repository,
            'branch' => $branch,
            'path' => $path,
            'memory' => $memory,
            'cpus' => $cpus,
            'app' => $app,
            'env' => $env,
        ]));
    }

    /**
     * Send a project's compose file (its text, 256 KB at most) to be read and
     * checked: `['ok' => true, 'containers' => [...]]` — kept on the server for
     * addStaged() — or `['ok' => false, 'errors' => [...]]`, one reason a line.
     * $env: the values its ${VARIABLES} need, for the check.
     * Ability: `docker-manage`.
     *
     * @param  array<string, string>|null  $env
     * @return array<string, mixed>
     */
    public function stage(string $name, string $compose, ?array $env = null): array
    {
        return $this->client->put('/docker/staged/'.$this->client->segment($name), $this->payload([
            'compose' => $compose,
            'env' => $env,
        ]));
    }

    /**
     * Add the project whose compose file stage() sent, and start it.
     * Ability: `docker-manage`. Async job: poll the returned job_id.
     *
     * @param  array<string, string>|null  $env
     * @return array<string, mixed>
     */
    public function addStaged(
        string $name,
        ?string $memory = null,
        ?string $cpus = null,
        ?string $app = null,
        ?array $env = null,
    ): array {
        return $this->client->post('/docker/services', $this->payload([
            'name' => $name,
            'staged' => true,
            'memory' => $memory,
            'cpus' => $cpus,
            'app' => $app,
            'env' => $env,
        ]));
    }

    /**
     * The deploy key a project's private repository is read with — made the
     * first time, the same after: `['name' => …, 'public_key' => 'ssh-ed25519 …']`.
     * Add it to the repository (read access) before addFromGit().
     * Ability: `docker-manage`.
     *
     * @return array<string, mixed>
     */
    public function deployKey(string $name): array
    {
        return $this->client->post('/docker/keys/'.$this->client->segment($name));
    }

    /**
     * Sign Docker in to a private registry: its images can then be added. The
     * password or token goes to `docker login`'s standard input and stays in
     * root's Docker configuration.
     * Ability: `docker-manage`.
     *
     * @return array<string, mixed>
     */
    public function login(string $registry, string $username, string $password): array
    {
        return $this->client->put('/docker/registries/'.$this->client->segment($registry), [
            'username' => $username,
            'password' => $password,
        ]);
    }

    /**
     * Sign Docker out of a registry: its credentials leave the server.
     * Ability: `docker-manage`.
     *
     * @return array<string, mixed>
     */
    public function logout(string $registry): array
    {
        return $this->client->delete('/docker/registries/'.$this->client->segment($registry));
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
     * What a service wrote — for a project, all its containers, or the one
     * named by $container.
     * Ability: `docker-view`.
     *
     * @return array<string, mixed>
     */
    public function logs(string $service, ?int $lines = null, ?string $container = null): array
    {
        return $this->client->get('/docker/services/'.$this->client->segment($service).'/logs', array_filter(['lines' => $lines, 'container' => $container], fn ($v) => $v !== null));
    }

    /**
     * Pull a service's image again and restart on it. A project: its
     * repository read again, its compose file checked again, pulled and
     * built — refused or failed, it runs as before.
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
