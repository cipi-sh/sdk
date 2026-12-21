<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * An SMTP service on the server, to send mail through: send-only Postfix that
 * takes mail from whoever signs in — an app of this server or of another —
 * signs it with the domain's DKIM key and delivers it. Any number of domains,
 * each with its users and a limit of messages a day.
 *
 * Two ports, and only one can be chosen: the port clients sign in on (`port()`
 * — another one where a provider blocks 587), while delivery to the
 * recipients is always their port 25. Where the server's own provider blocks
 * that, `relay()` sends through a provider's SMTP. `check()` says which.
 *
 * A password is in the answer that made it — `addDomain()`, `addUser()`,
 * `resetPassword()` — once, and nowhere after. Nothing here removes the
 * service (`sudo cipi mailer uninstall`).
 *
 * API 1.63+, Cipi 6.0+.
 */
final class Mailer extends Resource
{
    /**
     * The mail service: installed, running, its name and ports, who may reach
     * them, the relay, how many domains and users, the queue, what was sent today.
     * Ability: `mailer-view`.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        return $this->client->get('/mailer');
    }

    /**
     * Can this server deliver — outbound port 25, its name, reverse DNS,
     * certificate, blocklists — and is each domain's DNS right: SPF, DKIM,
     * DMARC, with the record to publish.
     * Ability: `mailer-view`.
     *
     * @return array<string, mixed>
     */
    public function check(?string $domain = null): array
    {
        return $this->client->get('/mailer/check', ['domain' => $domain]);
    }

    /**
     * Install the mail service (send-only Postfix, OpenDKIM): the name it answers
     * with, the port clients sign in on (587), the implicit-TLS port (465, or
     * off).
     * Ability: `mailer-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function install(string $hostname, ?int $port = null, ?string $implicit = null): array
    {
        return $this->client->post('/mailer/install', $this->payload(['hostname' => $hostname, 'port' => $port, 'implicit' => $implicit]));
    }

    /**
     * The port clients sign in on — another one where a provider blocks 587 —
     * and the implicit-TLS port (a number, or off). Delivery to the recipients is
     * always their port 25.
     * Ability: `mailer-manage`.
     *
     * @return array<string, mixed>
     */
    public function port(int $port, ?string $implicit = null): array
    {
        return $this->client->put('/mailer/port', $this->payload(['port' => $port, 'implicit' => $implicit]));
    }

    /**
     * Only these addresses and networks reach the sign-in ports.
     * Ability: `mailer-manage`.
     *
     * @param  list<string>  $addresses
     * @return array<string, mixed>
     */
    public function restrictAccess(array $addresses): array
    {
        return $this->client->put('/mailer/access', ['addresses' => array_values($addresses)]);
    }

    /**
     * The sign-in ports are reached from anywhere (a user name, a password and TLS
     * are still asked).
     * Ability: `mailer-manage`.
     *
     * @return array<string, mixed>
     */
    public function openAccess(): array
    {
        return $this->client->delete('/mailer/access');
    }

    /**
     * Close or reopen its ports. Domains, users and keys are kept; what is in the
     * queue is still delivered.
     * Ability: `mailer-manage`.
     *
     * @return array<string, mixed>
     */
    public function setEnabled(bool $enabled): array
    {
        return $this->client->put('/mailer/enabled', ['enabled' => $enabled]);
    }

    /**
     * A Let's Encrypt certificate for the service's name (it has to point to this
     * server).
     * Ability: `mailer-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function tls(): array
    {
        return $this->client->post('/mailer/tls');
    }

    /**
     * The domains mail is sent for: selector, daily limit, sent today, users.
     * Ability: `mailer-view`.
     *
     * @return array<string, mixed>
     */
    public function domains(): array
    {
        return $this->client->get('/mailer/domains');
    }

    /**
     * Add a domain: its DKIM key is made, and its first user (smtp@domain). The
     * answer holds the DNS records to publish and that user's password — shown
     * this once.
     * Ability: `mailer-manage`.
     *
     * @return array<string, mixed>
     */
    public function addDomain(string $domain, ?int $limit = null, ?string $selector = null): array
    {
        return $this->client->post('/mailer/domains', $this->payload(['domain' => $domain, 'limit' => $limit, 'selector' => $selector]));
    }

    /**
     * A domain: its users, and each DNS record — SPF, DKIM, DMARC — with what
     * to publish and whether it is there.
     * Ability: `mailer-view`.
     *
     * @return array<string, mixed>
     */
    public function domain(string $domain): array
    {
        return $this->client->get('/mailer/domains/'.$this->client->segment($domain));
    }

