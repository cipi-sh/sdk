<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * The server's own domain: a wildcard record that points at the server —
 * `*.example.com`, or a level down, `*.cipi.example.com`. Under it Cipi
 * answers the Git webhook of every app (`webhooks.<domain>/<app>`, so the
 * cipi/agent package is optional), suggests a name for the API
 * (`api.<domain>`) and makes the previews of a branch.
 *
 * Needs cipi/api ≥ 1.53.0 and Cipi ≥ 5.24.0; on an older core the panel
 * answers 503 (ServerException) and changes nothing. `apps-view` reads it,
 * `nginx-manage` changes it.
 */
final class ServerDomain extends Resource
{
    /**
     * `data`: `configured`, `domain` (the base of the record, without its
     * `*.`), `wildcard`, `webhooks` (`host`, `url`, `certificate`, `https`
     * and the `apps` that have their endpoint there), `api_suggestion`,
     * `api_domain`, `preview_pattern` and `previews`.
     *
     * @return array<string, mixed>
     */
    public function show(): array
    {
        return $this->client->get('/server/domain');
    }

    /**
     * Set the domain, given with or without its `*.`. Returns a job
     * (server-domain-set): the DNS is checked first — `webhooks.<domain>` and
     * a name nobody made both have to reach the server — then the webhook
     * vhost, its certificate and every app's endpoint; webhooks Cipi
     * registered are moved to the new URL. A record that does not reach the
     * server is the job's failure, in the CLI's words.
     *
     * Refused before a job is queued (422, ValidationException): what is not
     * a domain, and another domain while previews live under the present one.
     *
     * @param  bool  $ssl  false: no certificate now (Git providers call https)
     * @param  bool  $skipDnsCheck  true: behind a proxy the server cannot see through
     * @return array<string, mixed>
     */
    public function set(string $domain, bool $ssl = true, bool $skipDnsCheck = false): array
    {
        $payload = ['domain' => $domain];
        if (! $ssl) {
            $payload['ssl'] = false;
        }
        if ($skipDnsCheck) {
            $payload['skip_dns_check'] = true;
        }

        return $this->client->put('/server/domain', $payload);
    }

    /**
     * Remove the domain. Returns a job (server-domain-remove): the webhook
     * vhost and its certificate go, and the webhooks Cipi registered return
     * to each app's own domain — where a Laravel app needs cipi/agent again.
     * 422 while previews live under the domain, and when none is set.
     *
     * @return array<string, mixed>
     */
    public function remove(): array
    {
        return $this->client->delete('/server/domain');
    }

    /**
     * Write every app's webhook endpoint again. Synchronous; answers `data`,
     * the domain as show() gives it.
     *
     * @return array<string, mixed>
     */
    public function sync(): array
    {
        return $this->client->post('/server/domain/sync');
    }
}
