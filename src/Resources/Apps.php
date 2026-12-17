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
     * shared_dirs (cipi/api ≥ 1.55.0, Cipi CLI ≥ 5.26.0) are directories the app
     * writes to while it runs — public/uploads, var/data — kept in shared/ and
     * linked into every release, beyond what the type shares (storage/ for
     * Laravel, Laravel Rust and Laravel Go; var/log and var/sessions for
     * Symfony; the uploads for WordPress): a list, or a string with commas, at
     * most 10, inside the repository. Not for a custom app (422).
     *
     * switch (same versions) is how a deploy of an app with a server of its own
     * — node "ssr", laravel-rust, laravel-go — moves to the new release:
     * "bluegreen" (the default: the new release starts beside the one serving)
     * or "recreate" (the serving release stops first, for an app that cannot
     * run twice — an SQLite file, a lock, a fixed port; 502 for the seconds in
     * between). list() and get() report shared_dirs (a list) and switch (null
     * for an app without a server of its own).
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
     *     go_main?: string|null,
     *     public?: bool|null,
     *     shared_dirs?: list<string>|string|null,
     *     switch?: string|null,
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
     * shared_dirs and switch as in create() (cipi/api ≥ 1.55.0, Cipi CLI ≥ 5.26.0).
     * shared_dirs is the whole list: [] (or "none") for only what the type shares; a
     * directory taken off keeps its files in shared/. Both take effect on the next
     * deploy.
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
     *     go_main?: string|null,
     *     public?: bool|null,
     *     shared_dirs?: list<string>|string|null,
     *     switch?: string|null,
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
     * Queue a copy of the app as an app of its own on another domain (cipi app
     * clone): a staging copy, a demo. Poll the returned job_id.
     *
     * Required: domain. Optional: name (the clone's user; from the domain when
     * omitted), branch (Laravel apps: the branch the clone deploys), env (the
     * clone's environment label), with_db (false: the databases are made empty).
     *
     * A Laravel app gets the .env without its secrets, Octane, Reverb, search,
     * the shared directories and a copy of its database. A custom app (cipi/api
     * ≥ 1.55.0, Cipi CLI ≥ 5.26.0) gets its files and, for each linked database,
     * one of its own whose user signs in with the source's password; the copied
     * files that name the database are pointed at the clone's. The app-clone
     * result carries what app-create's does, cloned_from, databases ({name,
     * user, password_of} or {name, user, password}) and warnings. Node, Laravel
     * Rust, Laravel Go, WordPress and Symfony apps are copied as a preview of a
     * branch (previews()->create()): 422 here. A taken domain or name: 409.
     *
     * @param  array{
     *     domain: string,
     *     name?: string|null,
     *     branch?: string|null,
     *     env?: string|null,
     *     with_db?: bool|null,
     * }|array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function clone(string $name, array $attributes): array
    {
        return $this->client->post($this->appPath($name).'/clone', $attributes);
    }

    /**
     * How the app is doing inside, beyond its HTTP check (cipi app status --json):
     * {"data": {app, kind, env, checked_at, scheduler: {enabled, state, last_run,
     * last_exit, age_seconds}, processes: [{name, role, state}], databases:
     * [{name, engine, bytes, tables}], valkey: {target, port, used_memory,
     * maxmemory, keys, reachable}|null, checks: [{level, check, message}],
     * summary: {crit, warn}}}.
     *
     * scheduler.state is ok, late, failing, waiting, off or n/a; checks.level is
     * crit, warn or info. Synchronous and read-only, measured on request.
     * Ability apps-view or health-view. Requires cipi/api ≥ 1.55.0 and Cipi CLI ≥
     * 5.26.0 (503 on an older core).
     *
     * @return array<string, mixed>
     */
    public function status(string $name): array
    {
        return $this->client->get($this->appPath($name).'/status');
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

    /**
     * The key the app reads its repository with (cipi app deploy-key).
     * Synchronous: {"data": {app, public_key, type, fingerprint, repository,
     * branch, public_repository, needed, provider, provider_label, token,
     * registered, key_id, title, where}}.
     *
     * needed is false for an app with no repository or a public one. token: a
     * token for that forge is saved on the server; registered: Cipi put the key
     * on the repository itself. where lists where to add public_key by hand
     * ([] when it is not needed). public_key, type, fingerprint, repository,
     * branch, provider, provider_label and key_id may be null.
     *
     * Ability apps-view or deploy-manage. Requires cipi/api ≥ 1.62.0 and Cipi
     * CLI ≥ 5.34.0. An app with no key is a ValidationException (422).
     *
     * @return array<string, mixed>
     */
    public function deployKey(string $name): array
    {
        return $this->client->get($this->appPath($name).'/deploy-key');
    }

    /**
     * Make a new deploy key for the app (cipi app deploy-key --regenerate).
     * Synchronous: what deployKey() returns plus regenerated, manual,
     * forge_error, previous_fingerprint, previous_removed, repository_access
     * (ok, nobranch, denied, or null when the key was not put on the forge)
     * and repository_error.
     *
     * With a token for the forge saved on the server, the new key is put on
     * the repository first. A forge that refuses — typically a token that may
     * not manage that repository's deploy keys — is a ValidationException
     * whose forgeRefused() is true: nothing changed, the app still reads the
     * repository with its key. Call again with $manual: the forge is not asked,
     * the key is made (registered false, manual true) and where says where to
     * add it by hand; the app's deploys fail until it is there.
     *
     * Refused (422) while a deploy of the app is running. Ability
     * deploy-manage. Requires cipi/api ≥ 1.62.0 and Cipi CLI ≥ 5.34.0.
     *
     * @return array<string, mixed>
     */
    public function regenerateDeployKey(string $name, bool $manual = false): array
    {
        return $this->client->post($this->appPath($name).'/deploy-key/regenerate', [
            'manual' => $manual,
        ]);
    }
}
