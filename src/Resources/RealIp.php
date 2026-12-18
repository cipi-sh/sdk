<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * Where the visitor's address comes from when something stands in front of
 * the server: a CDN (its networks kept up to date), a reverse proxy or load
 * balancer by address, a tunnel on the server itself (cloudflared, Tailscale
 * Funnel, ngrok…), a list of networks at a URL, or PROXY protocol.
 *
 * Only the sources named are believed: a header from anyone else is ignored.
 *
 * API 1.63+, Cipi 6.0+.
 */
final class RealIp extends Resource
{
    /**
     * What nginx can be told it is behind: Cloudflare, a proxy or balancer, a
     * tunnel on this server, a CDN, a list of your own, the PROXY protocol.
     * Ability: `firewall-view`.
     *
     * @return array<string, mixed>
     */
    public function sources(): array
    {
        return $this->client->get('/firewall/real-ip/sources');
    }

    /**
     * Behind a load balancer, a reverse proxy or a Cipi balancer: believe the
     * header only from these addresses.
     * Ability: `firewall-manage`. Async job: poll the returned job_id.
     *
     * @param  list<string>  $addresses
     * @return array<string, mixed>
     */
    public function proxy(array $addresses, ?string $header = null): array
    {
        return $this->client->put('/firewall/real-ip/proxy', $this->payload(['addresses' => array_values($addresses), 'header' => $header]));
    }

    /**
     * Behind an agent on this server (ngrok, Tailscale Funnel, frp…): believe
     * the header from this server only.
     * Ability: `firewall-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function tunnel(?string $header = null): array
    {
        return $this->client->put('/firewall/real-ip/tunnel', $this->payload(['header' => $header]));
    }

    /**
     * Behind a CDN whose addresses are published: read now, and again every night.
     * Ability: `firewall-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function cdn(string $cdn): array
    {
        return $this->client->put('/firewall/real-ip/cdn', ['cdn' => $cdn]);
    }

    /**
     * Believe the header from the addresses of a list of your own (https), read
     * every night.
     * Ability: `firewall-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function url(string $url, ?string $header = null): array
    {
        return $this->client->put('/firewall/real-ip/url', $this->payload(['url' => $url, 'header' => $header]));
    }

    /**
     * Behind something that forwards TCP: the PROXY protocol on a port of its own,
     * open to these addresses only.
     * Ability: `firewall-manage`. Async job: poll the returned job_id.
     *
     * @param  list<string>  $addresses
     * @return array<string, mixed>
     */
    public function proxyProtocol(array $addresses, ?int $port = null): array
    {
        return $this->client->put('/firewall/real-ip/proxy-protocol', $this->payload(['addresses' => array_values($addresses), 'port' => $port]));
    }
}
