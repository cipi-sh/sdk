<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * Change what an app answers without touching its code: redirects and headers
 * (nginx itself), the HTML of its pages by selector and pattern, translations
 * with a memory per language, and performance (WebP/AVIF, critical CSS, scripts
 * deferred).
 *
 * The rules are one JSON document — `rules` (the pages), `redirects`, `translations`,
 * `performance` — that lives in the app's home (`optimizer.json`). `apply()`
 * with rules writes and applies them; without, applies the file as it is.
 * `preview()` tries rules on a page before they are applied; every apply is a
 * version, and `rollback()` goes back.
 *
 * API 1.63+, Cipi 6.0+.
 */
final class Optimizer extends Resource
{
    /**
     * Every app's Optimizer: on or off, what its rules do, its version.
     * Ability: `optimizer-view`.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->client->get('/optimizer');
    }

    /**
     * The engine that rewrites pages: nginx's JavaScript module, installed or not.
     * Ability: `optimizer-view`.
     *
     * @return array<string, mixed>
     */
    public function engine(): array
    {
        return $this->client->get('/optimizer/engine');
    }

    /**
     * Install nginx's JavaScript module.
     * Ability: `optimizer-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function installEngine(): array
    {
        return $this->client->post('/optimizer/engine/install');
    }

    /**
     * An app's Optimizer: on or off, its file, what is applied, whether the file
     * changed since.
     * Ability: `optimizer-view`.
     *
     * @return array<string, mixed>
     */
    public function status(string $app): array
    {
        return $this->client->get($this->appPath($app).'/optimizer');
    }

    /**
     * The rules as they are applied: redirects, pages, translations, performance.
     * Ability: `optimizer-view`.
     *
     * @return array<string, mixed>
     */
    public function rules(string $app): array
    {
        return $this->client->get($this->appPath($app).'/optimizer/rules');
    }

    /**
     * Write a first optimizer.json in the app's home, if there is none.
     * Ability: `optimizer-manage`.
     *
     * @return array<string, mixed>
     */
    public function init(string $app): array
    {
        return $this->client->post($this->appPath($app).'/optimizer/init');
    }

    /**
     * Check the rules, compile them and give them to nginx. With rules: they are
     * written to the app's optimizer.json first. Without: the file as it is. A
     * rule that is refused changes nothing.
     * Ability: `optimizer-manage`. Async job: poll the returned job_id.
     *
     * @param  array<string, mixed>|null  $rules
     * @return array<string, mixed>
     */
    public function apply(string $app, ?array $rules = null): array
    {
        return $this->client->put($this->appPath($app).'/optimizer/rules', $this->payload(['rules' => $rules]));
    }

    /**
     * Turn an app's Optimizer on or off. Off, the app answers as it always did;
     * the rules are kept.
     * Ability: `optimizer-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function setEnabled(string $app, bool $enabled): array
    {
        return $this->client->put($this->appPath($app).'/optimizer', ['enabled' => $enabled]);
    }

    /**
     * A page as the app makes it and as a visitor gets it — or would, with rules
     * that are not applied yet: both, and what differs.
     * Ability: `optimizer-view`.
     *
     * @param  array<string, mixed>|null  $rules
     * @return array<string, mixed>
     */
    public function preview(string $app, string $path, ?array $rules = null): array
    {
        return $this->client->post($this->appPath($app).'/optimizer/preview', $this->payload(['path' => $path, 'rules' => $rules]));
    }

    /**
     * What was applied, and when.
     * Ability: `optimizer-view`.
     *
     * @return array<string, mixed>
     */
    public function versions(string $app): array
    {
        return $this->client->get($this->appPath($app).'/optimizer/versions');
    }

    /**
     * Apply an earlier version again (the one before, when none is named).
     * Ability: `optimizer-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function rollback(string $app, ?int $version = null): array
    {
        return $this->client->post($this->appPath($app).'/optimizer/rollback', $this->payload(['version' => $version]));
    }

    /**
     * A language's translation memory: text of the page → its translation.
     * Ability: `optimizer-view`.
     *
     * @return array<string, mixed>
     */
    public function translations(string $app, string $lang): array
    {
        return $this->client->get($this->appPath($app).'/optimizer/tm/'.$this->client->segment($lang));
    }

    /**
     * Add or change translations: {"Text of the page": "Its translation"} — null
     * takes one away.
     * Ability: `optimizer-manage`.
     *
     * @param  array<string, string>  $entries
     * @return array<string, mixed>
     */
    public function setTranslations(string $app, string $lang, array $entries): array
    {
        return $this->client->put($this->appPath($app).'/optimizer/tm/'.$this->client->segment($lang), ['entries' => $entries]);
    }

    /**
     * The texts a visitor saw that had no translation.
     * Ability: `optimizer-view`.
     *
     * @return array<string, mixed>
     */
    public function missing(string $app, ?string $lang = null): array
    {
        return $this->client->get($this->appPath($app).'/optimizer/missing', ['lang' => $lang]);
    }

    /**
     * Empty the list of texts without a translation.
     * Ability: `optimizer-manage`.
     *
     * @return array<string, mixed>
     */
    public function clearMissing(string $app): array
    {
        return $this->client->delete($this->appPath($app).'/optimizer/missing');
    }

    /**
     * Make the .webp / .avif copies nginx serves to the browsers that take them.
     * Ability: `optimizer-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function images(string $app, ?string $formats = null, ?int $quality = null): array
    {
        return $this->client->post($this->appPath($app).'/optimizer/images', $this->payload(['formats' => $formats, 'quality' => $quality]));
    }
}
