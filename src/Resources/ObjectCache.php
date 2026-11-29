<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * The WordPress object cache of an app (API 1.50+, Cipi 5.20+).
 *
 * The page cache answers the visitors who are not signed in without PHP; the
 * object cache speeds up what it never answers — wp-admin, signed-in visitors,
 * carts and checkouts — by keeping in memory what WordPress would ask MariaDB
 * again at every request. For a custom app that runs WordPress: the app gets
 * a Valkey of its own (a memory limit, the least recently used keys evicted,
 * nothing saved to disk) and Cipi writes its `WP_REDIS_*` constants in
 * wp-config.php, as the app's user. WordPress uses it once the plugin Redis
 * Object Cache has installed its drop-in (Settings → Redis → Enable Object
 * Cache): `dropin` and `ready` in `show()` say whether that step is done.
 *
 * No password is ever in an answer.
 */
final class ObjectCache extends Resource
{
    /**
     * `data`: `supported` (a custom PHP app), `wordpress`, `enabled`,
     * `memory`, `ready`, `config` (`path`, `state`: `on` / `disabled` /
     * `none`, `conflict`: a `WP_REDIS_` constant WordPress defines itself),
     * `dropin` (`redis-cache`, `object-cache-pro`, `other`, `none`),
     * `instance`, `port`, `used_memory`, `keys`, `hits`, `misses`, `evicted`,
     * `hit_ratio` (the share of reads found, in percent) and `ram` (what every
     * cache in memory may take on the server). Ability: `services-view`.
     *
     * @return array<string, mixed>
     */
    public function show(string $app): array
    {
        return $this->client->get($this->appPath($app).'/cache/object');
    }

    /**
     * Turn it on — or, on already, change its memory (what it holds stays).
     * Refused, with nothing changed (a ValidationException, 422): an app that
     * is not a custom PHP app running WordPress, a wp-config.php that defines
     * a `WP_REDIS_` constant itself or is a link, more memory than the server
     * gives caches. Synchronous. Ability: `services-manage`.
     *
     * @param  ?string  $memory  "64mb", "256mb", "1gb" — 16mb to 8gb (default 64mb)
     * @return array<string, mixed>
     */
    public function enable(string $app, ?string $memory = null): array
    {
        return $this->client->put($this->appPath($app).'/cache/object', $this->withoutNulls([
            'enabled' => true,
            'memory' => $memory,
        ]));
    }

    /**
     * Turn it off: Cipi's lines leave wp-config.php (or say
     * `WP_REDIS_DISABLED` while the plugin's drop-in is still there), then the
     * instance and its memory go. Ability: `services-manage`.
     *
     * @return array<string, mixed>
     */
    public function disable(string $app): array
    {
        return $this->client->put($this->appPath($app).'/cache/object', ['enabled' => false]);
    }

    /**
     * Empty it — the keys of this app's own instance, nobody else's.
     * `data.flushed` is the number of keys deleted. Ability: `services-manage`.
     *
     * @return array<string, mixed>
     */
    public function flush(string $app): array
    {
        return $this->client->post($this->appPath($app).'/cache/object/flush');
    }
}
