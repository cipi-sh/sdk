<p align="center">
  <a href="https://cipi.sh">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="https://cipi.sh/brand/cipi-logo-dark.svg">
      <img src="https://cipi.sh/brand/cipi-logo.svg" alt="Cipi" height="56">
    </picture>
  </a>
</p>

# cipi/sdk

PHP client for the [Cipi](https://cipi.sh) panel API. One Sanctum token is enough to manage apps, deploys, domains, databases, and the server from PHP, Laravel, Symfony, or any other framework.

The package talks only to the REST API (`/api/*`). It does not open SSH and it does not shell out to `cipi` on the machine where your code runs.

Documentation: [cipi.sh/docs/php-sdk](https://cipi.sh/docs/php-sdk).

## Requirements

- PHP 8.2+
- `ext-curl` and `ext-json`
- A Cipi server with `cipi/api` installed and a token from `cipi api token create`

Laravel 11, 12, and 13 can use the service provider and facade. They are optional.

## Install

```bash
composer require cipi/sdk
```

Create a token on the server and grant only the abilities this application needs (`apps-view`, `deploy-manage`, and so on). The panel returns `403` when the token is missing an ability.

## Quick start

```php
use Cipi\Sdk\Cipi;

$cipi = Cipi::connect(
    baseUrl: 'https://api.example.com',
    token: getenv('CIPI_TOKEN') ?: '',
);

$apps = $cipi->apps()->list();

$job = $cipi->deploys()->start('shop');
$result = $cipi->wait($job);
```

`https://api.example.com` and `https://api.example.com/api` are both accepted. Plain `http://` is rejected unless you pass `allow_http: true` for a local panel.

Responses are the JSON body as an associative array. Writes that the panel queues return `job_id` and `status: pending`. `wait()` polls `GET /api/jobs/{id}` until the job is `completed` or `failed`. With cipi/api 1.36.1+ the token must hold the ability the job was created under (the one of the call that queued it: `deploy-manage` for a deploy, `dbs-manage` for a database password, …); without it `GET /api/jobs/{id}` answers 404, the same as an unknown id, and `wait()` throws `NotFoundException`.

## Laravel

The service provider is discovered automatically.

```dotenv
CIPI_BASE_URL=https://api.example.com
CIPI_TOKEN=
CIPI_TIMEOUT=30
CIPI_ALLOW_HTTP=false
```

```bash
php artisan vendor:publish --tag=cipi-config
```

```php
use Cipi\Sdk\Laravel\Facades\Cipi;

$apps = Cipi::apps()->list();
```

Or inject the client:

```php
public function __construct(private Cipi\Sdk\Cipi $cipi) {}
```

One container binding talks to one server. For several servers, call `Cipi::connect()` with each endpoint and token.

## Other frameworks

Symfony, Slim, WordPress, or a script: construct the client yourself and pass it through your container. There is no framework-specific bundle to install.

```php
$cipi = Cipi::connect($_ENV['CIPI_BASE_URL'], $_ENV['CIPI_TOKEN']);
```

## What you can call

| Client | Panel |
| --- | --- |
| `apps()` | list, get, create, update, delete, suspend, unsuspend, fix permissions, recreate webhook; clone (a custom app too) and status — scheduler, processes, database and Valkey sizes, checks on the `.env` (API 1.55+, Cipi 5.26+) |
| `limits()` | FPM, memory, workers, and the soft disk limit |
| `disableFunctions()` | PHP functions disabled for one app, in its PHP-FPM pool: list, add (API 1.56+, Cipi 5.28.1+); taking one off is the server's shell |
| `phpIni()` | the PHP settings (php.ini) of the server and of each app: `server()`, `app()`, `keys()`, `setServer()`, `setApp()`, `unsetServer()`, `unsetApp()` — memory and upload limits, timeouts, error display, OPcache (API 1.63+, Cipi 6.0+) |
| `shield()` | shield per app: rate limits, IP rules, blocked paths, refused bots, the WAF: `all()`, `get()`, `apply()`, `harden()`, `off()`, `wafEvents()`, `wafTop()`, `wafTest()` (API 1.63+, Cipi 6.0+) |
| `waf()` | the WAF engine of the server (Coraza): state, install, upgrade, what happens when it fails: `status()`, `install()`, `upgrade()`, `restart()`, `failure()` (API 1.63+, Cipi 6.0+) |
| `securityScanner()` | the Security Scanner per app: scans, reports, a register of issues, errors from the logs: `all()`, `status()`, `enable()`, `set()`, `disable()`, `scan()`, `issues()`, `markIssue()`, `reports()`, `report()`, `latestReport()`, `reportPage()`, `errors()`, `tools()`, `installTools()`, `updateTools()`, `setWpscanToken()`, `clearWpscanToken()` (API 1.63+, Cipi 6.0+) |
| `balancers()` | balancers: one name, several servers behind it — HTTP and TCP: `all()`, `get()`, `create()`, `apply()`, `drain()`, `undrain()`, `maintenance()`, `domain()`, `ssl()`, `stats()`, `check()`, `delete()` (API 1.63+, Cipi 6.0+) |
| `optimizer()` | cipi Optimizer: change what an app answers, inside nginx — redirects, pages, translations, performance: `all()`, `engine()`, `installEngine()`, `status()`, `rules()`, `init()`, `apply()`, `setEnabled()`, `preview()`, `versions()`, `rollback()`, `translations()`, `setTranslations()`, `missing()`, `clearMissing()`, `images()` (API 1.63+, Cipi 6.0+) |
| `traffic()` | traffic per app, from nginx's own log: requests, statuses, bytes, the slowest paths: `all()`, `app()`, `timing()`, `setTiming()` (API 1.63+, Cipi 6.0+) |
| `analytics()` | analytics per app: requests, visitors new and returning, countries, addresses — kept up to 24 months: `all()`, `get()`, `enable()`, `set()`, `disable()`, `purge()`, `geo()`, `updateGeo()` (API 1.63+, Cipi 6.0+) |
| `swap()` | the server's swap: size, on or off, swappiness: `get()`, `resize()`, `setEnabled()`, `swappiness()` (API 1.63+, Cipi 6.0+) |
| `pitr()` | point-in-time recovery of a database: back to any second, always into a new database: `status()`, `enable()`, `disable()`, `base()`, `points()`, `recover()` (API 1.63+, Cipi 6.0+) |
| `slowQueries()` | the slow query log of the database server, and its digest by query: `status()`, `enable()`, `disable()`, `digest()`, `clear()` (API 1.63+, Cipi 6.0+) |
| `wordpress()` | wordPress per app: updates with a snapshot, rollback, a link into wp-admin: `all()`, `status()`, `update()`, `updateDatabase()`, `snapshots()`, `rollback()`, `login()` (API 1.63+, Cipi 6.0+) |
| `docker()` | auxiliary services with Docker — presets, any image, Compose projects from Git or a compose file, private registries — published on 127.0.0.1 only: `all()`, `presets()`, `install()`, `add()`, `addImage()`, `addFromGit()`, `stage()`, `addStaged()`, `deployKey()`, `login()`, `logout()`, `get()`, `env()`, `start()`, `stop()`, `restart()`, `logs()`, `pull()`, `remove()` (API 1.63+, Cipi 6.0+) |
| `mailer()` | cipi Mailer: an SMTP service to send mail through, for any number of domains: `status()`, `check()`, `install()`, `port()`, `restrictAccess()`, `openAccess()`, `setEnabled()`, `tls()`, `domains()`, `addDomain()`, `domain()`, `domainLimit()`, `rotateKey()`, `removeDomain()`, `users()`, `addUser()`, `resetPassword()`, `removeUser()`, `relay()`, `relayOff()`, `test()`, `queue()`, `flushQueue()`, `deleteQueued()`, `clearQueue()`, `log()` (API 1.63+, Cipi 6.0+) |
| `storage()` | cipi Storage: S3 object storage beside the apps, shared between them: `status()`, `install()`, `buckets()`, `createBucket()`, `bucket()`, `quota()`, `deleteBucket()`, `keys()`, `createKey()`, `key()`, `deleteKey()`, `allow()`, `deny()`, `link()`, `unlink()`, `lifecycle()`, `lifecycleOff()`, `cors()`, `corsOff()`, `makePublic()`, `makePrivate()`, `endpoint()`, `endpointOff()` (API 1.63+, Cipi 6.0+) |
| `encryption()` | encryption at rest: its state (read-only — a disk's key is the server's shell): `status()` (API 1.63+, Cipi 6.0+) |
| `sshPort()` | the SSH port, moved in two steps so a mistake cannot lock the server out: `get()`, `move()`, `confirm()`, `revert()` (API 1.63+, Cipi 6.0+) |
| `realIp()` | the visitor's real address behind a proxy, a CDN, a tunnel or a load balancer: `sources()`, `proxy()`, `tunnel()`, `cdn()`, `url()`, `proxyProtocol()` (API 1.63+, Cipi 6.0+) |
| `logForwarding()` | log forwarding to a syslog server: its state and a test line (set at the server's shell): `status()`, `test()` (API 1.63+, Cipi 6.0+) |
| `sbom()` | What an app's release is made of — Composer, Cargo, Go, npm, WordPress: `cyclonedx()` (CycloneDX 1.6), `spdx()` (SPDX 2.3), `summary()`; a past release, dev dependencies (API 1.57+, Cipi 5.29.0+) |
| `auditLog()` | Who changed what: the panel API's audit trail — what was changed, read or refused, by which token, from where — and, API 1.58+ with Cipi 5.30.0+, the server's ledger of changes made over SSH, by cron and timers (`server()`); `verify()` of the hash chains (ability `audit-view`) |
| `aws()` | SES mail and S3 storage for an app on EC2: the server's state and the IAM policies to create, `install()`; an app's identity (DKIM records, sandbox), bucket and `doctor()`; mail and storage on and off, `sync()` of existing files, `rotateKey()` (API 1.58+, Cipi 5.30.0+); its database on RDS, cache on ElastiCache, jobs on SQS, and the server's `instances()` (API 1.60+, Cipi 5.32.0+); deleting is the server's shell |
| `serverless()` | A Laravel app on AWS Lambda with Bref: the server's set-up (`setup()`, NAT through the server or a gateway); an app's state, `doctor()`, `logs()`, `eject()`; `enableOffload()` (some routes), `enablePrimary()` (the whole app behind CloudFront), `disable()`, `deploy()`, `syncEnv()`, `cutover()`, `failback()` (API 1.59+, Cipi 5.31.0+); artisan on Lambda and uninstall are the server's shell |
| `basicAuth()` | HTTP Basic Auth status, enable, disable |
| `env()` | read and merge `.env` keys; reorder them (API 1.43+, Cipi 5.13+) |
| `authJson()` | shared Composer `auth.json` (not Basic Auth) |
| `artisan()` | Artisan as an async job (`tinker` is rejected by the panel) |
| `run()` | whitelisted non-interactive commands; `commandsFor($app)` adds what is worth running in an app by its type — WP-CLI, the Symfony console, npm (API 1.53+) |
| `deployConfig()` | structured Deployer options; with Cipi 5.18.0+ also `build_timeout` and `step_timeout` — seconds the frontend build and every other command of a deploy may run |
| `yml()` | the app's `cipi.yml`: status and plan, apply, auto-apply on / off |
| `logs()` | the app's own log (`app`: Laravel's, Symfony's, WordPress's, a Node process's), nginx, php, worker, deploy |
| `aliases()`, `www()`, `redirects()`, `proxies()` | domains, apex redirects, path redirects, prefix proxies |
| `node()` | Node runtimes (list, install, upgrade, default, remove), app status, blue/green restart |
| `rust()` | The Rust toolchain of Laravel Rust apps: status, install, update, prune, an app's build cache (API 1.52+, Cipi 5.23+) |
| `go()` | The Go of Laravel Go apps: status, install, update, an app's caches (API 1.54+, Cipi 5.25+) |
| `serverDomain()` | the server's own wildcard domain: show, set and remove (jobs), write the webhook endpoints again (API 1.53+, Cipi 5.24+) |
| `webhooks()` | the Git webhook of an app, of every type: who answers a push, automatic deploys on / off, a new secret (API 1.53+, Cipi 5.24+) |
| `previews()` | previews of a branch: list, create, keep, delete (API 1.53+, Cipi 5.24+) |
| `deploys()` | deploy, rollback — with Deployer's verbosity when asked (API 1.62+, Cipi 5.34+) —, unlock, live status, history, last run of every app, audit ledger |
| `ssl()` | install a certificate (HTTP-01 or Cloudflare DNS-01), force HTTPS, DNS accounts; a certificate of your own: show, install, remove (API 1.54+, Cipi 5.25+); the CAs of your own the server trusts and the ACME CA new certificates come from (API 1.61+, Cipi 5.33+) |
| `databases()` | engines, create, link to an app, backup, restore from the server or from a local dump, password; uninstall a database server or replace it, after its plan (API 1.62+, Cipi 5.34+) |
| `backups()` | backup status, the setup on the server, S3 buckets and SFTP servers on a par, profiles, runs, run now, verify, the encryption key, the retention |
| `php()`, `ssh()`, `services()`, `smtp()` | PHP versions, cipi user keys, services, SMTP |
| `health()`, `search()` | HTTP healthchecks, Meilisearch / Scout |
| `nginx()` | an app's own nginx directives: show, replace, remove (API 1.44+, Cipi 5.14+; a subset of nginx's language from the API) |
| `cache()` | the nginx page cache of an app: status, on / off with ttl and size, on disk or in memory (API 1.50+, Cipi 5.20+), the paths it never caches, the cookies of its own that keep a request out of it (API 1.63+, Cipi 6.0+), empty it; every app's (API 1.47+, Cipi 5.17+); from API 1.63 with Cipi 6.0, `params()` — tracking parameters of the app's own the cache ignores — and `warm()` / `warmNow()` |
| `objectCache()` | the WordPress object cache of an app: a Valkey of its own and its lines in wp-config.php — status, on with its memory, off, empty it (API 1.50+, Cipi 5.20+) |
| `octane()` | the PHP of an Octane app: show, put it on a version by its number, restart; FrankenPHP builds and their upgrade (API 1.47+, Cipi 5.17+) |
| `valkey()` | Valkey per app: who is on the shared instance, give an app its own, move it back, restart, empty the shared one (API 1.47+, Cipi 5.17+) |
| `packages()` | optional host packages: the catalog, install and remove an entry (install / remove: API 1.44+, Cipi 5.14+) |
| `monitor()`, `disk()` | read-only host insights |
| `zeroTrust()` | Cloudflare Tunnel (read-only) and the mesh network — Tailscale or NetBird: status, join, leave, close and reopen SSH and 80/443, Tailscale SSH (API 1.48+, Cipi 5.18+, ability `zt-manage`) |
| `protocols()` | HTTP/2 and HTTP/3 for the whole server, each off until turned on: status, on, off (API 1.51+, Cipi 5.22+, abilities `firewall-view`, `firewall-manage`) |
| `bans()` | The addresses fail2ban and CrowdSec keep out: `list()` by jail with what is left of each ban, `check()` where one address is banned and until when, `lift()` every ban of it or one source — `recidive` (repeat offenders), `sshd`, `crowdsec` (`check()` and `lift()` of one source: API 1.59+, Cipi 5.31.0+; abilities `firewall-view`, `firewall-manage`) |
| `updates()` | how the server updates Cipi: only releases signed by a trusted key, a delay before a new release is installed — both off by default (API 1.48+, Cipi 5.18+, abilities `updates-view`, `updates-manage`) |
| `sync()` | apps sent to another server (`cipi sync`): this server's key, a check of the target, trust and untrust a key, the transfer as a job — no passphrase to handle (API 1.48+, Cipi 5.18+, ability `sync-manage`) |
| `metrics()` | metrics & health history: overview, series, uptime, events, retention, heartbeat (API 1.41+, Cipi 5.11+) |
| `notifications()` | every notification channel (SMTP, Resend, SES, Slack, Discord, Mattermost, Google Chat, Telegram, ntfy, Pushover, webhook) and trigger: add, update, test, enable/disable, remove; triggers on/off (API 1.42+, Cipi 5.12+); the time zone and the server name they use (API 1.47+, Cipi 5.17+) |
| `server()->status()` | same snapshot as `cipi status` |
| `ipWhitelist()` | API client allowlist |
| `jobs()->get()` / `wait()` | async job status |
| `request()` | any `/api` path this release does not wrap yet |

A few examples:

```php
$cipi->apps()->create([
    'user' => 'shop',
    'domain' => 'shop.example.com',
    'repository' => 'git@github.com:acme/shop.git',
    'branch' => 'main',
    'php' => '8.4',
    'node_build' => 'npm ci && npm run build',
]);

$cipi->limits()->update('shop', ['fpm_max_children' => 10, 'disk_limit_gb' => 5]);

$cipi->env()->update('shop', ['APP_ENV' => 'production'], ['TELESCOPE_ENABLED']);
$cipi->env()->reorder('shop', ['APP_NAME', 'APP_ENV', 'APP_KEY', 'DB_HOST' /* … every key, once */]);

$cipi->databases()->create('shop', 'pgsql');

$cipi->redirects()->add('shop', '/blog/', 'https://blog.example.com', 301, true);

$cipi->ssl()->install('shop', dns: 'cloudflare', account: 'prod', wildcard: true);

// A certificate of your own, served instead of the Let's Encrypt one
$cipi->ssl()->installCustomFromFiles('shop', '/secure/fullchain.pem', '/secure/privkey.pem');
$cipi->ssl()->custom('shop')['data']['days_left'];   // nothing renews it: watch this
$cipi->ssl()->removeCustom('shop');                  // back to Let's Encrypt

// A server on a private network: trust the company's CA, ask its ACME server for certificates
$cipi->ssl()->trustFromFile('/secure/root-ca.pem');
$cipi->ssl()->setAcme('https://ca.internal:9000/acme/acme/directory');
$cipi->ssl()->acme()['data']['reachable'];

$cipi->disk()->usage();

$cipi->logs()->get('shop', type: 'laravel', perPage: 100);
```

WordPress, Symfony and Laravel Rust apps (cipi/api 1.52.0+, Cipi 5.23.0+) are created with `framework`. Each deploys from Git with zero downtime, so `repository` is required, as for a Laravel app:

```php
// WordPress from Git (Bedrock: add 'docroot' => 'web'). Its database is made with it.
$cipi->apps()->create(['user' => 'blog', 'domain' => 'blog.example.com',
    'repository' => 'git@github.com:acme/blog.git', 'framework' => 'wordpress']);

// Symfony on PostgreSQL (its database is made with it), with a Messenger worker and the Scheduler's
$cipi->apps()->create(['user' => 'api', 'domain' => 'api.example.com',
    'repository' => 'git@github.com:acme/api.git', 'framework' => 'symfony',
    'engine' => 'pgsql', 'worker' => 'async', 'scheduler' => true]);

// Laravel Rust (experimental): compiled on deploy, blue/green. Inertia SSR on, no scheduler.
$cipi->apps()->create(['user' => 'fast', 'domain' => 'fast.example.com',
    'repository' => 'git@github.com:acme/fast.git', 'framework' => 'laravel-rust',
    'ssr' => true, 'scheduler' => false]);

// Laravel Go (experimental; cipi/api 1.54.0+, Cipi 5.25.0+): go build on deploy, blue/green.
$cipi->apps()->create(['user' => 'gopher', 'domain' => 'gopher.example.com',
    'repository' => 'git@github.com:acme/gopher.git', 'framework' => 'laravel-go',
    'ssr' => true, 'go_main' => './cmd/server']);   // go_main: only when the program is not in the root
```

`no_db` creates the app without a database (WordPress, Symfony and Laravel Rust get one named like the app); `queue`, `scheduler` and `ssr` (Laravel Rust and Laravel Go) are also accepted by `apps()->update()`, and `go_main` for a Laravel Go app. A Symfony app's `worker` is `true` for the `async` transport or a list such as `'high,async'`. `apps()->list()` and `apps()->get()` report `framework` (`wordpress`, `symfony`, `laravel-rust` or `null`). A site uploaded over SFTP, with no repository, is a custom app (`'custom' => true`).

`db` (custom and Node apps, Cipi 5.18.0+) is the name of a new database to create with the app — `$cipi->apps()->create(['user' => 'blog', 'domain' => 'blog.example.com', 'custom' => true, 'docroot' => 'www', 'db' => 'wpblog'])` — linked to it, with its credentials in the job's `data.result.database`; `engine` picks its engine. A Laravel app is created with its own database.

`node_build` (Laravel apps only) is the asset build Cipi runs inside every deploy, before the release goes live. It starts with `npm`, `npx`, `yarn`, `pnpm`, `bun`, or `node`, allows `&&` and `;`, refuses pipes, redirects, backticks, and `$( )`, and is at most 200 characters. The panel validates it and answers 422 (`ValidationException`) on a bad command or on a custom or Node app (Node apps take `build`). Needs cipi/api 1.34.0+ and Cipi CLI 5.6.0+.

The same versions report whether the app's deploy key can read its repository. The `app-create` job result, and the `app-edit` result when the repository or branch changed, carry `repository_access`; `app-create` also carries `build`. The check never fails the job, so look at it after `wait()`:

```php
$job = $cipi->wait($cipi->apps()->create([/* ... */]));
$access = $job['data']['result']['repository_access'] ?? null;

if ($access !== null && $access['status'] !== 'ok') {
    // 'nobranch': readable, but no such branch. 'denied': the key cannot read it.
    // $access['error'] is the git line, $access['hint'] the CLI fix Cipi suggests,
    // e.g. "cipi git github-token <token> && cipi git refresh shop".
}
```

`status` is `ok`, `nobranch`, or `denied`; `branch`, `error`, and `hint` are optional. On older servers, and on apps without a repository, the key is absent.

`env` is the app's environment label, `production` by default: `staging`, `preview-42`, and so on. Lowercase letters, digits, `-` and `_`, 1 to 32 characters, starting with a letter or digit (`^[a-z0-9][a-z0-9_-]{0,31}$`); anything else is a 422 (`ValidationException`). Set it on create, change it with `update()`, and read it from `list()` and `get()`. It decides which `cipi.yml` the app reads (see below). Needs cipi/api 1.36.0+ and Cipi CLI 5.8.0+: an older panel ignores the attribute and omits the key, so treat a missing `env` as `production`.

```php
$cipi->apps()->create([
    'user' => 'shop',
    'domain' => 'staging.shop.example.com',
    'repository' => 'git@github.com:acme/shop.git',
    'branch' => 'develop',
    'env' => 'staging',
]);

$cipi->apps()->update('shop', ['env' => 'preview']);

$env = $cipi->apps()->get('shop')['data']['env'] ?? 'production';
```

### SBOM and audit trail

```php
// CycloneDX 1.6 of the live release — what Dependency-Track, OSV-Scanner and Grype read
file_put_contents('shop.cdx.json', json_encode($cipi->sbom()->cyclonedx('shop'), JSON_PRETTY_PRINT));

// A release still kept on the server, SPDX 2.3, development dependencies included
$spdx = $cipi->sbom()->spdx('shop', dev: true, release: '20261209101500');

// Who changed what in the last 30 days, and whether the trail is intact
$records = $cipi->auditLog()->list(['days' => 30, 'app' => 'shop'])['data'];
$chain = $cipi->auditLog()->verify()['data']['chain']; // ok | broken | empty

// What was changed on the server itself — sudo cipi over SSH, cron, timers (API 1.58+, Cipi 5.30.0+)
$ssh = $cipi->auditLog()->server(['days' => 7])['data'];   // source: server, origin, operator, key, ip, action, command
$serverChain = $cipi->auditLog()->verify()['data']['server']['chain'] ?? null;
```

The trail records the token; pass `actor` (or `CIPI_ACTOR` in Laravel) to say who, behind it, is acting — a script's name, a deploy bot, a person. It is sent as `X-Cipi-Actor` and recorded as claimed:

```php
$cipi = Cipi::connect($url, $token, ['actor' => 'release-bot']);

// An app acting for its users, from its own server: who, and where they are (API 1.58+)
$cipi = Cipi::connect($url, $token, ['actor' => $user->email, 'actor_ip' => $request->ip()]);
```

`actor_ip` must be one IP address; it is sent as `X-Cipi-Actor-Ip` and recorded as `actor_ip`, claimed, next to the address the API saw.

### AWS: SES and S3 for an app

On a Cipi server that runs on EC2 (API 1.58+, Cipi 5.30.0+). Once: create the two IAM policies `policy()` returns in the AWS console, attach the role to the instance, then `install()`. Its third policy, `server_lambda_policy`, is for [Lambda](#lambda-for-a-laravel-app) only.

```php
$aws = $cipi->aws();

$policies = $aws->policy()['data'];            // boundary_policy, server_policy, with the account filled in
$cipi->jobs()->wait($aws->install());          // the role checked, only root may use it

// Mail through SES: then add the DKIM records at the DNS
$cipi->jobs()->wait($aws->enableMail('shop', 'example.com'));
$records = $aws->get('shop')['data']['mail']['records']; // [{type: CNAME, name, value}, …]
$sandbox = $aws->get('shop')['data']['mail']['sandbox'];  // true: only verified addresses until AWS lifts it

// Files on a bucket of its own, readable by anyone only under avatars/
$cipi->jobs()->wait($aws->enableStorage('shop', ['avatars/']));
$aws->sync('shop', from: 'storage/app/public', to: 'avatars/'); // existing files, nothing deleted

$missing = array_filter($aws->doctor('shop')['data']['checks'], fn ($c) => $c['status'] === 'fail');
$aws->rotateKey('shop');
```

Every change is a job. `disableMail()` and `disableStorage()` put the app's earlier settings back; the identity, the bucket and its files stay. Keys the app already has for AWS are refused unless `force: true`. A `ConflictException` means AWS is not set up or the server is not on EC2. Nothing in the SDK deletes an identity or a bucket, or removes AWS from the server: that is `sudo cipi aws mail|storage <app> destroy` and `sudo cipi aws uninstall` at the server's shell.

### AWS: the database on RDS, the cache on ElastiCache, the jobs on SQS

On a server set up with `aws()` (API 1.60+, Cipi 5.32.0+).
- **Setup.** The account owner attaches a fourth policy, `cipi-server-data`, to the role, and adds the `AppQueues` statement to `cipi-app-boundary`: `policy()` returns both.
- **Instances.** One RDS instance and one ElastiCache instance per server are shared by the apps, each app with a database, a user and a password of its own; `dedicated: true` gives an app one of its own. An instance is created on first use, which takes 5 to 15 minutes.

```php
$aws = $cipi->aws();

// The database: copied from the server (Laravel in maintenance meanwhile), the same engine and version
$cipi->jobs()->wait($aws->enableDatabase('shop'));
$cipi->jobs()->wait($aws->enableDatabase('big', dedicated: true, class: 'db.m7g.large', storage: 100));
$aws->get('shop')['data']['database'];         // instance, attached, endpoint, since — never a password

// The cache, and the sessions (everyone signs in again once)
$cipi->jobs()->wait($aws->enableCache('shop', sessions: true));

// The jobs: <queue>-cipi-shop, each with a dead-letter queue; the first is the default
$cipi->jobs()->wait($aws->enableQueues('shop', ['default', 'pdf']));

foreach ($aws->instances()['data']['instances'] as $i) { /* id, kind, engine, class, shared, status, apps */ }

$aws->disableDatabase('shop');                 // back to the database on the server, as it was
```

- **Defaults.** `enableDatabase()` copies by default. `copy: false` switches without copying; `replace: true` copies over what RDS already holds of the app. WordPress and Symfony have no maintenance mode, so copying them needs `force: true`.
- **Going back.** `disableDatabase()` returns to the server's database. What the app wrote on RDS since it moved stays there, and the API asks for that `yes`, which the SDK sends.
- **Shared cache.** On the shared cache the app reaches only its keys, so `cache:clear` is refused there.
- **Checks before sending.** Class names, storage, queue names, and `replace` with `copy: false` are checked before anything is sent; a bad one throws a `ConfigurationException`.
- **Deleting.** Nothing here deletes a database, a cache, queues or an instance: that is `sudo cipi aws database|cache|queues <app> destroy` and `sudo cipi aws instances destroy` at the server's shell.

### Lambda for a Laravel app

On a server set up with `aws()` (API 1.59+, Cipi 5.31.0+). The account owner adds the Lambda statements to `cipi-app-boundary` and the `cipi-server-lambda` policy to the role (`aws()->policy()` returns both). The app needs `bref/bref` 3, `bref/laravel-bridge` and `bref/secrets-loader`; the database, Valkey, queues and scheduler stay on the server.

```php
$sls = $cipi->serverless();

$fails = array_filter($sls->doctor('shop')['data']['checks'], fn ($c) => $c['status'] === 'fail');

// Some routes on Lambda: the PDFs and the exports; the rest on nginx as before
$cipi->jobs()->wait($sls->enableOffload('shop', ['/pdf/', '/exports/'], memory: 2048, timeout: 120));
$sls->get('shop')['data']['alias_version'];        // the version live; every deploy and rollback moves it

// Or the whole app behind CloudFront, the assets on S3, /exports/ back to the server
$cipi->jobs()->wait($sls->enablePrimary('shop', routesVps: ['/exports/']));
$records = $sls->get('shop')['data']['primary']['cert_records']; // add them at the DNS, then:
$cipi->jobs()->wait($sls->enablePrimary('shop'));                // CloudFront, once the certificate is issued
$job = $cipi->jobs()->wait($sls->cutover('shop'));                // checks, then the CNAME records to set
$cipi->jobs()->wait($sls->failback('shop'));                      // the A records back to the server

$sls->syncEnv('shop');                                 // after changing .env
$lines = $sls->logs('shop', '30m')['data']['lines'];
$yaml = $sls->eject('shop')['data']['yaml'];           // serverless.yml for plain Bref
```

Every change is a job. `enablePrimary()` with `routesVps: []` sends nothing back to the server, left null keeps what is set; settings left null keep their value. `disable()` is refused while cut over. A `ConflictException` means AWS or Lambda is not set up, or Lambda is off for the app. Nothing in the SDK runs artisan on Lambda or removes Lambda from the server: that is `sudo cipi serverless run|uninstall` at the server's shell.

`disableFunctions()->add('shop', ['exec', 'shell_exec'])` is an async job too: it restarts the PHP-FPM of the app's PHP version. Nothing in the SDK takes a function off the list — that is `sudo cipi ini disable remove <function> --app=<app>` on the server.

### PHP settings (php.ini)

```php
$cipi->phpIni()->server();                 // every setting: value, source, set
$cipi->phpIni()->app('shop');              // the same for an app, with server_value — what it follows without a value of its own
$cipi->phpIni()->keys();                   // what can be set, and what cannot with why

$job = $cipi->phpIni()->setServer(['upload_max_filesize' => '64M', 'max_input_vars' => 5000]);
$job = $cipi->phpIni()->setApp('shop', ['memory_limit' => '512M', 'display_errors' => false]);
$job = $cipi->phpIni()->unsetApp('shop', ['memory_limit']);   // it follows the server again
```

A server-wide value is written for every PHP installed, FPM and CLI: web requests, queue workers, artisan and cron alike. An app's goes in its PHP-FPM pool. Writing is an async job — it restarts PHP-FPM, once for all the values of a call — and every pair is checked before any is written: one that is refused changes nothing. `post_max_size` and `memory_limit` are raised with an upload size they would cap, and the job's result says so (`raised`).

Only the settings `keys()` lists as `settable` can be written. `open_basedir`, `disable_functions`, `auto_prepend_file`, `extension` and the like are a `ValidationException`. Nothing in the SDK resets everything at once — that is `sudo cipi ini reset` on the server.

`limits()->update()` is an async job. Pass `disk_limit_gb: null` to clear the soft limit. DNS-01 and the disk limit need Cipi CLI 5.5.0+. `disk()` needs CLI 5.5.2 (older hosts return 503). `ssl()->setDnsAccount()` is synchronous, so the Cloudflare token is not queued, and the panel never returns it.

**A certificate of your own** (API 1.54+, Cipi 5.25+) — one bought from a CA, issued by a company's CA or made by hand — is installed with `ssl()->installCustom($app, $certificate, $privateKey, $chain)` (PEM text) or `ssl()->installCustomFromFiles($app, $certificateFile, $privateKeyFile, $chainFile)`. The call is synchronous: the private key is handed to the server in that request, and is never queued, stored by the API or returned. What the server refuses — a key that is not the certificate's, an expired certificate, one that is not valid for the app's domain — is a `ValidationException` in its words; `notes` in the answer lists what it only warned about (an alias the certificate does not cover, an expiry within 30 days, a missing chain). `ssl()->custom($app)` says whether the app has one, whether it is served with it, its `names`, `issuer`, `expires_at` and `days_left` — never the certificate or the key. Nothing renews it: install the next one the same way. `ssl()->removeCustom($app)` goes back to the Let's Encrypt certificate (or to `http://` when the app has none), and `ssl()->install($app, replaceCustom: true)` issues Let's Encrypt's over it — without `replaceCustom` that is a `ConflictException`.

**A private network** (API 1.61+, Cipi 5.33+) — a server the internet cannot reach, whose apps, panels and Git server have certificates of a CA of the company's own. `ssl()->trust($certificate, $name)` (PEM text) or `ssl()->trustFromFile($file, $name)` adds that CA to the server's trusted CAs: curl and the post-deploy health check, PHP, Git, Composer and certbot on the server then trust what it signs. One CA certificate per call; `data.added` is `false` when it was trusted already. `ssl()->trusted()` lists them and `ssl()->untrust($name)` takes one away. `ssl()->setAcme($server, $eabKid, $eabHmac)` asks every new certificate — apps, previews, panels — of the ACME server of that CA (step-ca, Vault PKI, EJBCA…) instead of Let's Encrypt; the server is asked for its directory first, and one that does not answer or is not trusted is a `ValidationException`. `ssl()->acme()` says which CA it is, whether it answers and the certificates that renew from it (never the HMAC key); `ssl()->removeAcme()` goes back to Let's Encrypt. Each certificate renews where it was issued.

Changing monitor thresholds and Cloudflare's side of Zero Trust (the tunnel, its hostnames, Access, its locks) stay on the server CLI. The API exposes those as read-only, and so does this SDK; the mesh network is managed from here too (below). Disk usage is read-only too; the per-app limit is `limits()`.

### Cipi 6: security in front of an app

```php
// Shield: what stands in front of an app, inside nginx. A part left out stays as it is.
$job = $cipi->shield()->apply('shop', [
    'rate' => [['path' => '/login', 'rate' => '10r/m', 'method' => 'POST']],
    'ip' => [['path' => '/admin', 'allow' => ['203.0.113.0/24']]],
    'block' => ['/xmlrpc.php', '/.env'],
    'bots' => ['lists' => ['ai', 'scanners']],
    'waf' => ['mode' => 'detect'],          // look first; 'block' once the events are clean
]);
$cipi->wait($job['job_id']);

$cipi->shield()->wafEvents('shop', 50, 'would-block');   // what the WAF would have stopped
$cipi->shield()->wafTest('shop', '/search?q=<script>');  // try a request without sending it from outside
$cipi->shield()->harden('shop');                         // the rules that fit the kind of app

// The Security Scanner: a scan is a job, its report is JSON.
$cipi->securityScanner()->enable('shop', profile: 'standard', schedule: 'weekly', at: '03:30', notify: 'issues');
$job = $cipi->securityScanner()->scan('shop', 'deep');
$cipi->wait($job, timeoutSeconds: 1800);
$report = $cipi->securityScanner()->latestReport('shop')['data'];

foreach ($cipi->securityScanner()->issues('shop', severity: 'high')['data']['issues'] as $issue) {
    // SHOP-12 keeps its code from scan to scan
}
$cipi->securityScanner()->markIssue('shop', 'SHOP-12', 'false-positive', 'a test fixture');
$html = $cipi->securityScanner()->reportPage('shop', $report['id'], 'html')['data']['output'];
```

Rules nginx refuses change nothing: it is tested before it is reloaded. The scanner probes only the server's own apps, through 127.0.0.1. The `pentest` profile, which submits forms, runs only with `scan($app, 'pentest', pentestConfirmed: true)` and is never scheduled. Nothing in the SDK removes the WAF engine, and encryption at rest is read (`encryption()->status()`) and nothing else: a disk's key is the server's shell.

### Cipi 6: a balancer, and a deploy without a gap

```php
$job = $cipi->balancers()->create('shoplb', ['10.0.0.11', '10.0.0.12'], domain: 'shop.example.com', method: 'least-conn', health: '/up');
$cipi->wait($job['job_id']);
$cipi->wait($cipi->balancers()->ssl('shoplb', 'on')['job_id']);

// One backend at a time: out, deploy, back.
foreach (['10.0.0.11', '10.0.0.12'] as $backend) {
    $cipi->wait($cipi->balancers()->drain('shoplb', $backend)['job_id']);
    // … deploy on that server (its own panel: Cipi::connect(…)->deploys()->start('shop')) …
    $cipi->wait($cipi->balancers()->undrain('shoplb', $backend)['job_id']);
}

$cipi->balancers()->apply('shoplb', ['canary' => ['backend' => '10.0.0.12', 'percent' => 10]]);
$cipi->balancers()->maintenance('shoplb', true);
$cipi->balancers()->stats('shoplb');
```

A TCP balancer takes `tcp: true` and a `port` instead of a domain: `create('dblb', ['10.0.0.21:3306'], port: 3307, tcp: true, healthTcp: true, allow: ['10.0.0.0/8'])`.

### Cipi 6: mail and storage for the apps

```php
// Cipi Mailer: an SMTP service of your own, for any number of domains.
$cipi->wait($cipi->mailer()->install('mail.example.com', 587)['job_id']);
$check = $cipi->mailer()->check()['data'];              // can this server deliver? port 25, reverse DNS, blocklists

$added = $cipi->mailer()->addDomain('shop.example.com', limit: 5000)['data'];
$added['records'];                                       // SPF, DKIM, DMARC: what to publish in the DNS
$added['user'];                                          // user, password, host, port — the password is shown this once

$cipi->mailer()->domain('shop.example.com')['data']['ready'];   // true once the records are there
$cipi->mailer()->test('hello@shop.example.com', 'you@example.net');
$cipi->mailer()->log(hours: 24)['data']['totals'];       // sent, deferred, bounced

// The provider blocks outbound port 25? Send through a relay — its password travels on standard input.
$cipi->mailer()->relay('smtp.provider.example', 'apikey', $relayPassword, 2525);

// Cipi Storage: S3 beside the apps. One bucket, several apps, each with a key of its own.
$cipi->wait($cipi->storage()->install()['job_id']);
$cipi->storage()->createBucket('media', '20G');
$cipi->storage()->link('media', 'shop');                 // AWS_* written in shop's .env
$cipi->storage()->link('media', 'backoffice', 'read');   // the same bucket, read only
$cipi->storage()->lifecycle('media', expireDays: 30, prefix: 'tmp/', abortDays: 7);
$cipi->storage()->cors('media', ['https://shop.example.com']);          // uploads straight from the browser
$cipi->wait($cipi->storage()->makePublic('media', 'media.example.com')['job_id']);   // read by anyone, as a site

// Something that is not an app of this server: a key, and what it may do.
$key = $cipi->storage()->createKey('reports-job')['data'];   // id, secret — the secret is shown this once
$cipi->storage()->allow('media', 'reports-job', 'write');
$cipi->wait($cipi->storage()->endpoint('s3.example.com')['job_id']);    // the S3 API on a domain, with HTTPS
```

A password or a key's secret is in the answer that made it, once: keep it then. Delivery to the recipients is always their port 25 — the port chosen here is the one clients sign in on. Garage has no IAM policies, no versions of an object and no object lock: access is a key's scope on a bucket, public or not, and CORS; an object written over is gone, so add the buckets to a backup profile. Nothing in the SDK removes the mail service or the storage, or moves a bucket to a file of the server.

### Cipi 6: what an app answers, and what it is doing

```php
// The Optimizer: try rules on a page, then apply them. Every apply is a version.
$rules = $cipi->optimizer()->rules('shop')['data'];
$rules['rules'][] = ['id' => 'home-title', 'match' => '/', 'set' => ['title' => 'Shop — free delivery', 'meta.description' => 'Delivered in 24 hours.']];
$cipi->optimizer()->preview('shop', '/', $rules);        // before and after, nothing applied
$cipi->wait($cipi->optimizer()->apply('shop', $rules)['job_id']);
$cipi->optimizer()->rollback('shop');                    // back to the version before

$cipi->traffic()->app('shop', '24h');                    // from nginx's log: nothing stored
$cipi->analytics()->enable('shop', retention: 12, anonymize: true);
$cipi->analytics()->get('shop', '30d');                  // visitors new and returning, countries, paths
$cipi->analytics()->get('shop', from: '2026-11-01', to: '2026-11-30');

// A database back to a moment — always into a new one.
$cipi->wait($cipi->pitr()->enable(7)['job_id']);
$job = $cipi->pitr()->recover('shop_db', ago: '15m');
$cipi->wait($job['job_id']);                             // its result: the new database's name and password
$cipi->slowQueries()->digest(app: 'shop', range: '24h');

$cipi->wait($cipi->wordpress()->update('blog', 'plugins')['job_id']);   // a snapshot first
$cipi->wordpress()->rollback('blog');
$cipi->docker()->add('mail', 'mailpit', app: 'shop');    // a preset, on 127.0.0.1 only
$cipi->docker()->addImage('worker', 'ghcr.io/acme/worker:1.4', 9000);   // any image (docker()->login() first for a private one)
$plan = $cipi->docker()->stage('analytics', file_get_contents('compose.yml'), ['DB_PASS' => $pass]);
if ($plan['ok']) {                                       // read and checked by the server: what it would run
    $cipi->wait($cipi->docker()->addStaged('analytics', env: ['DB_PASS' => $pass])['job_id']);
} else {
    print_r($plan['errors']);                            // privileged, a folder of the server…: one reason a line
}
$cipi->docker()->addFromGit('stack', 'git@github.com:acme/stack.git', 'main', 'deploy');  // after deployKey('stack') is on the repository

// The SSH port, in two steps: the old one stays open until confirm().
$cipi->sshPort()->move(2222);
$cipi->sshPort()->confirm();                             // after signing in on 2222
$cipi->realIp()->cdn('bunny');                           // the visitor's address behind a CDN
```

### Zero Trust: the tunnel and the mesh network

Zero Trust has two sides. Cloudflare Tunnel publishes the sites; a mesh network — Tailscale or NetBird — is how the people who run the server reach it: SSH, the panel and the API on an address only the devices of the network can route to. One call reads both:

```php
$zt = $cipi->zeroTrust()->status()['data'];

$zt['enabled'];     // Cloudflare's tunnel — says nothing of the mesh
$zt['mesh'];        // 'tailscale', 'netbird' or null
$zt['mesh_state'];  // 'connected' / 'disconnected'
$zt['mesh_ip'];     // 100.101.102.103: where SSH and the panel answer on the network

if ($mesh = $cipi->zeroTrust()->mesh()) {
    $mesh['lock']['ssh'];           // port 22 closed to the world: SSH from the network only
    $mesh['key_expires_in_days'];   // Tailscale; null when the node key does not expire
    $mesh['warnings'];              // what the server would tell its operator
}
```

`mesh()` is `details.mesh` of the same answer, or `null` while the server is on no mesh. It needs cipi/api 1.48+ and Cipi 5.18.0+; an older server says nothing of a mesh and `mesh()` is `null` there too.

#### Joining a network, closing ports

With a token that has `zt-manage` (as strong as `ssh-manage`: whoever holds it can put the server on a network of their own), the mesh is changed from here. Every call is synchronous and answers `data` — Zero Trust after the change, as `status()` — and `message`, what the CLI said.

```php
use Cipi\Sdk\Resources\ZeroTrust;

// A join installs the client and signs in: give the client a minute or two.
$cipi = new Cipi($url, $token, ['timeout' => 240]);

$cipi->zeroTrust()->joinMesh(ZeroTrust::TAILSCALE, 'tskey-auth-…', [
    'hostname' => 'web1',
    'tags' => ['cipi'],          // a tagged machine: its node key never expires
]);
$cipi->zeroTrust()->joinMesh(ZeroTrust::NETBIRD, $setupKey, ['control_url' => 'https://netbird.example.com']);

$cipi->zeroTrust()->lockMesh('ssh');     // port 22 open on the mesh only
$cipi->zeroTrust()->lockMesh('http');    // 80/443 open on the mesh only
$cipi->zeroTrust()->unlockMesh('ssh');
$cipi->zeroTrust()->tailscaleSsh(true);  // Tailscale only
$cipi->zeroTrust()->leaveMesh();         // reopens what the locks closed, then removes the client
```

Joining closes nothing. Options of `joinMesh()`: `hostname`, `control_url` (a Headscale, a self-hosted NetBird), `direct` (also open the client's UDP port), `accept_dns`, `accept_routes`, and for Tailscale `tags`, `ssh`, `reauth`. The key is sent once — the panel passes it to the CLI and neither stores nor returns it; left out, a client that is already installed and connected on the server is taken as it is.

**The server keeps a call from locking everyone out**, and there is no `--force` over the API. A refusal is a `ValidationException` (422) whose message is the reason:

- `lockMesh('ssh')` — until sshd has accepted a login that came over the mesh (sign in once: `ssh cipi@<mesh address>`), while the node key can expire, with the firewall off, or with Tailscale SSH on.
- `lockMesh('http')` — while an app renews its certificate over HTTP-01, and when your call reaches the API on the public address the lock would close. Call the API over the mesh, or through the Cloudflare tunnel, and it goes ahead.
- `leaveMesh()` — when your call reaches the server over the mesh itself.

`status()` says it before you ask:

```php
$panel = $cipi->zeroTrust()->status()['data']['details']['mesh']['panel'];

$panel['via'];                    // mesh, local, tunnel, public, unknown: how this call reached the server
$panel['blocked']['lock_ssh'];    // null, or why the server would refuse it
$panel['blocked']['lock_http'];
$panel['blocked']['disable'];
```

A panel that runs on the server it manages passes the address of the person at it — `status($browserIp)`, `lockMesh('http', $browserIp)` — and the server refuses to close 80/443 under the page they are looking at.

### HTTP/2 and HTTP/3

A server answers HTTP/1.1 over TLS until one of the two is turned on; each is one setting for the whole server.

```php
$p = $cipi->protocols()->status();     // null on a server that does not report them

$p['http2']['enabled'];                // on or off
$p['http3']['available'];              // this nginx can do it — $p['http3']['reason'] says why not
$p['http3']['vhosts'];                 // app vhosts that answer HTTP/3, of $p['http3']['https_vhosts'] on HTTPS
$p['http3']['udp'];                    // open, closed, no-firewall: 443/udp in the server's firewall
$p['http3']['held_by'];                // ['cloudflare'], ['tailscale']…: the Zero Trust lock that keeps it closed with 80/443
$p['nginx']['security'];               // patched, vulnerable, distro

$cipi->protocols()->enableHttp2();     // every HTTPS vhost: the apps, the panel, its API
$cipi->protocols()->enableHttp3();     // every app with a certificate: QUIC on 443/udp, the port opened, Alt-Svc
$cipi->protocols()->disableHttp3();
$cipi->protocols()->disableHttp2();
```

Each change answers with the firewall as it is after it (`data`) and what the server said (`message`). The server tests nginx before it reloads and puts every file back when nginx refuses. It does not turn either on over an nginx that cannot do it or is below its security floor, nor HTTP/3 where QUIC is already set up by hand or another program holds 443/udp: a `ValidationException` (422) whose message is the reason — there is no `--force` over the API. HTTP/3 without HTTP/2 works, but a visitor whose network blocks UDP then gets HTTP/1.1; a firewall in front of the server has to let 443/udp through too.

### Banned addresses: lift one ban, or all of them

fail2ban's `sshd` jail bans an address after failed SSH logins; its `recidive` jail keeps out for a week an address banned again and again within a day. CrowdSec, when it runs, has decisions of its own.

```php
$where = $cipi->bans()->check('203.0.113.7')['data'];
// ['banned' => true, 'bans' => [
//     ['source' => 'fail2ban', 'jail' => 'recidive', 'repeat_offenders' => true, 'until' => '2026-12-17 10:00:00', 'left' => 601200, …],
//     ['source' => 'fail2ban', 'jail' => 'sshd', 'left' => 82800, …],
// ]]

$cipi->bans()->lift('203.0.113.7', from: 'recidive');   // that ban only: sshd's stays
$cipi->bans()->lift('203.0.113.7');                     // every ban of the address
$cipi->bans()->lift('203.0.113.0/24', 'crowdsec');      // a CrowdSec range

foreach ($cipi->bans()->list()['fail2ban']['jails'] as $jail) {
    foreach ($jail['bans'] as $ban) { /* $ban['ip'], $ban['left'] (seconds, null for good), $ban['permanent'] */ }
}
```

Lifting a ban in a jail also clears the address's record there, so its next ban there starts short. The address, the source and a range with a jail are checked before anything is sent (a `ConfigurationException`); an address not banned there, or a jail the server does not run, is a `ValidationException` (422) with the server's words.

### Backups to SFTP

```php
$box = $cipi->backups()->addSftpDestination('box', 'u1234.your-storagebox.de', 'u1234', port: 23, path: 'cipi')['data'];
echo $box['public_key'];                              // install it on the remote: ssh-copy-id -p 23 -s … for a Storage Box
$cipi->backups()->testDestinations('box');           // a file written and removed there
$cipi->backups()->updateProfile('nightly', ['destinations' => ['local', 'box']]);
$cipi->backups()->updateSftpDestination('box', ['new_key' => true]);
$cipi->backups()->destinationKey('box')['data']['public_key'];
$cipi->backups()->removeDestination('box');          // no profile may use it; its archives stay
```

A server reached over SSH — a VPS with a backup user, a Hetzner Storage Box, a NAS — is a destination like the S3 ones. Cipi makes the key on the server: nothing secret is sent. Only SFTP is asked of the remote. cipi/api 1.48+, Cipi 5.18.0+.

### Backups set up from the panel: on the server, then S3 buckets and SFTP servers on a par

```php
// A server without backups: on the server first — the local folder and a nightly profile kept there.
$cipi->backups()->configure();

// Then elsewhere too: S3 buckets and SFTP servers, each with a name; profiles: sent there too (Cipi 5.19.1+).
$cipi->backups()->addS3Destination('s3', 'acme-backups', 'AKIA…', $secret, endpoint: 'https://fsn1.your-objectstorage.com', profiles: ['default']);
$box = $cipi->backups()->addSftpDestination('sftp', 'u1234.your-storagebox.de', 'u1234', port: 23, path: 'cipi', profiles: ['default'])['data'];
echo $box['public_key'];                              // to install on the remote, then testDestinations('sftp')
$cipi->backups()->updateS3Destination('s3', ['region' => 'nbg1']);    // a key or a secret left out stays as it is
$cipi->backups()->removeDestination('s3');            // no profile may use it; like any other

$key = $cipi->backups()->encryptionKey()['data']['key'];   // keep it off the server; logged and notified there
$cipi->backups()->rotateKey();                             // the old key stays on the server, for the old runs
$cipi->wait($cipi->backups()->prune(dryRun: true));        // what the retention would delete — a job
$cipi->wait($cipi->backups()->prune());                    // and apply it now
```

Every bucket is reached with its keys before it is saved: a wrong key is a `ValidationException` (422) and changes nothing. **A secret key never rides a command line**: the panel writes it into the CLI's standard input, never into a job, and no answer carries it back. The local and temp folders stay the server's to choose. Downloading a run stays on the server (`cipi backup fetch`). cipi/api 1.49+, Cipi 5.19.0+; ability `backups-manage`.

### How the server updates Cipi

```php
$cipi->updates()->policy()['data'];                          // verify, delay_hours, signers, pending, held
$cipi->updates()->setPolicy(delayHours: 12);                 // wait 12 hours before installing a new release
$cipi->updates()->setPolicy(verify: true, fingerprint: 'SHA256:…');   // only signed releases — the first trust
```

Both are off by default. `verify` installs a release only when its tag `v<version>` is signed by a key the server trusts; the first time, `fingerprint` names one of the keys shipped with the release, compared with the one published at cipi.sh. `delay_hours` (0 to 168) installs a new release once the server has seen it for that long. Starting an update is not in the API.

### Moving apps to another server

`sync()` is `cipi sync` over the API: the apps of one server sent to another — a move to a bigger machine, production copied onto staging, a second server kept ready. The server a client talks to is the **source** of a `push()`: it exports the apps (settings, `.env`, deploy recipe, workers, crons, and databases and uploaded files when asked), encrypts the archive, sends it over SSH and has the target import it. Apps that are not on the target are created there; apps that are, updated. Nothing is removed or stopped on the source.

```php
$source = Cipi::connect('https://prod.example.com', $prodToken, ['timeout' => 90]);
$target = Cipi::connect('https://staging.example.com', $stagingToken);

// 1. The target trusts the source's key.
$key = $source->sync()->key()['data']['key'];
$trusted = $target->sync()->trust($key)['data'];

try {
    // 2. Is the way open? $host is the address the SOURCE reaches the target on over SSH.
    $host = '203.0.113.77';
    if (! $source->sync()->ready($host)) {
        $why = $source->sync()->check($host)['data'];   // reason: not-trusted, unreachable, host-key-changed, no-cipi, no-key
        throw new RuntimeException($why['reason'].': '.$why['message']);
    }

    // 3. The transfer: a job, followed for as long as the panel gives a deploy.
    $job = $source->wait($source->sync()->push($host, ['shop', 'blog'], withDb: true, withStorage: true));
    echo $job['data']['output'];
} finally {
    // 4. Unless transfers repeat: the key the script added is taken back out.
    if ($trusted['changed']) {
        $target->sync()->untrust($key);
    }
}
```

- **`push($host, $apps = [], $withDb = false, $withStorage = false, $port = 22)`** — no apps: every app of the server. `withDb` dumps the databases on the source and restores them on the target, **replacing the database of an app that is already there**; `withStorage` adds each app's `shared/storage`. The job's type is `sync-push`; `wait()` follows it for two hours without being told (`Jobs::LONG_JOBS`).
- **`check($host, $port = 22)`** asks the source whether the target accepts its key and runs a Cipi that can take the transfer; nothing is sent. `ready()` is the same call as a boolean: `ok` **and** `auto_passphrase`. The server waits for SSH to answer — give the client a `timeout` of a minute or more.
- **`trust($key)` / `untrust($key)`** are called on the server that **receives**. `changed` says whether the call changed anything, which is how a script knows the key is its own to take back. A server that is not behind the API is prepared at its shell: `cipi sync trust`.
- **There is no passphrase to handle.** The archive is encrypted (AES-256) with a passphrase the source makes for that one transfer and hands to the target's import over the same SSH connection: it is never returned, and never passes through the API. The archive is removed from both servers when the import ends.
- **Laravel and custom apps travel; Node apps are skipped** — `cipi sync` does not recreate them yet: create them on the target with `apps()->create()`, the code comes from Git with the first deploy.
- DNS is yours to move: the apps answer on the target once their domains point at it, and certificates are issued there then.

`sync-manage` is as strong as `ssh-manage`: whoever holds a token with it can have the server send its apps — databases included — to a host of their choosing, and can let another server's key sign in as `cipi`. Tokens made with a list of abilities do not have it until they are created again. Exports to a file (`cipi sync export|import|list`) stay at the server's shell.

### Nginx directives of an app

```php
$cipi->nginx()->show('shop')['data']['config'];   // the text; '' when the app has none

$cipi->nginx()->update('shop', <<<'NGINX'
client_max_body_size 512M;
location ^~ /downloads/ {
    add_header Cache-Control "public, max-age=31536000, immutable";
}
NGINX);

$cipi->nginx()->reset('shop');

// Names under another app's wildcard, held until they have HTTPS of their own
foreach ($cipi->nginx()->wildcards()['data']['names'] as $held) {
    $cipi->wait($cipi->ssl()->install($held['app']));   // crm.example.com under *.example.com
}
```

Cipi keeps the directives and includes them in the app's server block, so they survive every change of the vhost. `update()` is synchronous: `nginx -t` runs before the reload, and a refused text changes nothing — a `ValidationException` (422) with the reason. From the API a subset of nginx's language is taken (no `access_log` path, `include`, `listen`, `server_name`, `*_pass`): reverse proxies are `proxies()`, redirects `redirects()`, and the whole language is `cipi nginx edit <app>` at the server.

### Page cache

```php
$cipi->cache()->enable('blog');                          // pages kept 10m, 256m on disk, emptied after a deploy
$cipi->cache()->enable('blog', ttl: '1h', size: '1g');   // or change it when it is on already
$cipi->cache()->show('blog')['data'];                    // enabled, ttl, files, bytes, clear_command, …
$cipi->cache()->exclude('blog', ['/cart*', '/feed']);    // its own paths never cached — the whole list; [] for none
$cipi->cache()->cookies('blog', ['wmc_current_currency', 'pll_*']);   // cookies that change the page: who sends one reaches PHP — the whole list; [] for none
$cipi->cache()->clear('blog')['data']['cleared'];        // pages deleted
$cipi->cache()->purge('blog', ['/blog/hello/', '/blog/*'])['data']['purged'];   // some pages only (API 1.48+)
$cipi->cache()->enable('blog', storage: 'memory');       // a tmpfs of its own (API 1.50+): for a slow or shared disk
$cipi->cache()->disable('blog');

// WordPress: what the page cache never answers (wp-admin, carts) on a Valkey of its own (API 1.50+)
$cipi->objectCache()->enable('blog', '128mb');           // WP_REDIS_* written in wp-config.php
$cipi->objectCache()->show('blog')['data']['ready'];     // true once Redis Object Cache's drop-in is installed
$cipi->objectCache()->flush('blog')['data']['flushed'];  // keys deleted
$cipi->objectCache()->disable('blog');
```

nginx keeps the page PHP made and answers the next visitors with it, without running PHP — `fastcgi_cache` for an app on PHP-FPM (Laravel, WordPress, any PHP app), `proxy_cache` for one on Octane. It is not OPcache: OPcache is always on and keeps the compiled PHP in memory, so PHP still runs at every request; with the page cache it does not run at all for a page that is kept. The cache respects what the app answers (`Cache-Control`, `Expires`, `Set-Cookie`) and skips signed-in visitors, carts, admin and API paths.

`exclude()` is for what those rules cannot see: a page that is different for each visitor with no cookie or header saying so, a feed, a page with a counter. `/cart*` is everything that starts so (`*` is anything, slashes included); `/feed` is the path itself. `enable()` takes the same list as `exclude:`.

Cipi empties it after every deploy and rollback. Where content changes without a deploy, call `purge()` with the pages that changed — a path is that page on every domain of the app, with its `?utm_…` variants; `/blog/*` is every page under it; a URL is that domain only; up to 500 — or `clear()` for all of them. On the server the app's own code does the same without a token: `sudo /usr/local/bin/cipi-cache-clear <app> [<page>…]`, which the WordPress plugin [cipi-sh/cache-wp](https://github.com/cipi-sh/cache-wp) and the package `cipi/cache` ([cipi-sh/cache-php](https://github.com/cipi-sh/cache-php)) call.

### Octane

```php
$o = $cipi->octane()->show('shop')['data'];
// php: "8.5" (Composer, artisan, cron, workers), octane_php: "8.6.0" (what answers requests),
// state: "mismatch", available_php: ["8.5", "8.6"], fix: {command, why}

$cipi->wait($cipi->octane()->php('shop', '8.6'));   // both on PHP 8.6
$cipi->wait($cipi->octane()->restart('shop'));
$cipi->wait($cipi->octane()->upgrade('shop'));      // newest build on the same PHP
```

`php()` takes the version by its number, as for any other app: the FrankenPHP build that carries it is activated (and fetched when the server has none), Octane is restarted and checked — the previous build comes back when it does not answer — and then Composer, artisan, cron and the workers move. That PHP has to be installed on the server (`$cipi->php()->install('8.6')`).

### Valkey per app

```php
$v = $cipi->valkey()->list()['data'];     // apps: [{app, uses: own|shared|external|none, port, memory, keys}], shared: [...]

$cipi->wait($cipi->valkey()->isolate('shop'));   // its own instance; keys copied, workers restarted
$cipi->wait($cipi->valkey()->isolateAll());      // every app still on the shared instance
$cipi->valkey()->flushShared();                  // then: empty the shared one, change its password
```

On the shared instance every app holds the same password and can read the others' cache, sessions and queues. No password is ever in an answer.

### Notification settings

```php
$cipi->notifications()->setTimezone('Europe/Rome');   // the Time: line of every notification; null = the server's own
$cipi->notifications()->setServerName('production');  // "production (vmi12334)" instead of the hostname alone; null = hostname
$cipi->notifications()->settings()['data'];           // timezone, server_timezone, server_name, hostname, now
```

### Optional host packages

```php
$catalog = $cipi->packages()->list()['data']['packages'];
// id, packages (apt), description, installed, partial — and since Cipi 5.14.0
// kind (tools | libraries), binaries (the commands it brings), missing,
// source (ubuntu | upstream), version, installed_version, outdated

$job = $cipi->packages()->install('browsershot');   // async job: package-install
$cipi->wait($job);

$job = $cipi->wait($cipi->packages()->remove('ffmpeg'));
$job['data']['result'];   // ['package' => 'ffmpeg', 'removed' => true, 'apt' => [...]]
```

The catalog is closed and lives on the server: `image-optimizers`, `avif`, `ffmpeg`, `imagemagick`, `poppler-utils`, `browsershot` (the libraries and fonts the Chrome Puppeteer downloads needs — Chrome itself comes with `npm install puppeteer` in the app), `fonts-cjk`, `pdftk`, `libreoffice` (headless), `pandoc`, `tesseract`, and the security scanners [Hackly](https://github.com/andreapollastri/hackly) runs — `sec-recon`, `sec-gitleaks` from Ubuntu, and `sec-nuclei`, `sec-zap`, `sec-nikto`, `sec-wpscan`, `sec-trivy`, `sec-semgrep`, `sec-checkov`, upstream releases Cipi pins by version and SHA-256 (a download that does not match fails the job). Any other id answers 404, an installed one 409. `install()` also completes a partial install and updates an `outdated` upstream one. `remove()` takes only what no other package still needs: when nothing can go — the libraries of a library entry still used by other software — the job result says `removed: false, still_needed: true`. Install and remove need Cipi 5.14.0+ (503 before), cipi/api 1.44+ and the `packages-manage` ability.

### Shared directories, the deploy switch, clones and the status of an app

```php
// Kept between releases beyond what the type shares (storage/ for Laravel, var/log and var/sessions for Symfony…).
$cipi->apps()->update('shop', ['shared_dirs' => ['public/uploads']]);    // [] for only what the type shares
// Node SSR, Laravel Rust, Laravel Go: the serving release stops before the new one starts.
$cipi->apps()->update('fast', ['switch' => 'recreate']);                // or 'bluegreen', the default

// A staging copy. A custom app is copied with its files and databases.
$job = $cipi->apps()->clone('blog', ['domain' => 'demo.blog.example.com', 'env' => 'staging']);
$result = $cipi->wait($job)['data']['result'];
$result['databases'];   // [{name, user, password_of}] — the clone's user signs in with the source's password

$status = $cipi->apps()->status('shop')['data'];
$status['scheduler']['state'];   // ok, late, failing, waiting, off or n/a
$status['checks'];               // [{level: crit|warn|info, check, message}]
```

`shared_dirs` takes directories inside the repository (at most 10; not the code itself, `vendor` or `node_modules`) for every type deployed in releases; a custom app is a `ValidationException`. It applies at the next deploy, and a directory taken off the list keeps its files in `shared/`. `switch` is for an app with a server of its own; `recreate` is for one that cannot run twice — an SQLite file, a lock, a fixed port — and the site answers 502 for the seconds in between. `list()` and `get()` say both. `clone()` takes `domain`, `name`, `branch` (Laravel apps), `env` and `with_db`; Node, Laravel Rust, Laravel Go, WordPress and Symfony apps are copied as a preview (`previews()->create()`). `status()` needs `apps-view` or `health-view`. All of it needs cipi/api 1.55.0+ and Cipi CLI 5.26.0+ (cloning a Laravel app works on older ones); deploy `history()` and `last()` then also carry each live release's `commit` and its `subject`.

### The deploy key of an app

```php
use Cipi\Sdk\Exception\ValidationException;

$key = $cipi->apps()->deployKey('shop')['data'];
$key['public_key'];    // ssh-ed25519 AAAA… shop@cipi
$key['registered'];    // true: Cipi put it on the repository with the saved token
$key['where'];         // where to add it by hand, [] for a public repository

try {
    $key = $cipi->apps()->regenerateDeployKey('shop')['data'];
} catch (ValidationException $e) {
    if (! $e->forgeRefused()) {
        throw $e;
    }
    // The forge did not take the new key ($e->getMessage() says why): nothing changed.
    // Make the key without asking the forge, then add $key['public_key'] where $key['where'] says.
    $key = $cipi->apps()->regenerateDeployKey('shop', manual: true)['data'];
}
```

Both are synchronous. `deployKey()` says the key, its `fingerprint`, the `repository` and `branch`, the forge (`provider`, `provider_label`), whether a `token` for it is saved on the server, whether the key is `registered` there, and whether one is `needed` at all (not for a public repository). `regenerateDeployKey()` adds `previous_fingerprint`, `previous_removed`, `repository_access` (`ok`, `nobranch`, `denied`, or `null` when the key was not put on the forge) and `repository_error`. With a token, the new key is put on the repository before the old one is dropped; a forge that refuses — a token that may not manage that repository's deploy keys answers 404 — is a `ValidationException` whose `forgeRefused()` is true and whose `hint()` is `manual`, and the app keeps reading the repository with its key. `manual: true` does not ask the forge: the key is made, `registered` is false, and the app's deploys fail until the key is added by hand. A regeneration is refused while a deploy of the app is running. `deployKey()` needs `apps-view` or `deploy-manage`, `regenerateDeployKey()` needs `deploy-manage`; both need cipi/api 1.62.0+ and Cipi CLI 5.34.0+.

### Deploy status and history

```php
$status = $cipi->deploys()->status('shop', tail: 50)['data'];
$status['state'];   // running, queued, interrupted or idle
$status['tail'];    // the last 50 lines of the deploy log

$cipi->deploys()->history('shop', limit: 10);
$cipi->deploys()->last(); // the last run of every app, null for one never deployed
```

All three are synchronous. `status()` needs the `deploy-manage` ability, cipi/api 1.37.0+ and Cipi CLI 5.8.4+; `tail` is 0 to 500 lines. With Cipi CLI 5.13+ it also returns `paused_commit`: the commit whose automatic deploy failed, which the webhook does not deploy again (the next push does). `unlock()` removes a stuck lock and resumes it; so does a deploy that succeeds. `history()` and `last()` need `apps-view` or `deploy-manage`, cipi/api 1.39.0+ and Cipi CLI 5.9.0+; `limit` is 1 to 500, 30 when omitted.

A deploy that waits on something says what with Deployer's verbosity (cipi/api 1.62.0+ and Cipi CLI 5.34.0+):

```php
$job = $cipi->deploys()->start('shop', verbose: 3);   // cipi deploy shop -vvv
$cipi->deploys()->rollback('shop', verbose: 1);       // -v

$cipi->deploys()->status('shop', tail: 200)['data']['tail'];   // each command, while it runs
```

`verbose` is 1, 2 or 3 (`-v`, `-vv`, `-vvv`); 0 or omitted deploys as before. The lines are in the deploy log and in the job's output like every other one. Anything else is a `ValidationException`.

### Node runtimes

```php
$cipi->wait($cipi->node()->install(24));
$cipi->wait($cipi->node()->upgrade(24, restart: true)); // omit the major to upgrade every runtime
$cipi->wait($cipi->node()->setDefault(24));             // or 'system'
$cipi->wait($cipi->node()->remove(20));
```

Each is a job and needs the `node-runtimes-manage` ability, cipi/api 1.39.0+ and Cipi CLI 5.9.0+. Existing tokens do not get the ability automatically.

### The Rust toolchain

```php
$rust = $cipi->rust()->status()['data'];
$rust['version'];        // '1.99.0', the server's stable Rust — null when it is not installed
$rust['toolchains'];     // [['name' => '1.99.0', 'apps' => ['fast']]]: what a rust-toolchain.toml pins
$rust['apps'];           // every Laravel Rust app: queue, scheduler, ssr, reverb, toolchain

$cipi->wait($cipi->rust()->update());        // the latest stable; apps are rebuilt by their next deploy
$cipi->wait($cipi->rust()->prune());         // toolchains no app builds with any more
$cipi->wait($cipi->rust()->clean('fast'));   // one app's build cache
```

`install()`, `update()` and `prune()` need `node-runtimes-manage`, `clean()` `node-manage`, `status()` `node-view`; cipi/api 1.52.0+ and Cipi 5.23.0+. Removing Rust is a command of the server.

### The server's Go

```php
$go = $cipi->go()->status()['data'];
$go['version'];          // '1.27.2', the server's stable Go — null when it is not installed
$go['apps'];             // every Laravel Go app: queue, scheduler, ssr, ssr_port, reverb, main, built_with

$cipi->wait($cipi->go()->update());           // the latest stable; apps are rebuilt by their next deploy
$cipi->wait($cipi->go()->clean('gopher'));    // one app's module cache and build cache
```

`built_with` is the Go the binary being served was built with: the server's, or the one the app's `go.mod` asks for — the go command fetches that one itself, into the app's own cache. `install()` and `update()` need `node-runtimes-manage`, `clean()` `node-manage`, `status()` `node-view`; cipi/api 1.54.0+ and Cipi 5.25.0+. Removing Go is a command of the server.

### The server's domain, webhooks without cipi/agent, previews

With cipi/api 1.53.0+ on Cipi 5.24.0+ a server can have a domain of its own: one wildcard record that points at it — `*.example.com`, or a level down, `*.cipi.example.com`. Under it Cipi answers the Git webhook of every app, so a Laravel app deploys on push with nothing installed in it, and makes previews of a branch.

```php
// Set it: a job that checks the DNS first, then issues the certificate of webhooks.example.com.
$cipi->wait($cipi->serverDomain()->set('*.example.com'));

$domain = $cipi->serverDomain()->show()['data'];
$domain['webhooks']['url'];      // "https://webhooks.example.com/<app>"
$domain['api_suggestion'];       // "api.example.com"
$domain['previews'];             // every preview under the domain
```

`set()` and `remove()` return jobs (`server-domain-set`, `server-domain-remove`); `sync()` writes every app's webhook endpoint again and answers at once. What cannot work — not a domain, previews under a domain being left — is a 422 before anything is queued; a record that does not reach the server is the job's failure, in the CLI's words. Abilities: `apps-view` to read, `nginx-manage` to change.

**The webhook of an app**, whatever its type (`apps-edit`: the answer has the secret):

```php
$hook = $cipi->webhooks()->show('shop')['data'];
$hook['mode'];   // "agent": cipi/agent answers, on the app's domain — where it is installed it comes first
                 // "server": Cipi answers on webhooks.<domain>/<app>
                 // "app": Cipi answers on the app's own domain (WordPress, Symfony, Node, custom)
$hook['url'];    // what the Git provider calls
$hook['token'];  // its secret

$cipi->webhooks()->disableAuto('shop');   // a push is ignored; deploys you ask for still run
$cipi->webhooks()->enableAuto('shop');    // the default

$new = $cipi->webhooks()->rotate('shop');
$new['registered'];   // false: the provider still has the old secret — set $new['data']['token'] there
```

**Previews of a branch** — an app of its own on `<app>-<branch>-<random>.<domain>`, with its database and certificate, deployed at every push to the branch and removed when the branch is deleted from the repository:

```php
use Cipi\Sdk\Resources\Previews;

$job = $cipi->wait($cipi->previews()->create('shop', 'feature/new-cart', ['db' => Previews::DB_COPY]));
$job['data']['result']['preview'];   // "shopnewcart7asfy": the preview is an app by this name
$job['data']['result']['url'];       // "https://shop-new-cart-7asfy.example.com"

$cipi->previews()->list('shop')['data']['previews'];
$cipi->previews()->keep('shopnewcart7asfy');            // stays when its branch is deleted
$cipi->wait($cipi->previews()->delete('shopnewcart7asfy'));
```

`db` is `empty` (the default), `copy` or `none` (not for a Laravel app); `deploy: false` and `ssl: false` skip the first deploy and the certificate. A preview is made like its app — type, PHP, build, the `.env` without the app's own keys — with the environment `preview`, so `cipi-preview.yml` is read before `cipi.yml`. For Laravel, WordPress, Symfony, Node and Laravel Rust apps.

**A public repository that is not yours** is deployed with `public`: it is read over https, with no deploy key and no webhook — only its owner can add one — so it deploys when asked, never on push.

```php
$cipi->apps()->create(['user' => 'docs', 'domain' => 'docs.example.com', 'repository' => 'https://github.com/laravel/docs.git', 'public' => true]);
```

`apps()->list()` and `apps()->get()` report `kind` (`laravel`, `wordpress`, `symfony`, `laravel-rust`, `node`, `custom`), `preview_of`, `public_repository` and `webhook_auto`. With the same versions `env()` and `deployConfig()` work on WordPress, Symfony, Node and Laravel Rust apps, `run()->commandsFor($app)` suggests commands by type, and `logs()->get($app, 'app')` reads the application's own log.

### Databases: link and restore a local dump

```php
$cipi->wait($cipi->databases()->create('shop_reports', 'pgsql', app: 'shop'));
$cipi->databases()->link('legacy', 'shop');
$cipi->databases()->unlink('legacy');

$cipi->wait($cipi->databases()->restoreLocal('shop', __DIR__.'/shop.sql.gz'));
```

A database linked to an app shows under that app (`GET /api/apps` returns its `databases`) and `list()` returns `app`, `link` and `size_mb` for each one. `link()` and `unlink()` are synchronous.

`restoreLocal()` sends a `.sql` or `.sql.gz` file from the machine the SDK runs on, in chunks, and starts the restore job on it. The file is read one chunk at a time, so its size is not bound by `memory_limit`. If a chunk or the restore call is refused, the partial upload is cancelled before the exception reaches you. The steps are available one by one:

```php
$cipi->databases()->uploadLimits();                       // max size, chunk size, what may wait
$upload = $cipi->databases()->upload('/tmp/shop.sql.gz'); // start + every chunk
$cipi->wait($cipi->databases()->restoreUpload('shop', $upload['data']['upload_id']));

$cipi->databases()->startUpload('shop.sql.gz', $bytes);
$cipi->databases()->uploadChunk($uploadId, 0, $firstChunk);
$cipi->databases()->cancelUpload($uploadId);
```

The panel deletes an uploaded dump when its restore job ends, or after a day. `restore()` still takes the path of a `.sql.gz` already on the server. Links and uploads need the `dbs-manage` ability, cipi/api 1.39.0+ and Cipi CLI 5.9.0+ (an older host returns 503).

`engines()` lists each engine with `engine`, `status`, `port` and `default`. With cipi/api 1.43+ it also says `server` and `label`: on a server where `cipi db switch mysql` replaced MariaDB with MySQL (Cipi CLI 5.13+, an explicit step on the server only, on a server without databases), the engine id stays `mariadb` and `server` is `mysql`. Everything that takes an engine keeps taking `mariadb`.

### Databases: uninstall a server, or replace it

A server whose apps read their database elsewhere — RDS, another host — does not need one of its own (cipi/api 1.62.0+ and Cipi CLI 5.34.0+, ability `dbs-manage`):

```php
$engines = $cipi->databases()->engines()['data'];
$engines['local'] ?? true;                     // false: no database server on this machine
$server = $engines['engines'][0]['server'];    // mariadb or mysql on port 3306

$plan = $cipi->databases()->uninstallPlan($server)['data'];
$plan['databases'];              // what a last dump would be kept of
$plan['apps_local'];             // apps whose .env still reads this server: they stop working
$plan['remove']['needs_force'];  // true while there is one
$plan['switch'];                 // {to: mysql, label, possible} — null for pgsql

// Take it off the machine…
$job = $cipi->databases()->uninstallEngine($server, action: 'remove', force: $plan['remove']['needs_force']);
$result = $cipi->wait($job)['data']['result'];
$result['dumps'];       // /var/backups/cipi-db-uninstall/mariadb-…
$result['data_kept'];   // the data directory, moved aside
$result['default'];     // the default engine now, null when none is left

// …or replace MariaDB with MySQL (or back), on a server with no databases on port 3306.
$cipi->wait($cipi->databases()->uninstallEngine('mariadb', action: 'switch'));
```

`uninstallPlan()` is synchronous and changes nothing; `uninstallEngine()` is a job. The engine is `mariadb`, `mysql` or `pgsql` — for port 3306, the `server` that `engines()` names. `remove` keeps a last dump of every database, moves the data directory aside without deleting it and leaves the command-line clients; the default engine moves to the other one when it is installed. It is refused, with nothing changed, when an app's `.env` still reads the server and `force` is not set, when a dump fails, when a dump or a backup is running, or when the server does not answer (`answers` false in the plan) and `noDump` is not set. `noDump: true` keeps no dump. `switch` converts no data, so it runs only where `switch.possible` is true; `force` and `noDump` are for `remove` alone. The SDK asks nothing before it sends the call: reading the plan and asking the person is the caller's part. `wait()` follows the job for as long as the panel lets a removal run (two hours): the dumps of large databases take their time.

### Backups

```php
$backups = $cipi->backups()->status()['data'];
$backups['uncovered']; // apps and databases no enabled profile takes

$cipi->backups()->createProfile('nightly', [
    'scope' => 'all',            // all, files or db
    'every' => '1d',             // or 'cron' => '0 3 * * *'
    'destinations' => ['s3'],    // local, s3 or a named destination
    'keep_days' => 14,
    'encrypt' => true,
]);
$cipi->backups()->updateProfile('nightly', ['keep_days' => 30]);
$cipi->backups()->disableProfile('nightly');
$cipi->backups()->enableProfile('nightly');
$cipi->backups()->deleteProfile('nightly');

$cipi->backups()->run('nightly');             // omit the profile to run every enabled one
$cipi->backups()->runs('nightly');
$cipi->wait($cipi->backups()->verify('nightly'));
$cipi->backups()->testDestinations();
```

`run()` is not a job: the panel answers `202` with `started: true` as soon as the run has started, and the outcome shows in `status()` (`running`, then the profile's last run). Do not pass its answer to `wait()`. `verify()` is a job (`backup-verify`). Everything else is synchronous. A profile also takes `apps`, `databases`, `exclude_databases`, `exclude_tables`, `keep` and `keep_weeks`, and with cipi/api 1.43+ and Cipi CLI 5.13+ `exclude_paths`: paths left out of the app archives, relative to the app (`storage/app/uploads`, `*.mp4`, `shop:storage/app/uploads` for one app only) — a large uploads folder is better kept with rsync; with cipi/api 1.63+ and Cipi 6.0.0+ `buckets` (Cipi Storage's buckets the profile keeps, `*` for every one) and the `storage` scope for the buckets alone; the setup is `configure()` and destinations `addS3Destination()` / `addSftpDestination()` (above) or on the server, and their credentials are never returned. Reads need the `backups-view` ability, writes `backups-manage`; both need cipi/api 1.39.0+ and Cipi CLI 5.9.0+. Existing tokens do not get them automatically.

### Notifications

Every channel and trigger of the server (API 1.42+, Cipi 5.12+). Secrets are never returned; an update that leaves one out keeps it.

```php
$cipi->notifications()->add('telegram', 'oncall', ['token' => $botToken, 'chat_id' => '-1001234', 'test' => true]);
$cipi->notifications()->add('slack', 'ops', ['url' => 'https://hooks.slack.com/services/…']);
$cipi->notifications()->update('oncall', ['chat_id' => '-1009999']);   // token kept
$cipi->notifications()->test('ops');                                     // ApiException (422) with the reason if refused
$cipi->notifications()->disable('ops');

$cipi->notifications()->setTriggers(['deploy_success' => false, 'ssh_login' => false]);
$cipi->notifications()->setAllTriggers(false, except: ['deploy_fail', 'backup_fail', 'health_fail']);
```

### cipi.yml

An app can ship a `cipi.yml` in its repository that describes the server state it expects: aliases, PHP version and settings, limits, workers, crons, deploy options, backups, and so on. `yml()` reads it and applies it from the panel:

```php
$plan = $cipi->yml()->status('shop')['data'];
$env = $plan['env'] ?? 'production'; // the file is cipi-<env>.yml, or cipi.yml

foreach ($plan['changes'] as $change) {
    echo $change['summary'], PHP_EOL; // e.g. "PHP 8.3 → 8.4"
}

if ($plan['blockers'] === []) {
    $job = $cipi->jobs()->wait($cipi->yml()->apply('shop'), throwOnFailure: false);
    $outcome = $job['data']['result']['outcome']; // applied, unchanged, partial, blocked, invalid, no-file
}

$cipi->yml()->enableAuto('shop');
$cipi->yml()->disableAuto('shop');
```

`status()` is synchronous. `file` is `null` when the live release has no `cipi.yml`; `valid` is `false` when it does not parse (see `errors`); `in_sync` is `true` when nothing would change. `apply()` is an async job (`app-yml-apply`) and changes nothing while `blockers` is not empty. `applied` and `unchanged` end `completed`; `partial`, `blocked`, `invalid`, and `no-file` end `failed` but carry the same `result` (`applied`, `failed`, `failures`, `blockers`, `errors`), so `wait()` throws `JobFailedException` with the payload on `$e->job` unless you pass `throwOnFailure: false`.

With cipi/api 1.36.0+ and Cipi CLI 5.8.0+ the file follows the app's `env` label: the server reads `cipi-<env>.yml` first (`cipi-staging.yml` for `'env' => 'staging'`) and falls back to `cipi.yml`, and `status()` returns `env` next to `file` so you can tell which one it picked. Older panels omit `env`; treat it as `production`. The same versions accept `deploy.branch` in the file, the Git branch the app deploys, validated like `cipi app edit --branch` (letters, digits, `.`, `_`, `/`, `-`, no `..`); a branch that differs from the app's is one of the `changes`.

`enableAuto()` and `disableAuto()` are synchronous and idempotent. With auto-apply on, Cipi applies the file after every successful deploy (CLI, panel, and Git webhook). That hands this app's server configuration to whoever can commit to the repository: aliases, PHP settings, limits, workers, the deploy recipe, scheduled commands, databases, and the backup schedule (for Node apps also mode, version, build, and start). Ask before you turn it on for someone.

Reads need the `yml-view` ability, writes `yml-manage`. Existing tokens do not get them automatically: a token without them gets `AuthorizationException` (403), so catch it and treat `cipi.yml` as unavailable. Needs cipi/api 1.35.0+ and Cipi CLI 5.6.4+. A host with an older CLI returns 503 (`ServerException`); a panel older than 1.35.0 has no such route (404). Before Cipi 5.6.4 a webhook deploy never applied `cipi.yml`, even with auto-apply on.

## Errors

Failed HTTP responses throw `Cipi\Sdk\Exception\CipiException` (or a subclass):

| Status | Exception |
| --- | --- |
| 401 | `AuthenticationException` |
| 403 | `AuthorizationException` |
| 404 | `NotFoundException` |
| 409 | `ConflictException` |
| 422 | `ValidationException` (`errors()` when Laravel returned a bag; `forgeRefused()` and `hint()` when a forge did not take a deploy key) |
| 429 | `RateLimitException` |
| 5xx | `ServerException` |

`wait()` throws `JobFailedException` when the job finishes with `failed`, and `TimeoutException` if it is still running when the timeout elapses. Without `timeoutSeconds` that is **two hours for a deploy** — as long as the panel lets one run (cipi/api 1.48.0+), since the frontend build of a release alone has 30 minutes, and up to an hour where the app asks for it (Cipi 5.18.0+) — the same for a transfer of apps to another server (`sync()->push()`), and 300 seconds for every other job (`Jobs::DEPLOY_WAIT_SECONDS`, `Jobs::WAIT_SECONDS`). A `TimeoutException` ends the wait, not the job: `wait()` on the same id picks it up again. A job the panel itself stops ends as `failed`, with `exit_code` 124.

```php
use Cipi\Sdk\Exception\JobFailedException;
use Cipi\Sdk\Exception\AuthorizationException;

try {
    $cipi->wait($cipi->deploys()->start('shop'));
} catch (JobFailedException $e) {
    $job = $e->job;
} catch (AuthorizationException $e) {
    // token is missing deploy-manage
}
```

## Security

- HTTPS and certificate verification are on by default. Redirects are not followed, so the Bearer token cannot be sent to another host.
- The token is sent only in the `Authorization` header. A token that contains whitespace or control characters is rejected, so it cannot inject a second header.
- The token is removed from exception messages, response arrays, and `var_dump` / `print_r` output.
- Reads (`GET`) may retry `429` and `503` when `Retry-After` is at most 10 seconds. Writes are never retried.
- Response bodies are capped (16 MiB by default).

Store `CIPI_TOKEN` in the environment of the machine that runs PHP. Do not commit it, and do not log the client. Create a separate token per application, with the smallest ability set that works.

```php
$cipi = Cipi::connect($url, $token, [
    'timeout' => 30,
    'connect_timeout' => 10,
    'max_retries' => 2,
    'allow_http' => false,
]);
```

## Tests

```bash
composer test
```

## Changelog and releases

[CHANGELOG.md](CHANGELOG.md) says what changed in each release and which cipi/api and Cipi versions a method needs. A pull request adds its entry under `Unreleased`. A release is a pull request that runs `python3 .github/scripts/changelog.py release`; merging it makes the tag `X.Y.Z` and the GitHub release, and Packagist reads the tag.

## License

MIT. Copyright (c) 2026 Andrea Pollastri.
