<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

final class Apps extends Resource
{
    /**
     * Every app: {"data": [{app, domain, php, branch, repository, env, type, ...}]}.
     *
     * env is the environment label (cipi/api ≥ 1.36.0, Cipi CLI ≥ 5.8.0). An older
     * panel omits the key, so read it as $app['env'] ?? 'production'.
     *
     * @return array<string, mixed>
     */
    public function list(): array
    {
        return $this->client->get('/apps');
    }

    /**
     * One app: {"data": {app, domain, php, branch, repository, env, suspended, ...}}.
     * env as in list(): absent on an older panel, then the app is production.
     *
     * @return array<string, mixed>
     */
    public function get(string $name): array
    {
        return $this->client->get($this->appPath($name));
    }

    /**
     * Queue app creation. Poll the returned job_id.
     *
     * Required: user, domain. Optional: repository, branch, php, custom, docroot,
     * engine, octane, env; Node apps: node, framework, node_version, build, start,
     * output, health_path.
     *
     * framework also names three app types of their own (cipi/api ≥ 1.52.0 and
     * Cipi CLI ≥ 5.23.0), each deployed from Git with zero downtime, so repository
     * is required as for a Laravel app:
     *   - wordpress: releases, shared uploads, a generated wp-config.php. docroot
     *     "web" for Bedrock; a MySQL/MariaDB database named like the app unless db
     *     names another or no_db is true; node_build for its assets.
     *   - symfony: releases, Composer, AssetMapper, Doctrine migrations. A
     *     database named like the app unless db or no_db, on engine; node_build
     *     for Encore or Vite; worker (true for the async transport, or Messenger
     *     transport names such as "high,async") and scheduler: true make its
     *     workers with the app — both off unless sent.
     *   - laravel-rust: Laravel for Rust, compiled on deploy and switched
     *     blue/green (experimental). A database named like the app unless db or
     *     no_db; queue and scheduler are on unless false; ssr: true for Inertia
     *     server-side rendering (one app per server); it takes build,
     *     health_path and node_version, not start, output or php.
     *   - laravel-go: Laravel for Go, built with go build on deploy and switched
     *     blue/green (experimental; cipi/api ≥ 1.54.0, Cipi ≥ 5.25.0). It takes
     *     what laravel-rust takes; ssr gives each app an SSR server on a port of
     *     its own; go_main is the main package when it is not the repository's
     *     root (./cmd/server).
     * A site uploaded over SFTP, with no repository, is a custom app (custom: true).
     * The panel checks the combination and answers 422 (ValidationException), or
     * 503 (ServerException) when the server's Cipi is older than 5.23.0. list()
     * and get() report framework: wordpress, symfony, laravel-rust, laravel-go or null.
     *
     * env is the environment label, production by default: staging, preview-42, and
     * so on. Lowercase letters, digits, - and _, 1 to 32 characters, starting with a
     * letter or digit (^[a-z0-9][a-z0-9_-]{0,31}$). It decides which cipi.yml the app
     * reads: cipi-<env>.yml first, then cipi.yml (see Yml::status()). The panel
     * validates it and answers 422 (ValidationException). Requires cipi/api ≥ 1.36.0
     * and Cipi CLI ≥ 5.8.0; an older panel ignores it and omits it from list() and get().
     *
     * node_build (Laravel apps only) is the asset build run inside every deploy
     * before the release goes live, for example "npm ci && npm run build". At most 200 characters, it starts with npm, npx,
     * yarn, pnpm, bun or node; && and ; are allowed, pipes, redirects, backticks
     * and $( ) are not. The panel validates it and answers 422 (ValidationException)
     * on a bad command or on custom and Node apps (Node apps take build).
     * Requires cipi/api ≥ 1.34.0 and Cipi CLI ≥ 5.6.0.
     *
     * db (custom and Node apps, cipi/api ≥ 1.48.0 and Cipi CLI ≥ 5.18.0) is the
     * name of a new database made with the app and linked to it, on engine or
     * the server's default; its credentials are data.result.database. A
     * Laravel app is created with its own database and refuses the key (422).
     *
     * The completed app-create job carries data.result: app, domain, php, home,
     * ssh, database, deploy_key, webhook, webhook_token, and on Cipi CLI ≥ 5.6.0
     * build and repository_access (see Jobs::get()). Either key may be absent.
     *
     * @param  array{
     *     user: string,
     *     domain: string,
     *     repository?: string|null,
     *     branch?: string|null,
     *     env?: string|null,
     *     php?: string|null,
     *     custom?: bool|null,
     *     docroot?: string|null,
     *     engine?: string|null,
     *     db?: string|null,
     *     no_db?: bool|null,
     *     octane?: string|bool|null,
     *     node_build?: string|null,
     *     node?: string|null,
     *     framework?: string|null,
     *     queue?: bool|null,
     *     scheduler?: bool|null,
     *     ssr?: bool|null,
     *     worker?: bool|string|null,
     *     node_version?: string|null,
     *     build?: string|null,
     *     start?: string|null,
     *     output?: string|null,
     *     health_path?: string|null,
     * }|array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function create(array $attributes): array
    {
        return $this->client->post('/apps', $attributes);
    }

    /**
     * Queue an app edit. Poll the returned job_id.
     *
     * Accepts php, branch, repository, domain, env (the environment label, see
     * create()), and for Node apps node, node_version, build, start, output, and
     * health_path. A Laravel Rust or Laravel Go app also takes queue, scheduler and ssr
     * (booleans: its queue worker, its scheduler and Inertia server-side
     * rendering, cipi/api ≥ 1.52.0), and refuses node, start and output; a
     * Laravel Go app takes go_main too (its main package, cipi/api ≥ 1.54.0). The panel answers 422 when nothing would change.
     *
     * When the edit changes repository or branch, Cipi CLI ≥ 5.6.0 re-checks the
     * deploy key and the app-edit result carries repository_access (see Jobs::get()).
     *
     * @param  array{
     *     php?: string|null,
     *     branch?: string|null,
     *     repository?: string|null,
     *     domain?: string|null,
     *     env?: string|null,
     *     node?: string|null,
     *     node_version?: string|null,
     *     build?: string|null,
     *     start?: string|null,
     *     output?: string|null,
     *     health_path?: string|null,
     *     queue?: bool|null,
     *     scheduler?: bool|null,
     *     ssr?: bool|null,
     * }|array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function update(string $name, array $attributes): array
    {
        return $this->client->put($this->appPath($name), $attributes);
    }

    /**
     * @return array<string, mixed>
     */
    public function delete(string $name): array
    {
        return $this->client->delete($this->appPath($name));
    }

    /**
     * @return array<string, mixed>
     */
    public function suspend(string $name): array
    {
        return $this->client->post($this->appPath($name).'/suspend');
    }

    /**
     * @return array<string, mixed>
     */
    public function unsuspend(string $name): array
    {
        return $this->client->post($this->appPath($name).'/unsuspend');
    }

    /**
     * @return array<string, mixed>
     */
    public function fixPermissions(string $name): array
    {
        return $this->client->post($this->appPath($name).'/fix-permissions');
    }

    /**
     * Recreate the Git webhook. Pass rotateSecret to rotate CIPI_WEBHOOK_TOKEN.
     *
     * @return array<string, mixed>
     */
    public function recreateWebhook(string $name, bool $rotateSecret = false): array
    {
        return $this->client->post($this->appPath($name).'/webhook/recreate', [
            'rotate_secret' => $rotateSecret,
        ]);
    }
}
