<?php

declare(strict_types=1);

namespace Cipi\Sdk;

use Cipi\Sdk\Resources\Aliases;
use Cipi\Sdk\Resources\Analytics;
use Cipi\Sdk\Resources\Apps;
use Cipi\Sdk\Resources\Artisan;
use Cipi\Sdk\Resources\AuditLog;
use Cipi\Sdk\Resources\AuthJson;
use Cipi\Sdk\Resources\Aws;
use Cipi\Sdk\Resources\Backups;
use Cipi\Sdk\Resources\Balancers;
use Cipi\Sdk\Resources\Bans;
use Cipi\Sdk\Resources\BasicAuth;
use Cipi\Sdk\Resources\Databases;
use Cipi\Sdk\Resources\DeployConfig;
use Cipi\Sdk\Resources\Deploys;
use Cipi\Sdk\Resources\DisableFunctions;
use Cipi\Sdk\Resources\Disk;
use Cipi\Sdk\Resources\Docker;
use Cipi\Sdk\Resources\Encryption;
use Cipi\Sdk\Resources\Env;
use Cipi\Sdk\Resources\Go;
use Cipi\Sdk\Resources\Health;
use Cipi\Sdk\Resources\IpWhitelist;
use Cipi\Sdk\Resources\Jobs;
use Cipi\Sdk\Resources\Limits;
use Cipi\Sdk\Resources\LogForwarding;
use Cipi\Sdk\Resources\Logs;
use Cipi\Sdk\Resources\Mailer;
use Cipi\Sdk\Resources\Metrics;
use Cipi\Sdk\Resources\Monitor;
use Cipi\Sdk\Resources\Nginx;
use Cipi\Sdk\Resources\NodeApps;
use Cipi\Sdk\Resources\Notifications;
use Cipi\Sdk\Resources\ObjectCache;
use Cipi\Sdk\Resources\Octane;
use Cipi\Sdk\Resources\Optimizer;
use Cipi\Sdk\Resources\Packages;
use Cipi\Sdk\Resources\PageCache;
use Cipi\Sdk\Resources\PhpIni;
use Cipi\Sdk\Resources\PhpVersions;
use Cipi\Sdk\Resources\PointInTime;
use Cipi\Sdk\Resources\Previews;
use Cipi\Sdk\Resources\Protocols;
use Cipi\Sdk\Resources\Proxies;
use Cipi\Sdk\Resources\RealIp;
use Cipi\Sdk\Resources\Redirects;
use Cipi\Sdk\Resources\Run;
use Cipi\Sdk\Resources\Rust;
use Cipi\Sdk\Resources\Sbom;
use Cipi\Sdk\Resources\Search;
use Cipi\Sdk\Resources\SecurityScanner;
use Cipi\Sdk\Resources\Server;
use Cipi\Sdk\Resources\ServerDomain;
use Cipi\Sdk\Resources\Serverless;
use Cipi\Sdk\Resources\Services;
use Cipi\Sdk\Resources\Shield;
use Cipi\Sdk\Resources\SlowQueries;
use Cipi\Sdk\Resources\Smtp;
use Cipi\Sdk\Resources\SshKeys;
use Cipi\Sdk\Resources\SshPort;
use Cipi\Sdk\Resources\Ssl;
use Cipi\Sdk\Resources\Storage;
use Cipi\Sdk\Resources\Swap;
use Cipi\Sdk\Resources\Sync;
use Cipi\Sdk\Resources\Traffic;
use Cipi\Sdk\Resources\Updates;
use Cipi\Sdk\Resources\Valkey;
use Cipi\Sdk\Resources\Waf;
use Cipi\Sdk\Resources\Webhooks;
use Cipi\Sdk\Resources\Wordpress;
use Cipi\Sdk\Resources\Www;
use Cipi\Sdk\Resources\Yml;
use Cipi\Sdk\Resources\ZeroTrust;

