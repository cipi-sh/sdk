<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * The audit trail of the panel API (API 1.57+, ability `audit-view`): what was
 * changed, read (an app's .env, the backup key) or refused through the panel,
 * the API and MCP — the token, its address, the panel user it acted for
 * (claimed), the app, the job — hash-chained, with a copy root keeps on the
 * server. Read-only: nothing here changes or deletes a record.
 */
final class AuditLog extends Resource
{
    /**
     * Newest first. Filters: days (1–3650, default 7), app, token (its name),
     * event (api.request | api.read | mcp.call | auth.denied), method,
     * status (403, or a class: 4xx), actor, ip, page, per_page (up to 200).
     *
     * @param  array<string, scalar|null>  $filters
     * @return array<string, mixed>
     */
    public function list(array $filters = []): array
    {
        return $this->client->get('/audit-log', $this->withoutNulls($filters));
    }

    /**
     * Walk the hash chain: `data.chain` is ok, broken (with `broken_at` and
     * `reason`) or empty.
     *
     * @return array<string, mixed>
     */
    public function verify(): array
    {
        return $this->client->get('/audit-log/verify');
    }
}
