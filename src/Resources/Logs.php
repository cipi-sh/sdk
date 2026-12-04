<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

final class Logs extends Resource
{
    /**
     * `app` is the application's own log, whatever the app is (API 1.53+):
     * Laravel's `storage/logs`, Symfony's `var/log`, WordPress's debug log,
     * what a Node or a Laravel Rust process prints. Each is also a type by
     * its name; the log of another kind of app is a 422. The answer's
     * `available_types` lists the ones this app has, `app_log` its own.
     *
     * @param  'all'|'app'|'nginx'|'php'|'worker'|'deploy'|'laravel'|'symfony'|'wordpress'|'node'|'rust'|'go'|null  $type
     * @return array<string, mixed>
     */
    public function get(string $app, ?string $type = null, ?int $page = null, ?int $perPage = null): array
    {
        return $this->client->get($this->appPath($app).'/logs', $this->withoutNulls([
            'type' => $type,
            'page' => $page,
            'per_page' => $perPage,
        ]));
    }
}