final class Cipi
{
    public const VERSION = Options::VERSION;

    private readonly Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public static function connect(string $baseUrl, string $token, array $options = []): self
    {
        return new self(new Client($baseUrl, $token, Options::fromArray($options)));
    }

    public function apps(): Apps
    {
        return new Apps($this->client);
    }

    public function limits(): Limits
    {
        return new Limits($this->client);
    }

    /** PHP functions disabled for one app, in its PHP-FPM pool (API 1.56+, Cipi 5.28.1+). */
    public function disableFunctions(): DisableFunctions
    {
        return new DisableFunctions($this->client);
    }

    /** The PHP settings (php.ini) of the server and of each app (API 1.63+, Cipi 6.0+). */
    public function phpIni(): PhpIni
    {
        return new PhpIni($this->client);
    }

    /** What an app's release is made of: CycloneDX, SPDX or a summary (API 1.57+, Cipi 5.29.0+). */
    public function sbom(): Sbom
    {
        return new Sbom($this->client);
    }

    /** Shield per app: rate limits, IP rules, blocked paths, refused bots, the WAF (API 1.63+, Cipi 6.0+). */
    public function shield(): Shield
    {
        return new Shield($this->client);
    }

    /** The WAF engine of the server (Coraza): state, install, upgrade, what happens when it fails (API 1.63+, Cipi 6.0+). */
    public function waf(): Waf
    {
        return new Waf($this->client);
    }

    /** The Security Scanner per app: scans, reports, a register of issues, errors from the logs (API 1.63+, Cipi 6.0+). */
    public function securityScanner(): SecurityScanner
    {
        return new SecurityScanner($this->client);
    }

    /** Balancers: one name, several servers behind it — HTTP and TCP (API 1.63+, Cipi 6.0+). */
    public function balancers(): Balancers
    {
        return new Balancers($this->client);
    }

    /** Cipi Optimizer: change what an app answers, inside nginx — redirects, pages, translations, performance (API 1.63+, Cipi 6.0+). */
    public function optimizer(): Optimizer
    {
        return new Optimizer($this->client);
    }

    /** Traffic per app, from nginx's own log: requests, statuses, bytes, the slowest paths (API 1.63+, Cipi 6.0+). */
    public function traffic(): Traffic
    {
        return new Traffic($this->client);
    }

    /** Analytics per app: requests, visitors new and returning, countries, addresses — kept up to 24 months (API 1.63+, Cipi 6.0+). */
    public function analytics(): Analytics
    {
        return new Analytics($this->client);
    }

    /** The server's swap: size, on or off, swappiness (API 1.63+, Cipi 6.0+). */
    public function swap(): Swap
    {
        return new Swap($this->client);
    }

    /** Point-in-time recovery of a database: back to any second, always into a new database (API 1.63+, Cipi 6.0+). */
    public function pitr(): PointInTime
    {
        return new PointInTime($this->client);
    }

    /** The slow query log of the database server, and its digest by query (API 1.63+, Cipi 6.0+). */
    public function slowQueries(): SlowQueries
    {
        return new SlowQueries($this->client);
    }

    /** WordPress per app: updates with a snapshot, rollback, a link into wp-admin (API 1.63+, Cipi 6.0+). */
    public function wordpress(): Wordpress
    {
        return new Wordpress($this->client);
    }

    /** Auxiliary services with Docker — presets, any image, Compose projects — published on 127.0.0.1 only (API 1.63+, Cipi 6.0+). */
    public function docker(): Docker
    {
        return new Docker($this->client);
    }

    /** Cipi Mailer: an SMTP service to send mail through, for any number of domains (API 1.63+, Cipi 6.0+). */
    public function mailer(): Mailer
    {
        return new Mailer($this->client);
    }

    /** Cipi Storage: S3 object storage beside the apps, shared between them (API 1.63+, Cipi 6.0+). */
    public function storage(): Storage
    {
        return new Storage($this->client);
    }

