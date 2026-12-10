<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

use Cipi\Sdk\Exception\ConfigurationException;

/**
 * Lambda for a Laravel app (API 1.59+, Cipi 5.31.0+ with AWS set up): the
 * app on AWS Lambda with Bref, driven from its server. The database, Valkey,
 * the queues and the scheduler stay on the server.
 *
 * Offload: some prefixes (`/pdf/`, `/exports/`) on Lambda, the rest on nginx
 * as before. Primary: the whole app behind CloudFront and API Gateway, the
 * assets on S3, some prefixes back to the server. Every deploy and rollback
 * of the app moves Lambda with it.
 *
 * Reads need `serverless-view`, changes `serverless-manage` and are jobs:
 * poll the returned job_id. artisan on Lambda and removing Lambda from the
 * server are the server's shell only (`sudo cipi serverless run|uninstall`).
 * A 409 (ConflictException) means AWS or Lambda is not set up, or Lambda is
 * off for the app.
 */
final class Serverless extends Resource
{
    /**
     * The server: `setup`, `nat` (instance or gateway), `vpc`, `subnet`,
     * `cidr`, `private_ip`, `bucket`, `proxy` (on or off), `ports` open to the
     * functions, and `apps` on Lambda.
     *
     * @return array<string, mixed>
     */
    public function server(): array
    {
        return $this->client->get('/serverless');
    }

    /**
     * Queue the set-up of the server: the functions' private subnet, NAT
     * (`instance`: through the server; `gateway`: an AWS NAT gateway, with
     * an hourly cost), the bucket, the signing proxy. Run again with another
     * `$nat` to change it. `enable()` does this by itself the first time.
     *
     * @return array<string, mixed>
     */
    public function setup(?string $nat = null): array
    {
        if ($nat !== null && ! in_array($nat, ['instance', 'gateway'], true)) {
            throw new ConfigurationException("nat is instance or gateway, not {$nat}");
        }

        return $this->client->post('/serverless/setup', $nat === null ? null : ['nat' => $nat]);
    }

    /**
     * One app: `enabled`, `mode`, `memory`, `timeout`, `concurrency`,
     * `routes`, `alias_version` (live now) and `release` (it was built from),
     * `in_sync` with EC2, `env` (secrets in SSM), and `primary` — domains,
     * `cert_status` and `cert_records` (the DNS records that validate the
     * certificate), `distribution_domain`, `live` once cut over.
     *
     * @return array<string, mixed>
     */
    public function get(string $app): array
    {
        return $this->client->get($this->appPath($app).'/serverless');
    }

    /**
     * What the app still needs: `ok`, and `checks` — status (ok, fail, warn,
     * info), item, hint. `$primary`: checked for primary mode.
     *
     * @return array<string, mixed>
     */
    public function doctor(string $app, bool $primary = false): array
    {
        return $this->client->get($this->appPath($app).'/serverless/doctor', $primary ? ['mode' => 'primary'] : []);
    }

    /**
     * The function's CloudWatch logs: `lines` (the last 2000) since `$since`
     * (30m, 2h, 1d), of `web` or `artisan`.
     *
     * @return array<string, mixed>
     */
    public function logs(string $app, string $since = '1h', string $function = 'web'): array
    {
        if (preg_match('/^[0-9]{1,4}[smhdw]$/', $since) !== 1) {
            throw new ConfigurationException("since is like 30m, 2h, 1d, not {$since}");
        }
        if (! in_array($function, ['web', 'artisan'], true)) {
            throw new ConfigurationException("function is web or artisan, not {$function}");
        }

        return $this->client->get($this->appPath($app).'/serverless/logs', ['since' => $since, 'function' => $function]);
    }

    /**
     * A serverless.yml for plain Bref with what Cipi set up: `yaml`. No secret
     * in it — the environment is `bref-ssm:` references.
     *
     * @return array<string, mixed>
     */
    public function eject(string $app): array
    {
        return $this->client->get($this->appPath($app).'/serverless/eject');
    }

