<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * Forwarding of the server's logs to a syslog server. Where the logs go is
 * set at the server's shell (`sudo cipi logs forward syslog <host>`): here
 * its state is read, and a test line sent.
 *
 * API 1.63+, Cipi 6.0+.
 */
final class LogForwarding extends Resource
{
    /**
     * Whether the logs are copied to a syslog server, which, and what is followed.
     * Where they go is the server's shell.
     * Ability: `status-view`.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        return $this->client->get('/logs/forward');
    }

    /**
     * Send a test line to the syslog server.
     * Ability: `services-manage`.
     *
     * @return array<string, mixed>
     */
    public function test(): array
    {
        return $this->client->post('/logs/forward/test');
    }
}
