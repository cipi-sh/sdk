<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * HTTP/2 and HTTP/3 for the whole server (API 1.51+, Cipi 5.22+).
 *
 * A server answers HTTP/1.1 over TLS until one of the two is turned on, and
 * each is one setting for all of it. HTTP/2: every HTTPS vhost — the apps,
 * the panel, its API. HTTP/3: QUIC on 443/udp for every app with a
 * certificate, the port opened in the firewall and announced with Alt-Svc;
 * the panel and its API stay on TCP.
 *
 * The server tests nginx before it reloads and puts every file back when
 * nginx refuses. It refuses an nginx that cannot do it or is below its
 * security floor (422, a ValidationException with its words): there is no
 * way to force that from the API. Ability: `firewall-view` to read,
 * `firewall-manage` to change.
 */
final class Protocols extends Resource
{
    /**
     * `protocols` of `GET /firewall`: `http2` and `http3`, each with
     * `enabled`, `available` and the `reason` when this nginx cannot do it,
     * and `elsewhere` (config files Cipi did not write that turn it on); for
     * `http3` also `https_vhosts`, `vhosts` and `without` (the app vhosts on
     * HTTPS, those that answer it, the apps left out), `udp` (`open`,
     * `closed`, `no-firewall`: 443/udp in the firewall) and `held_by`
     * (`cloudflare`, `tailscale`, `netbird`: the Zero Trust lock that keeps
     * it closed with 80/443); and `nginx` (`version`, `security`: `patched`,
     * `vulnerable`, `distro`; `floor`; `autoupdate`).
     *
     * Null on a server older than Cipi 5.22.0 or cipi/api 1.51, which say
     * nothing of them.
     *
     * @return array<string, mixed>|null
     */
    public function status(): ?array
    {
        $protocols = $this->client->get('/firewall')['data']['protocols'] ?? null;

        return is_array($protocols) ? $protocols : null;
    }

    /**
     * HTTP/2 for every HTTPS vhost of the server. Already on: nothing
     * changes. Answers `{data: <the firewall after it>, message}`.
     *
     * @return array<string, mixed>
     */
    public function enableHttp2(): array
    {
        return $this->client->put('/firewall/http2');
    }

    /**
     * Back to HTTP/1.1 over TLS. HTTP/3, when it is on, stays on.
     *
     * @return array<string, mixed>
     */
    public function disableHttp2(): array
    {
        return $this->client->delete('/firewall/http2');
    }

    /**
     * HTTP/3 for every app with a certificate: QUIC on 443/udp, opened in
     * the firewall unless a Zero Trust lock keeps 80/443 closed. Already on:
     * the vhosts and the port are checked again. A firewall in front of the
     * server has to let 443/udp through too.
     *
     * @return array<string, mixed>
     */
    public function enableHttp3(): array
    {
        return $this->client->put('/firewall/http3');
    }

    /**
     * The apps answer over TCP only; 443/udp is closed.
     *
     * @return array<string, mixed>
     */
    public function disableHttp3(): array
    {
        return $this->client->delete('/firewall/http3');
    }
}
