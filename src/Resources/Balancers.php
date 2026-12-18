<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * A balancer is a site of this server that answers for others: several Cipi
 * servers (or any backend) behind one name. HTTP with health checks, sticky
 * sessions, weights, a canary, routes by path, maintenance; TCP for a database
 * or anything else.
 *
 * `apply()` takes any part of its configuration — `aliases`, `scheme`,
 * `method`, `backends`, `health`, `canary`, `routes`, `options`, `maintenance`,
 * `force_https` — and leaves the rest; `get()` answers it in the same shape.
 *
 * A deploy without a gap: `drain()` a backend, deploy on it, `undrain()`, next.
 *
 * API 1.63+, Cipi 6.0+.
 */
final class Balancers extends Resource
{
    /**
     * Every balancer: its name, what it answers, its backends and how many are up.
     * Ability: `balancer-view`.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->client->get('/balancers');
    }

    /**
     * A balancer, whole: backends and their state, method, health check, canary,
     * routes, options, certificate.
     * Ability: `balancer-view`.
     *
     * @return array<string, mixed>
     */
    public function get(string $balancer): array
    {
        return $this->client->get('/balancers/'.$this->client->segment($balancer));
    }

    /**
     * A balancer: a domain (HTTP) or, with tcp, a port — and the servers behind
     * it. Its certificate is asked for separately (ssl).
     * Ability: `balancer-manage`. Async job: poll the returned job_id.
     *
     * @param  list<string>  $backends
     * @param  list<string>|null  $aliases
     * @param  list<string>|null  $allow
     * @return array<string, mixed>
     */
    public function create(
        string $name,
        array $backends,
        ?string $domain = null,
        ?int $port = null,
        bool $tcp = false,
        ?array $aliases = null,
        ?string $scheme = null,
        ?string $method = null,
        ?string $health = null,
        bool $healthTcp = false,
        bool $proxyProtocol = false,
        ?array $allow = null,
    ): array {
        return $this->client->post('/balancers', $this->payload([
            'name' => $name,
            'backends' => array_values($backends),
            'domain' => $domain,
            'port' => $port,
            'tcp' => $tcp ?: null,
            'aliases' => $aliases === null ? null : array_values($aliases),
            'scheme' => $scheme,
            'method' => $method,
            'health' => $health,
            'health_tcp' => $healthTcp ?: null,
            'proxy_protocol' => $proxyProtocol ?: null,
            'allow' => $allow === null ? null : array_values($allow),
        ]));
    }

    /**
     * Change a balancer at once: {aliases, scheme, method, backends, health,
     * canary, routes, options, maintenance, force_https, allow, proxy_protocol}
     * — a part left out stays as it is.
     * Ability: `balancer-manage`. Async job: poll the returned job_id.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function apply(string $balancer, array $config): array
    {
        return $this->client->put('/balancers/'.$this->client->segment($balancer), ['config' => $config]);
    }

    /**
     * Take a backend out for a deploy: no new request, the ones under way end.
     * Ability: `balancer-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function drain(string $balancer, string $backend): array
    {
        return $this->client->post('/balancers/'.$this->client->segment($balancer).'/backends/'.$this->client->segment($backend).'/drain');
    }

    /**
     * Put a drained backend back.
     * Ability: `balancer-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function undrain(string $balancer, string $backend): array
    {
        return $this->client->post('/balancers/'.$this->client->segment($balancer).'/backends/'.$this->client->segment($backend).'/undrain');
    }

    /**
     * Answer 503 with a page instead of asking the backends, or go back.
     * Ability: `balancer-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function maintenance(string $balancer, bool $enabled): array
    {
        return $this->client->put('/balancers/'.$this->client->segment($balancer).'/maintenance', ['enabled' => $enabled]);
    }

    /**
     * The domain a balancer answers, and its aliases.
     * Ability: `balancer-manage`. Async job: poll the returned job_id.
     *
     * @param  list<string>|null  $aliases
     * @return array<string, mixed>
     */
    public function domain(string $balancer, string $domain, ?array $aliases = null): array
    {
        return $this->client->put('/balancers/'.$this->client->segment($balancer).'/domain', $this->payload(['domain' => $domain, 'aliases' => $aliases === null ? null : array_values($aliases)]));
    }

    /**
     * Ask for a balancer's certificate (its domain has to point here already).
     * Ability: `balancer-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function ssl(string $balancer, ?string $forceHttps = null): array
    {
        return $this->client->post('/balancers/'.$this->client->segment($balancer).'/ssl', $this->payload(['force_https' => $forceHttps]));
    }

    /**
     * What each backend answered, from the balancer's log: requests, errors,
     * times.
     * Ability: `balancer-view`.
     *
     * @return array<string, mixed>
     */
    public function stats(string $balancer, ?int $lines = null): array
    {
        return $this->client->get('/balancers/'.$this->client->segment($balancer).'/stats', ['lines' => $lines]);
    }

    /**
     * Run a balancer's health checks now.
     * Ability: `balancer-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function check(string $balancer): array
    {
        return $this->client->post('/balancers/'.$this->client->segment($balancer).'/check');
    }

    /**
     * Remove a balancer: its vhost, its certificate, its checks. The backends are
     * not touched.
     * Ability: `balancer-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function delete(string $balancer): array
    {
        return $this->client->delete('/balancers/'.$this->client->segment($balancer));
    }
}
