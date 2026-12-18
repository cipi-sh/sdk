<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * The PHP settings (php.ini) of the server and of each app (API 1.63+, Cipi 5.35+).
 *
 * PHP reads its settings from several places; Cipi writes two of them: a file
 * of its own for every PHP of the server (FPM and CLI — web requests, queue
 * workers, artisan and cron alike), and each app's PHP-FPM pool. An app
 * without a value of its own follows the server's.
 *
 * What can be written is the server's catalog (`keys()`): memory and upload
 * limits, timeouts, error display, sessions, OPcache. `open_basedir`,
 * `disable_functions`, `auto_prepend_file`, `extension` and the like are
 * refused with a ValidationException (422). Nothing in the SDK resets
 * everything at once — that is `sudo cipi ini reset` at the server's shell.
 *
 * Reading is synchronous. Writing restarts PHP-FPM, so it is an async job:
 * poll the returned job_id. Its result has `settings` (what was written),
 * `raised` (post_max_size and memory_limit go up with an upload size they
 * would cap) and `restarted` (which PHP-FPM).
 */
final class PhpIni extends Resource
{
    /**
     * The server's settings: `data.php`, `data.versions` (every PHP installed:
     * a change is written for each) and `data.settings` — each with `key`,
     * `type`, `description`, `value`, `source` (`server`, `cipi`, `default`,
     * `unset`) and `set`, whether it is written server-wide.
     * Ability: `php-view`.
     *
     * @return array<string, mixed>
     */
    public function server(): array
    {
        return $this->client->get('/php/ini');
    }

    /**
     * What can be set (`data.settable`: `key`, `type`, `description`) and
     * what cannot (`data.denied`: `key`, `reason`). Ability: `php-view`.
     *
     * @return array<string, mixed>
     */
    public function keys(): array
    {
        return $this->client->get('/php/ini/keys');
    }

    /**
     * Queue setting values for the server: every PHP installed, FPM and CLI.
     * An app with a value of its own keeps it. Every pair is checked before
     * any is written. Restarts every PHP-FPM. Ability: `php-manage`.
     *
     *     $cipi->phpIni()->setServer(['upload_max_filesize' => '64M', 'max_input_vars' => 5000]);
     *
     * @param  array<string, string|int|bool>  $settings  name → value (a bool is On or Off)
     * @return array<string, mixed>
     */
    public function setServer(array $settings): array
    {
        return $this->client->put('/php/ini', ['settings' => $settings]);
    }

    /**
     * Queue taking server-wide values back: the settings follow PHP's own
     * default again. Ability: `php-manage`.
     *
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public function unsetServer(array $keys): array
    {
        return $this->client->delete('/php/ini', ['keys' => array_values($keys)]);
    }

    /**
     * An app's settings: as `server()`, with `source` also `app` (a value of
     * its own) or `limit` (the app's limits), `server_value` — what the app
     * follows without one — and `data.fpm`, false for an app PHP-FPM does not
     * serve (Octane, Node). Ability: `apps-view`.
     *
     * @return array<string, mixed>
     */
    public function app(string $app): array
    {
        return $this->client->get($this->appPath($app).'/ini');
    }

    /**
     * Queue setting values for one app, in its PHP-FPM pool. Restarts the
     * PHP-FPM of the app's PHP version. Ability: `apps-edit`.
     *
     * @param  array<string, string|int|bool>  $settings  name → value (a bool is On or Off)
     * @return array<string, mixed>
     */
    public function setApp(string $app, array $settings): array
    {
        return $this->client->put($this->appPath($app).'/ini', ['settings' => $settings]);
    }

    /**
     * Queue taking an app's own values back: it follows the server again.
     * Ability: `apps-edit`.
     *
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public function unsetApp(string $app, array $keys): array
    {
        return $this->client->delete($this->appPath($app).'/ini', ['keys' => array_values($keys)]);
    }
}
