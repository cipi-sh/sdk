<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * Who changed what (ability `audit-view`): the audit trail of the panel API
 * (API 1.57+) — what was changed, read (an app's .env, the backup key) or
 * refused through the panel, the API and MCP: the token, its address, the
 * panel user it acted for and that user's address (claimed), the app, the job
 * — and, API 1.58+ with Cipi 5.30.0+, the server's own ledger of changes made
 * with `sudo cipi` over SSH, by cron or by timers: the user who logged in, the
 * SSH key and address of the session, the command without its secrets. Both
 * hash-chained, with copies root keeps on the server. Read-only: nothing here
 * changes or deletes a record.
 */
final class AuditLog extends Resource
{
    /**
     * Newest first. Filters: days (1–3650, default 7), app, token (its name),
     * event (api.request | api.read | mcp.call | auth.denied | cli.action),
     * method, status (403, or a class: 4xx), actor, ip, page, per_page (up to
     * 200); API 1.58+: source (all — the default —, api, server) and
     * include_audit_reads (false: leave out who opened the trail). A record of
     * the server has `source: server`.
     *
     * @param  array<string, scalar|null>  $filters
     * @return array<string, mixed>
     */
    public function list(array $filters = []): array
    {
        return $this->client->get('/audit-log', $this->withoutNulls($filters));
    }

    /**
     * Only what was changed on the server itself (API 1.58+, Cipi 5.30.0+):
     * SSH, cron, timers — and what the API ran there.
     *
     * @param  array<string, scalar|null>  $filters
     * @return array<string, mixed>
     */
    public function server(array $filters = []): array
    {
        return $this->list(['source' => 'server'] + $filters);
    }

    /**
     * Walk the hash chain: `data.chain` is ok, broken (with `broken_at` and
     * `reason`) or empty; API 1.58+: `data.server` the same for the server's
     * ledger (or `unavailable`, with the reason).
     *
     * @return array<string, mixed>
     */
    public function verify(): array
    {
        return $this->client->get('/audit-log/verify');
    }
}
