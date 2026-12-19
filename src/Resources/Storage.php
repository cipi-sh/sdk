<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * S3 object storage on the server (Garage, one node): the S3 API on
 * 127.0.0.1:3900, reached by the apps without leaving the server. A bucket has
 * a quota and keys; a key has a scope on each bucket — `read`, `write`,
 * `read-write`, `full`.
 *
 * One bucket, several apps: `link()` gives each app a key of its own on the
 * same bucket and writes `AWS_*` in its `.env`. A multi-tenant project shares
 * its storage; one app's key is taken back without touching the others.
 *
 * From outside, two separate things: `endpoint()` puts the S3 API on a domain
 * with HTTPS (a key is still asked); `makePublic()` lets anyone read one
 * bucket, as a site on a domain.
 *
 * What the engine does not have: IAM policies, ACLs on single objects,
 * versions of an object, object lock. A key's secret is in the answer of
 * `createKey()`, once. Nothing here removes the storage or moves a bucket to
 * a file of the server (`sudo cipi storage export|import|uninstall`).
 *
 * API 1.63+, Cipi 6.0+.
 */
final class Storage extends Resource
{
    /**
     * The S3 storage of the server (Garage): installed, running, its endpoint, and
     * every bucket — what it holds, its quota, who reaches it, public or not.
     * Ability: `storage-view`.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        return $this->client->get('/storage');
    }

    /**
     * Install the storage: Garage, one node, S3 on 127.0.0.1:3900 — reached by
     * the apps of the server, and by nothing else until asked.
     * Ability: `storage-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function install(): array
    {
        return $this->client->post('/storage/install');
    }

    /**
     * The buckets and their totals.
     * Ability: `storage-view`.
     *
     * @return array<string, mixed>
     */
    public function buckets(): array
    {
        return $this->client->get('/storage/buckets');
    }

    /**
     * A bucket, private: no key reaches it until one is allowed or an app linked.
     * Ability: `storage-manage`.
     *
     * @return array<string, mixed>
     */
    public function createBucket(string $name, ?string $quota = null, ?int $maxObjects = null): array
    {
        return $this->client->post('/storage/buckets', $this->payload(['name' => $name, 'quota' => $quota, 'max_objects' => $maxObjects]));
    }

    /**
     * A bucket: objects, bytes, quota, its apps, its keys and their scopes,
     * lifecycle rules, CORS origins, public or not and on which domain.
     * Ability: `storage-view`.
     *
     * @return array<string, mixed>
     */
    public function bucket(string $bucket): array
    {
        return $this->client->get('/storage/buckets/'.$this->client->segment($bucket));
    }

    /**
     * The most a bucket may hold: a size (or none), and a number of objects (or
     * none).
     * Ability: `storage-manage`.
     *
     * @return array<string, mixed>
     */
    public function quota(string $bucket, string $quota, int|string|null $maxObjects = null): array
    {
        return $this->client->put('/storage/buckets/'.$this->client->segment($bucket).'/quota', $this->payload(['quota' => $quota, 'max_objects' => $maxObjects]));
    }

    /**
     * Delete a bucket. It has to be empty: nothing deletes objects on your behalf.
     * Ability: `storage-manage`.
     *
     * @return array<string, mixed>
     */
    public function deleteBucket(string $bucket): array
    {
        return $this->client->delete('/storage/buckets/'.$this->client->segment($bucket));
    }

    /**
     * The keys and what each may do on each bucket. Never a secret.
     * Ability: `storage-view`.
     *
     * @return array<string, mixed>
     */
    public function keys(): array
    {
        return $this->client->get('/storage/keys');
    }

    /**
     * A key for something that is not an app of this server. The answer holds its
     * secret — shown this once. It reaches no bucket until allowed.
     * Ability: `storage-manage`.
     *
     * @return array<string, mixed>
     */
    public function createKey(string $name): array
    {
        return $this->client->post('/storage/keys', ['name' => $name]);
    }

    /**
     * A key and its scope on each bucket (the secret is read at the server's
     * shell).
     * Ability: `storage-view`.
     *
     * @return array<string, mixed>
     */
    public function key(string $key): array
    {
        return $this->client->get('/storage/keys/'.$this->client->segment($key));
    }

    /**
     * Delete a key: it opens nothing any more.
     * Ability: `storage-manage`.
     *
     * @return array<string, mixed>
     */
    public function deleteKey(string $key): array
    {
        return $this->client->delete('/storage/keys/'.$this->client->segment($key));
    }

