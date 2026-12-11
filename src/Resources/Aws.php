<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

use Cipi\Sdk\Exception\ConfigurationException;

/**
 * AWS for an app (API 1.58+, Cipi 5.30.0+ on an EC2 instance): its mail
 * through Amazon SES and its files on an S3 bucket of its own, for Laravel,
 * Symfony and WordPress apps.
 *
 * Each app gets an IAM user of its own (`cipi-<app>`), held by a permissions
 * boundary the account owner creates once and Cipi cannot change; its key is
 * written where the app reads it, never returned. Reads need `aws-view`,
 * changes `aws-manage` and are jobs: poll the returned job_id.
 *
 * With API 1.60+ and Cipi 5.32.0+, also its database on RDS, its cache (and
 * sessions) on ElastiCache for Valkey and its jobs on SQS: the server's
 * shared instance — a database, a user and a password of the app's own, a
 * Valkey user that reaches only its keys — or one of its own (`dedicated`).
 * An instance is created on first use (5 to 15 minutes; it costs by the hour):
 * the job is given two hours.
 *
 * Nothing here deletes: an SES identity, a bucket, a database, a cache, queues,
 * an instance and AWS itself are removed at the server's shell only
 * (`sudo cipi aws mail|storage|database|cache|queues <app> destroy`,
 * `sudo cipi aws instances destroy`, `sudo cipi aws uninstall`). A 409
 * (ConflictException) means AWS is not set up or the server is not on EC2.
 */
final class Aws extends Resource
{
    /**
     * The server: `installed`, `ec2`, `account`, `region`, `role`,
     * `installed_at`, `guard` (only root can reach the instance metadata), the
     * names of the two IAM policies, and `apps` with SES or S3 on.
     *
     * @return array<string, mixed>
     */
    public function server(): array
    {
        return $this->client->get('/aws');
    }

    /**
     * The IAM policies to create once in the console, with this server's
     * account filled in: `boundary_policy` (name `boundary_name`) and
     * `server_policy`, for the role `role_name` attached to the instance —
     * and, from a server that knows Lambda, `server_lambda_policy` (name
     * `server_lambda_policy_name`), for the same role when apps go on Lambda.
     *
     * @return array<string, mixed>
     */
    public function policy(): array
    {
        return $this->client->get('/aws/policy');
    }

    /**
     * Queue the set-up: the instance role checked, the AWS CLI installed,
     * the metadata guard on. Run it again after changing the role.
     *
     * @return array<string, mixed>
     */
    public function install(): array
    {
        return $this->client->post('/aws/install');
    }

    /**
     * One app: `target` (laravel, symfony, wp-dotenv, wp-config), `user`,
     * `key_id` (never the secret), `mail` — domain, verified, `dkim_status`,
     * `records` (the CNAME records to add at the DNS), `sandbox`, `max_24h` —
     * and `storage` — bucket, public prefixes. `mail` and `storage` are null
     * when off.
     *
     * @return array<string, mixed>
     */
    public function get(string $app): array
    {
        return $this->client->get($this->appPath($app).'/aws');
    }

    /**
     * What the app's code still needs: `ok`, and `checks` — status (ok, fail,
     * warn, info), item, hint — for its Composer packages or WordPress
     * plugins, the metadata guard, the domain in SES.
     *
     * @return array<string, mixed>
     */
    public function doctor(string $app): array
    {
        return $this->client->get($this->appPath($app).'/aws/doctor');
    }

    /**
     * Queue sending the app's mail through SES from `$domain`: the identity
     * with DKIM, the app's IAM user, and the mailer the app reads (Laravel
     * MAIL_MAILER=ses, Symfony MAILER_DSN, WordPress WP Offload SES). AWS keys
     * the app already has are refused unless `$force`.
     *
     * @return array<string, mixed>
     */
    public function enableMail(string $app, string $domain, bool $force = false): array
    {
        return $this->client->post($this->appPath($app).'/aws/mail', ['domain' => $domain] + ($force ? ['force' => true] : []));
    }

    /**
     * Queue putting the app's earlier mail settings back. The identity stays.
     *
     * @return array<string, mixed>
     */
    public function disableMail(string $app): array
    {
        return $this->client->delete($this->appPath($app).'/aws/mail');
    }

    /**
     * Queue keeping the app's files on a bucket of its own (versioning, ACLs
     * off, HTTPS only), readable by anyone only under `$public` — prefixes
     * ending with "/" (avatars/, media/); none: all private. Call it again to
     * change them: those given replace the bucket's.
     *
     * @param  list<string>  $public
     * @return array<string, mixed>
     */
    public function enableStorage(string $app, array $public = [], bool $force = false): array
    {
        return $this->client->post($this->appPath($app).'/aws/storage', ['public' => array_values($public)] + ($force ? ['force' => true] : []));
    }

    /**
     * Queue going back to the server's disk. The bucket and its files stay.
     *
     * @return array<string, mixed>
     */
    public function disableStorage(string $app): array
    {
        return $this->client->delete($this->appPath($app).'/aws/storage');
    }

