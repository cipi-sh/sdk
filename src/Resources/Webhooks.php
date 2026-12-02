<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * The Git webhook of an app, of every type: where a push goes, who answers
 * it, whether it deploys by itself, and its secret.
 *
 * Needs cipi/api ≥ 1.53.0 and Cipi ≥ 5.24.0 (503, ServerException, on an
 * older core). Every call needs `apps-edit`: show() returns the secret.
 * To make the hook again on the Git provider use apps()->recreateWebhook().
 */
final class Webhooks extends Resource
{
    /** cipi/agent answers, on the app's own domain: where it is installed, it comes first. */
    public const MODE_AGENT = 'agent';

    /** Cipi answers on `webhooks.<the server's domain>/<app>`: nothing to install in the app. */
    public const MODE_SERVER = 'server';

    /** Cipi answers on the app's own domain (WordPress, Symfony, Node, custom apps). */
    public const MODE_APP = 'app';

    /**
     * `data`: `available` (false, with `reason`, for an app that has no
     * webhook: no repository, a public repository that is not yours),
     * `mode`, `url`, `token`, `branch`, `auto`, `agent`, `ready` and `needs`
     * (what is missing for a push to deploy), `provider`, `registered`,
     * `hook_id`, `registered_url`, `in_sync`, `public`.
     *
     * @return array<string, mixed>
     */
    public function show(string $app): array
    {
        return $this->client->get($this->appPath($app).'/webhook');
    }

    /**
     * Automatic deploys on or off: on (the default), a push to the app's
     * branch deploys; off, a push is ignored. A deploy asked from the API,
     * the panel or the server runs either way. Answers the webhook after
     * the change.
     *
     * @return array<string, mixed>
     */
    public function setAuto(string $app, bool $auto): array
    {
        return $this->client->put($this->appPath($app).'/webhook/auto', ['auto' => $auto]);
    }

    /** @return array<string, mixed> */
    public function enableAuto(string $app): array
    {
        return $this->setAuto($app, true);
    }

    /** @return array<string, mixed> */
    public function disableAuto(string $app): array
    {
        return $this->setAuto($app, false);
    }

    /**
     * A new secret: the old one stops working at once. Answers `data` (the
     * webhook, with the new `token`), `registered` — whether the server put
     * it on the Git provider — and `message`. With `registered` false the
     * provider still has the old secret: set the new one in the
     * repository's webhook.
     *
     * @return array<string, mixed>
     */
    public function rotate(string $app): array
    {
        return $this->client->post($this->appPath($app).'/webhook/rotate');
    }
}
