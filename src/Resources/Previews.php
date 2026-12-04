<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * Previews of a branch: an app of its own under the server's domain —
 * `<app>-<branch>-<random>.<domain>`, with its database and certificate —
 * made like the app it comes from on another branch, deployed at every push
 * to that branch and removed when the branch is deleted from the repository.
 *
 * A preview is an app: every other resource works on it by its name
 * (deploys(), env(), logs()…). Its environment is `preview`, so a
 * `cipi-preview.yml` in the repository is read before `cipi.yml`.
 *
 * Needs a server domain (serverDomain()), cipi/api ≥ 1.53.0 and Cipi ≥
 * 5.24.0. For Laravel, WordPress, Symfony, Node, Laravel Rust and Laravel Go apps.
 */
final class Previews extends Resource
{
    public const DB_EMPTY = 'empty';

    public const DB_COPY = 'copy';

    public const DB_NONE = 'none';

    /**
     * Every preview on the server, or those of one app. `data`:
     * `server_domain` and `previews` — each with `name`, `app`, `branch`,
     * `domain`, `url`, `php`, `created_at`, `keep`, `auto`, `webhook`,
     * `database`. Ability `apps-view`.
     *
     * @return array<string, mixed>
     */
    public function list(?string $app = null): array
    {
        return $this->client->get($app === null ? '/previews' : $this->appPath($app).'/previews');
    }

    /**
     * Create the preview of a branch. Returns a job (preview-create) that
     * ends with the first deploy; its result has `preview` (the name) and
     * `url`. Ability `apps-create`.
     *
     * Refused before a job is queued (422, ValidationException): a custom
     * app, the app's own branch, a branch that already has a preview, a
     * preview of a preview, `db: none` for a Laravel app.
     *
     * @param  array{db?: 'empty'|'copy'|'none', deploy?: bool, ssl?: bool, keep?: bool}  $options
     *                                                                                             db: the preview's own database — new and empty (default), a copy of the app's, or none;
     *                                                                                             deploy false: do not deploy at once; ssl false: no certificate now;
     *                                                                                             keep true: not removed when the branch is deleted
     * @return array<string, mixed>
     */
    public function create(string $app, string $branch, array $options = []): array
    {
        return $this->client->post($this->appPath($app).'/previews', ['branch' => $branch] + $this->withoutNulls([
            'db' => $options['db'] ?? null,
            'deploy' => $options['deploy'] ?? null,
            'ssl' => $options['ssl'] ?? null,
            'keep' => $options['keep'] ?? null,
        ]));
    }

    /**
     * Keep a preview when its branch is deleted, or let it go with it.
     * Answers `data`, the preview. Ability `apps-edit`.
     *
     * @return array<string, mixed>
     */
    public function keep(string $preview, bool $keep = true): array
    {
        return $this->client->put('/previews/'.$this->client->segment($preview).'/keep', ['keep' => $keep]);
    }

    /**
     * Delete a preview: its host, certificate, database and files. Returns a
     * job (preview-delete). Only what is a preview (422 otherwise): an app is
     * deleted with apps()->delete(). Ability `apps-delete`.
     *
     * @return array<string, mixed>
     */
    public function delete(string $preview): array
    {
        return $this->client->delete('/previews/'.$this->client->segment($preview));
    }
}
