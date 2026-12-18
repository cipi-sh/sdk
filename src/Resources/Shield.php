<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * What stands in front of an app, inside nginx: rate limits by path, addresses
 * allowed or denied, paths that answer 404, bots refused by list, and the WAF
 * (Coraza with the OWASP rules) in `off`, `detect` or `block`.
 *
 * The rules are one JSON object — `rate`, `ip`, `block`, `bots`, `waf` — and a
 * part left out of `apply()` stays as it is. `get()` answers them in the same
 * shape. nginx is tested before it is reloaded: rules it refuses change nothing.
 * Writing is an async job: poll the returned job_id.
 *
 * API 1.63+, Cipi 6.0+.
 */
final class Shield extends Resource
{
    /**
     * Every app and what protects it: rate limits, IP rules, blocked paths,
     * refused bots, the WAF.
     * Ability: `shield-view`.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->client->get('/shield');
    }

    /**
     * An app's Shield: rate, ip, block, bots, waf — and what the WAF engine is
     * doing.
     * Ability: `shield-view`.
     *
     * @return array<string, mixed>
     */
    public function get(string $app): array
    {
        return $this->client->get($this->appPath($app).'/shield');
    }

    /**
     * Queue new rules for an app: any of `rate` (`[{path, rate: "10r/m", method,
     * burst}]`), `ip` (`[{path, allow: […], except: […]}]` or `[{deny:
     * […]}]`), `block` (`["/path"]`), `bots` (`{lists: ["ai", "seo", "scanners",
     * "empty"], custom: […]}`), `waf` (`{mode: "off|detect|block", paranoia,
     * …}`). A part left out stays as it is.
     * Ability: `shield-manage`. Async job: poll the returned job_id.
     *
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    public function apply(string $app, array $rules): array
    {
        return $this->client->put($this->appPath($app).'/shield', ['rules' => $rules]);
    }

    /**
     * A sensible start for the app's kind: rate limits on its login, the paths
     * nobody should reach, scanners refused. Adds; takes nothing away.
     * Ability: `shield-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function harden(string $app): array
    {
        return $this->client->post($this->appPath($app).'/shield/harden');
    }

    /**
     * Remove every rule of an app's Shield and turn its WAF off (the WAF's
     * exclusions are kept).
     * Ability: `shield-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function off(string $app): array
    {
        return $this->client->delete($this->appPath($app).'/shield');
    }

    /**
     * What the WAF refused, or would have: time, address, request, rule, score.
     * Ability: `shield-view`.
     *
     * @return array<string, mixed>
     */
    public function wafEvents(string $app, ?int $limit = null, ?string $action = null, ?string $path = null): array
    {
        return $this->client->get($this->appPath($app).'/waf/events', ['limit' => $limit, 'action' => $action, 'path' => $path]);
    }

    /**
     * The rules, addresses and paths the WAF met most.
     * Ability: `shield-view`.
     *
     * @return array<string, mixed>
     */
    public function wafTop(string $app, ?string $range = null): array
    {
        return $this->client->get($this->appPath($app).'/waf/top', ['range' => $range]);
    }

    /**
     * Ask the WAF about a request without sending it to the app: the verdict and
     * the rules that matched.
     * Ability: `shield-view`.
     *
     * @return array<string, mixed>
     */
    public function wafTest(
        string $app,
        string $path,
        ?string $method = null,
        ?string $data = null,
        ?string $agent = null,
        ?string $ip = null,
    ): array {
        return $this->client->post($this->appPath($app).'/waf/test', $this->payload(['path' => $path, 'method' => $method, 'data' => $data, 'agent' => $agent, 'ip' => $ip]));
    }
}