    /** Encryption at rest: its state (read-only — a disk's key is the server's shell) (API 1.63+, Cipi 6.0+). */
    public function encryption(): Encryption
    {
        return new Encryption($this->client);
    }

    /** The SSH port, moved in two steps so a mistake cannot lock the server out (API 1.63+, Cipi 6.0+). */
    public function sshPort(): SshPort
    {
        return new SshPort($this->client);
    }

    /** The visitor's real address behind a proxy, a CDN, a tunnel or a load balancer (API 1.63+, Cipi 6.0+). */
    public function realIp(): RealIp
    {
        return new RealIp($this->client);
    }

    /** Log forwarding to a syslog server: its state and a test line (set at the server's shell) (API 1.63+, Cipi 6.0+). */
    public function logForwarding(): LogForwarding
    {
        return new LogForwarding($this->client);
    }

    /** The audit trail of the panel API, and its hash chain (API 1.57+, ability audit-view). */
    public function auditLog(): AuditLog
    {
        return new AuditLog($this->client);
    }

    /** SES mail and S3 storage for an app on EC2 (API 1.58+, Cipi 5.30.0+). Nothing here deletes. */
    public function aws(): Aws
    {
        return new Aws($this->client);
    }

    /**
     * The addresses fail2ban and CrowdSec keep out: who, where one address is banned (API 1.59+,
     * Cipi 5.31.0+), and lifting its bans — all, or one source such as recidive.
     */
    public function bans(): Bans
    {
        return new Bans($this->client);
    }

    /** A Laravel app on AWS Lambda with Bref (API 1.59+, Cipi 5.31.0+). No artisan on Lambda, no uninstall. */
    public function serverless(): Serverless
    {
        return new Serverless($this->client);
    }

    public function basicAuth(): BasicAuth
    {
        return new BasicAuth($this->client);
    }

    public function env(): Env
    {
        return new Env($this->client);
    }

    public function authJson(): AuthJson
    {
        return new AuthJson($this->client);
    }

    public function artisan(): Artisan
    {
        return new Artisan($this->client);
    }

    public function run(): Run
    {
        return new Run($this->client);
    }

    public function deployConfig(): DeployConfig
    {
        return new DeployConfig($this->client);
    }

    public function yml(): Yml
    {
        return new Yml($this->client);
    }

    public function logs(): Logs
    {
        return new Logs($this->client);
    }

    public function aliases(): Aliases
    {
        return new Aliases($this->client);
    }

    public function www(): Www
    {
        return new Www($this->client);
    }

    public function redirects(): Redirects
    {
        return new Redirects($this->client);
    }

    public function proxies(): Proxies
    {
        return new Proxies($this->client);
    }

    /** An app's own nginx directives (API 1.44+, Cipi 5.14+). */
    public function nginx(): Nginx
    {
        return new Nginx($this->client);
    }

    /** The nginx page cache of an app (API 1.47+, Cipi 5.17+). Not OPcache, which is always on. */
    public function cache(): PageCache
    {
        return new PageCache($this->client);
    }

    /** The WordPress object cache of an app: a Valkey of its own, its lines in wp-config.php (API 1.50+, Cipi 5.20+). */
    public function objectCache(): ObjectCache
    {
        return new ObjectCache($this->client);
    }

    /** The PHP of an Octane app and its FrankenPHP build (API 1.47+, Cipi 5.17+). */
    public function octane(): Octane
    {
        return new Octane($this->client);
    }

    /** Valkey per app, for the whole server (API 1.47+, Cipi 5.17+). */
    public function valkey(): Valkey
    {
        return new Valkey($this->client);
    }

    public function node(): NodeApps
    {
        return new NodeApps($this->client);
    }

    /** The Rust toolchain of Laravel Rust apps (API 1.52+, Cipi 5.23+). */
    public function rust(): Rust
    {
        return new Rust($this->client);
    }