    /**
     * How many messages a day a domain may send (0: no limit).
     * Ability: `mailer-manage`.
     *
     * @return array<string, mixed>
     */
    public function domainLimit(string $domain, int $limit): array
    {
        return $this->client->put('/mailer/domains/'.$this->client->segment($domain).'/limit', ['limit' => $limit]);
    }

    /**
     * A new DKIM key under a new selector. The answer holds the record to publish;
     * the old one can go in a few days.
     * Ability: `mailer-manage`.
     *
     * @return array<string, mixed>
     */
    public function rotateKey(string $domain): array
    {
        return $this->client->post('/mailer/domains/'.$this->client->segment($domain).'/rotate');
    }

    /**
     * Remove a domain, its users and its DKIM key.
     * Ability: `mailer-manage`.
     *
     * @return array<string, mixed>
     */
    public function removeDomain(string $domain): array
    {
        return $this->client->delete('/mailer/domains/'.$this->client->segment($domain));
    }

    /**
     * The users that sign in: domain, daily limit, sent today. Never a password.
     * Ability: `mailer-view`.
     *
     * @return array<string, mixed>
     */
    public function users(): array
    {
        return $this->client->get('/mailer/users');
    }

    /**
     * A user of a domain already added. It sends from addresses of its own domain
     * and no other. The answer holds its password — shown this once.
     * Ability: `mailer-manage`.
     *
     * @return array<string, mixed>
     */
    public function addUser(string $user, ?int $limit = null): array
    {
        return $this->client->post('/mailer/users', $this->payload(['user' => $user, 'limit' => $limit]));
    }

    /**
     * A new password for a user: the old one stops working. Shown this once.
     * Ability: `mailer-manage`.
     *
     * @return array<string, mixed>
     */
    public function resetPassword(string $user): array
    {
        return $this->client->post('/mailer/users/'.$this->client->segment($user).'/password');
    }

    /**
     * A user can no longer sign in.
     * Ability: `mailer-manage`.
     *
     * @return array<string, mixed>
     */
    public function removeUser(string $user): array
    {
        return $this->client->delete('/mailer/users/'.$this->client->segment($user));
    }

    /**
     * Send everything through a relay (a provider's SMTP) — where the server's
     * provider blocks outbound port 25. The password travels on standard input,
     * never on a command line.
     * Ability: `mailer-manage`.
     *
     * @return array<string, mixed>
     */
    public function relay(string $host, string $user, string $password, ?int $port = null): array
    {
        return $this->client->put('/mailer/relay', $this->payload(['host' => $host, 'user' => $user, 'password' => $password, 'port' => $port]));
    }

    /**
     * Mail leaves from this server itself again.
     * Ability: `mailer-manage`.
     *
     * @return array<string, mixed>
     */
    public function relayOff(): array
    {
        return $this->client->delete('/mailer/relay');
    }

    /**
     * Send a test message from an address of one of the domains, and say how its
     * delivery went.
     * Ability: `mailer-manage`.
     *
     * @return array<string, mixed>
     */
    public function test(string $from, string $to): array
    {
        return $this->client->post('/mailer/test', ['from' => $from, 'to' => $to]);
    }

    /**
     * What waits to be delivered: sender, recipients, the reason of the last
     * attempt.
     * Ability: `mailer-view`.
     *
     * @return array<string, mixed>
     */
    public function queue(): array
    {
        return $this->client->get('/mailer/queue');
    }

    /**
     * Try every waiting message again now.
     * Ability: `mailer-manage`.
     *
     * @return array<string, mixed>
     */
    public function flushQueue(): array
    {
        return $this->client->post('/mailer/queue/flush');
    }

    /**
     * Delete one message from the queue.
     * Ability: `mailer-manage`.
     *
     * @return array<string, mixed>
     */
    public function deleteQueued(string $id): array
    {
        return $this->client->delete('/mailer/queue/'.$this->client->segment($id));
    }

    /**
     * Delete everything from the queue.
     * Ability: `mailer-manage`.
     *
     * @return array<string, mixed>
     */
    public function clearQueue(): array
    {
        return $this->client->delete('/mailer/queue');
    }

    /**
     * The deliveries: when, from, to, sent / deferred / bounced, the receiving
     * server's answer — and totals by domain. No message's content is kept.
     * Ability: `mailer-view`.
     *
     * @return array<string, mixed>
     */
    public function log(?int $lines = null, ?string $domain = null, ?int $hours = null): array
    {
        return $this->client->get('/mailer/log', ['lines' => $lines, 'domain' => $domain, 'hours' => $hours]);
    }
}
