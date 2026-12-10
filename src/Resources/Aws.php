<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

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
 * Nothing here deletes: an SES identity, a bucket and AWS itself are removed
 * at the server's shell only (`sudo cipi aws mail|storage <app> destroy`,
 * `sudo cipi aws uninstall`). A 409 (ConflictException) means AWS is not set
 * up or the server is not on EC2.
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
}