    /** The Go of Laravel Go apps (API 1.54+, Cipi 5.25+). */
    public function go(): Go
    {
        return new Go($this->client);
    }

    /** The server's own wildcard domain: webhooks Cipi answers, a name for the API, previews (API 1.53+, Cipi 5.24+). */
    public function serverDomain(): ServerDomain
    {
        return new ServerDomain($this->client);
    }

    /** The Git webhook of an app, of every type: who answers a push, automatic deploys, a new secret (API 1.53+, Cipi 5.24+). */
    public function webhooks(): Webhooks
    {
        return new Webhooks($this->client);
    }

    /** Previews of a branch: an app of its own under the server's domain, removed with the branch (API 1.53+, Cipi 5.24+). */
    public function previews(): Previews
    {
        return new Previews($this->client);
    }

    public function deploys(): Deploys
    {
        return new Deploys($this->client);
    }

    public function ssl(): Ssl
    {
        return new Ssl($this->client);
    }

    public function databases(): Databases
    {
        return new Databases($this->client);
    }

    public function backups(): Backups
    {
        return new Backups($this->client);
    }

    public function php(): PhpVersions
    {
        return new PhpVersions($this->client);
    }

    public function ssh(): SshKeys
    {
        return new SshKeys($this->client);
    }

    public function services(): Services
    {
        return new Services($this->client);
    }

    public function smtp(): Smtp
    {
        return new Smtp($this->client);
    }

    /** Every notification channel and trigger (API 1.42+, Cipi 5.12+). smtp() stays for the SMTP-only routes. */
    public function notifications(): Notifications
    {
        return new Notifications($this->client);
    }

    public function health(): Health
    {
        return new Health($this->client);
    }

    public function search(): Search
    {
        return new Search($this->client);
    }

    public function packages(): Packages
    {
        return new Packages($this->client);
    }

    public function monitor(): Monitor
    {
        return new Monitor($this->client);
    }

    public function metrics(): Metrics
    {
        return new Metrics($this->client);
    }

    public function disk(): Disk
    {
        return new Disk($this->client);
    }

    public function zeroTrust(): ZeroTrust
    {
        return new ZeroTrust($this->client);
    }

    /** HTTP/2 and HTTP/3 for the whole server, each off until turned on (API 1.51+, Cipi 5.22+). */
    public function protocols(): Protocols
    {
        return new Protocols($this->client);
    }

    /** How the server updates Cipi: the release signature check and the delay. */
    public function updates(): Updates
    {
        return new Updates($this->client);
    }

    /** Apps sent to another server: key, check, trust, push. */
    public function sync(): Sync
    {
        return new Sync($this->client);
    }

    public function jobs(): Jobs
    {
        return new Jobs($this->client);
    }

    public function server(): Server
    {
        return new Server($this->client);
    }

    public function ipWhitelist(): IpWhitelist
    {
        return new IpWhitelist($this->client);
    }

    /**
     * Poll a 202 response, or a job id, until the job finishes. Without a
     * timeout: two hours for a deploy, five minutes for any other job.
     *
     * @param  string|array<string, mixed>  $job
     * @return array<string, mixed>
     */
    public function wait(string|array $job, ?int $timeoutSeconds = null, float $intervalSeconds = 1.0): array
    {
        return $this->jobs()->wait($job, $timeoutSeconds, $intervalSeconds);
    }

    /**
     * Escape hatch for an endpoint this release does not wrap yet.
     * The path is relative to `/api`, for example `/apps`.
     *
     * @param  array<string, mixed>|null  $json
     * @param  array<string, scalar|null>  $query
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, ?array $json = null, array $query = []): array
    {
        return $this->client->request($method, $path, $json, $query);
    }

    /**
     * @return array{version: string}
     */
    public function __debugInfo(): array
    {
        return ['version' => self::VERSION];
    }
}