    /**
     * What a key may do on a bucket — read, write, read-write, or full (which
     * also changes the bucket's settings). Exactly that scope: what it had and is
     * not in it is taken away.
     * Ability: `storage-manage`.
     *
     * @return array<string, mixed>
     */
    public function allow(string $bucket, string $key, ?string $scope = null): array
    {
        return $this->client->put('/storage/buckets/'.$this->client->segment($bucket).'/keys/'.$this->client->segment($key), $this->payload(['scope' => $scope]));
    }

    /**
     * A key no longer reaches a bucket.
     * Ability: `storage-manage`.
     *
     * @return array<string, mixed>
     */
    public function deny(string $bucket, string $key): array
    {
        return $this->client->delete('/storage/buckets/'.$this->client->segment($bucket).'/keys/'.$this->client->segment($key));
    }

    /**
     * Give an app a key of its own on a bucket, and AWS_* in its .env. Several
     * apps can share one bucket, each with its own key.
     * Ability: `storage-manage`.
     *
     * @return array<string, mixed>
     */
    public function link(string $bucket, string $app, ?string $scope = null, bool $noEnv = false): array
    {
        return $this->client->put('/storage/buckets/'.$this->client->segment($bucket).'/apps/'.$this->client->segment($app), $this->payload(['scope' => $scope, 'no_env' => $noEnv ?: null]));
    }

    /**
     * An app no longer reaches a bucket; the other apps on it are untouched.
     * Ability: `storage-manage`.
     *
     * @return array<string, mixed>
     */
    public function unlink(string $bucket, string $app): array
    {
        return $this->client->delete('/storage/buckets/'.$this->client->segment($bucket).'/apps/'.$this->client->segment($app));
    }

    /**
     * Delete objects (all, or those under a prefix) a number of days after they
     * were written, and clean uploads left unfinished. Deleted is deleted: there
     * are no versions.
     * Ability: `storage-manage`.
     *
     * @return array<string, mixed>
     */
    public function lifecycle(string $bucket, ?int $expireDays = null, ?string $prefix = null, ?int $abortDays = null): array
    {
        return $this->client->put('/storage/buckets/'.$this->client->segment($bucket).'/lifecycle', $this->payload(['expire_days' => $expireDays, 'prefix' => $prefix, 'abort_days' => $abortDays]));
    }

    /**
     * A bucket deletes nothing by itself any more.
     * Ability: `storage-manage`.
     *
     * @return array<string, mixed>
     */
    public function lifecycleOff(string $bucket): array
    {
        return $this->client->delete('/storage/buckets/'.$this->client->segment($bucket).'/lifecycle');
    }

    /**
     * The origins whose pages may read and upload straight from the browser.
     * Ability: `storage-manage`.
     *
     * @param  list<string>  $origins
     * @return array<string, mixed>
     */
    public function cors(string $bucket, array $origins): array
    {
        return $this->client->put('/storage/buckets/'.$this->client->segment($bucket).'/cors', ['origins' => array_values($origins)]);
    }

    /**
     * A bucket answers no other site's scripts.
     * Ability: `storage-manage`.
     *
     * @return array<string, mixed>
     */
    public function corsOff(string $bucket): array
    {
        return $this->client->delete('/storage/buckets/'.$this->client->segment($bucket).'/cors');
    }

    /**
     * Let anyone read a bucket, as a site on a domain that points to this server
     * (HTTPS by Let's Encrypt). Reading only: writing still takes a key.
     * Ability: `storage-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function makePublic(string $bucket, string $domain): array
    {
        return $this->client->put('/storage/buckets/'.$this->client->segment($bucket).'/public', ['domain' => $domain]);
    }

    /**
     * A bucket is private again: only its keys read it.
     * Ability: `storage-manage`.
     *
     * @return array<string, mixed>
     */
    public function makePrivate(string $bucket): array
    {
        return $this->client->delete('/storage/buckets/'.$this->client->segment($bucket).'/public');
    }

    /**
     * Put the S3 API on a domain with HTTPS, for other servers. A key is asked, as
     * always.
     * Ability: `storage-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function endpoint(string $domain): array
    {
        return $this->client->put('/storage/endpoint', ['domain' => $domain]);
    }

    /**
     * The S3 API answers this server only.
     * Ability: `storage-manage`.
     *
     * @return array<string, mixed>
     */
    public function endpointOff(): array
    {
        return $this->client->delete('/storage/endpoint');
    }
}