    /**
     * Queue copying a folder of the app's ~/shared (`$from`) to the bucket,
     * under `$to` (a prefix ending with "/"). Nothing is deleted on either
     * side. Classic WordPress: wp-content/uploads when `$from` is null.
     *
     * @return array<string, mixed>
     */
    public function sync(string $app, ?string $from = null, ?string $to = null): array
    {
        $body = $this->withoutNulls(['from' => $from, 'to' => $to]);

        return $this->client->post($this->appPath($app).'/aws/storage/sync', $body === [] ? null : $body);
    }

    /**
     * Queue a new access key for the app's IAM user, written where the app
     * reads it; the old one is then deleted.
     *
     * @return array<string, mixed>
     */
    public function rotateKey(string $app): array
    {
        return $this->client->post($this->appPath($app).'/aws/keys/rotate');
    }

    /**
     * The RDS and ElastiCache instances of the server (API 1.60+): `network`
     * (the data subnets and their security group) and `instances` — id, kind
     * (database|cache), engine, version, class, shared, status, endpoint, and
     * the `apps` on each.
     *
     * @return array<string, mixed>
     */
    public function instances(): array
    {
        return $this->client->get('/aws/instances');
    }

    /**
     * Queue moving the app's database to RDS (API 1.60+): copied from the
     * server (Laravel in maintenance meanwhile; WordPress and Symfony need
     * `$force`, having no maintenance mode), then `.env` pointed at it. The
     * engine and version are the server's. `$copy` false switches without
     * copying; `$replace` copies over what RDS already holds of the app.
     * `$dedicated`, `$class` and `$storage` (GB) are for a new instance.
     *
     * @return array<string, mixed>
     */
    public function enableDatabase(string $app, bool $dedicated = false, ?string $class = null, ?int $storage = null,
        bool $copy = true, bool $replace = false, bool $force = false): array
    {
        if (! $copy && $replace) {
            throw new ConfigurationException('replace copies over what RDS holds: not with copy false');
        }
        if ($class !== null && preg_match('/^db\.[a-z0-9]+\.[a-z0-9]+$/', $class) !== 1) {
            throw new ConfigurationException("Invalid instance class '{$class}': like db.t4g.micro, db.t4g.small");
        }
        if ($storage !== null && ($storage < 20 || $storage > 6000)) {
            throw new ConfigurationException('storage is in GB, 20 to 6000');
        }
        $body = $this->withoutNulls(['class' => $class, 'storage' => $storage])
            + ($dedicated ? ['dedicated' => true] : [])
            + ($copy ? [] : ['copy' => false])
            + ($replace ? ['replace' => true] : [])
            + ($force ? ['force' => true] : []);

        return $this->client->post($this->appPath($app).'/aws/database', $body === [] ? null : $body);
    }

    /**
     * Queue going back to the database on the server, as it was when the app
     * moved. What the app wrote on RDS since then stays there: the API asks
     * for `yes`, which this sends. The database on RDS is kept.
     *
     * @return array<string, mixed>
     */
    public function disableDatabase(string $app): array
    {
        return $this->client->delete($this->appPath($app).'/aws/database', ['yes' => true]);
    }

    /**
     * Queue keeping the app's cache — and with `$sessions` its sessions —
     * on ElastiCache for Valkey (API 1.60+; Laravel and Symfony). `$sessions`
     * null leaves them as they are. On the shared instance the app's user
     * reaches only its keys.
     *
     * @return array<string, mixed>
     */
    public function enableCache(string $app, bool $dedicated = false, ?string $class = null, ?bool $sessions = null): array
    {
        if ($class !== null && preg_match('/^cache\.[a-z0-9]+\.[a-z0-9]+$/', $class) !== 1) {
            throw new ConfigurationException("Invalid node type '{$class}': like cache.t4g.micro");
        }
        $body = $this->withoutNulls(['class' => $class, 'sessions' => $sessions]) + ($dedicated ? ['dedicated' => true] : []);

        return $this->client->post($this->appPath($app).'/aws/cache', $body === [] ? null : $body);
    }

    /**
     * Queue going back to Valkey on the server.
     *
     * @return array<string, mixed>
     */
    public function disableCache(string $app): array
    {
        return $this->client->delete($this->appPath($app).'/aws/cache');
    }

    /**
     * Queue sending the app's jobs to SQS queues of its own (API 1.60+;
     * Laravel and Symfony): `<queue>-cipi-<app>`, each with a dead-letter
     * queue; the first name is the default queue. They replace the app's
     * list. Laravel's workers of those queues read SQS.
     *
     * @param  list<string>  $names
     * @return array<string, mixed>
     */
    public function enableQueues(string $app, array $names): array
    {
        $names = array_values(array_unique(array_map('strval', $names)));
        if ($names === [] || count($names) > 10) {
            throw new ConfigurationException('One to ten queues');
        }
        foreach ($names as $q) {
            if (preg_match('/^[a-z0-9][a-z0-9_-]{0,35}$/', $q) !== 1) {
                throw new ConfigurationException("Invalid queue '{$q}': lowercase letters, digits, - and _ (36 at most)");
            }
        }

        return $this->client->post($this->appPath($app).'/aws/queues', ['names' => $names]);
    }

    /**
     * Queue going back to the app's own queue connection. The queues and
     * what they hold stay.
     *
     * @return array<string, mixed>
     */
    public function disableQueues(string $app): array
    {
        return $this->client->delete($this->appPath($app).'/aws/queues');
    }
}
