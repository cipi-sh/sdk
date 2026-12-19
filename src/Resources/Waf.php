<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * The WAF engine itself — one for the server; each app turns it on in its Shield
 * (`shield()->apply($app, ['waf' => ['mode' => 'detect']])`).
 *
 * Nothing here removes the engine: that is `sudo cipi waf uninstall` at the
 * server's shell.
 *
 * API 1.63+, Cipi 6.0+.
 */
final class Waf extends Resource
{
    /**
     * The WAF engine: installed, running, its versions, what it does when it
     * cannot answer.
     * Ability: `shield-view`.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        return $this->client->get('/waf');
    }

    /**
     * Build and start the WAF engine (OWASP Coraza with the Core Rule Set).
     * Ability: `shield-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function install(): array
    {
        return $this->client->post('/waf/install');
    }

    /**
     * Build the WAF engine again from the source this Cipi ships.
     * Ability: `shield-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function upgrade(): array
    {
        return $this->client->post('/waf/upgrade');
    }

    /**
     * Restart the WAF engine.
     * Ability: `shield-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function restart(): array
    {
        return $this->client->post('/waf/restart');
    }

    /**
     * What nginx does when the engine does not answer: open (go on without it) or
     * closed (refuse).
     * Ability: `shield-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function failure(string $mode): array
    {
        return $this->client->put('/waf/failure', ['mode' => $mode]);
    }
}