    /**
     * Queue some routes of the app on Lambda: `$routes` are prefixes with
     * both slashes (`/pdf/`). Settings left null keep their value (1024 MB,
     * 30 s and a concurrency of 10 the first time).
     *
     * @param  list<string>  $routes
     * @return array<string, mixed>
     */
    public function enableOffload(string $app, array $routes, ?int $memory = null, ?int $timeout = null, ?int $concurrency = null, ?string $nat = null): array
    {
        return $this->enable($app, ['mode' => 'offload', 'routes' => array_values($routes), 'memory' => $memory,
            'timeout' => $timeout, 'concurrency' => $concurrency, 'nat' => $nat]);
    }

    /**
     * Queue the whole app behind CloudFront: `$assets`, files and folders of
     * public/ served from S3 (empty: what public/ has but index.php);
     * `$routesVps`, prefixes sent back to the server (empty: none; null:
     * unchanged); `$origin`, a hostname of the server (null: its public DNS
     * name). The first call answers with the DNS records of the certificate
     * (`get()`); call it again once they are in place to create CloudFront.
     * `$timeout` is at most 28 seconds here.
     *
     * @param  list<string>  $assets
     * @param  list<string>|null  $routesVps
     * @return array<string, mixed>
     */
    public function enablePrimary(string $app, array $assets = [], ?array $routesVps = null, ?string $origin = null, ?int $memory = null, ?int $timeout = null, ?int $concurrency = null, ?string $nat = null): array
    {
        $payload = ['mode' => 'primary', 'assets' => $assets === [] ? null : array_values($assets), 'origin' => $origin,
            'memory' => $memory, 'timeout' => $timeout, 'concurrency' => $concurrency, 'nat' => $nat];
        if ($routesVps !== null) {
            $payload['routes_vps'] = array_values($routesVps);
        }

        return $this->enable($app, $payload);
    }

    /**
     * Queue Lambda on (or new settings) with the API's fields as they are:
     * `mode` (required), `routes`, `memory`, `timeout`, `concurrency`,
     * `assets`, `routes_vps`, `origin`, `nat`.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function enable(string $app, array $settings): array
    {
        if (! in_array($settings['mode'] ?? null, ['offload', 'primary'], true)) {
            throw new ConfigurationException('mode is offload or primary');
        }
        // routes_vps: [] means none, null means unchanged.
        $keepEmpty = is_array($settings['routes_vps'] ?? null) ? ['routes_vps' => array_values($settings['routes_vps'])] : [];

        return $this->client->post($this->appPath($app).'/serverless', $this->withoutNulls($settings) + $keepEmpty);
    }

    /**
     * Queue taking the app off Lambda: routes out of nginx first, then the
     * functions, their role, the parameters, CloudFront. The app stays on the
     * server. Refused while cut over: `failback()` and the DNS first.
     *
     * @return array<string, mixed>
     */
    public function disable(string $app): array
    {
        return $this->client->delete($this->appPath($app).'/serverless');
    }

    /**
     * Queue the release live on EC2 to Lambda — checked before it goes live.
     * A release that already has a version moves the alias; `$force`
     * publishes again.
     *
     * @return array<string, mixed>
     */
    public function deploy(string $app, bool $force = false): array
    {
        return $this->client->post($this->appPath($app).'/serverless/deploy', $force ? ['force' => true] : null);
    }

    /**
     * Queue the app's .env to SSM, then a version whose cold starts read it.
     *
     * @return array<string, mixed>
     */
    public function syncEnv(string $app): array
    {
        return $this->client->post($this->appPath($app).'/serverless/env/sync');
    }

    /**
     * Queue the cutover check (primary): the certificate, CloudFront and the
     * app's healthcheck through it; the job's output lists the CNAME records
     * to set. DNS is not changed by Cipi.
     *
     * @return array<string, mixed>
     */
    public function cutover(string $app): array
    {
        return $this->client->post($this->appPath($app).'/serverless/cutover');
    }

    /**
     * Queue the failback (primary): the job's output lists the A records of
     * the server, which always runs the current release.
     *
     * @return array<string, mixed>
     */
    public function failback(string $app): array
    {
        return $this->client->post($this->appPath($app).'/serverless/failback');
    }
}
