<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * PHP functions disabled for one app, in its PHP-FPM pool (API 1.56+, Cipi 5.28.1+).
 *
 * Web requests only: queue workers, artisan and cron run on PHP's CLI. The
 * panel adds to the list and never takes a function off it — that is
 * `sudo cipi ini disable remove <function> --app=<app>` at the server's shell.
 */
final class DisableFunctions extends Resource
{
    /**
     * `data.functions` (disabled in the app's pool) and `data.suggested`
     * (what the pools of Cipi's webhook receiver disable: offered, never applied).
     *
     * @return array<string, mixed>
     */
    public function list(string $app): array
    {
        return $this->client->get($this->appPath($app).'/disable-functions');
    }

    /**
     * Queue adding functions to the app's list (at most 100 on it). What is
     * there already stays. Restarts the PHP-FPM of the app's PHP version.
     * Poll the returned job_id.
     *
     * @param  list<string>  $functions
     * @return array<string, mixed>
     */
    public function add(string $app, array $functions): array
    {
        return $this->client->post($this->appPath($app).'/disable-functions', ['functions' => array_values($functions)]);
    }
}
