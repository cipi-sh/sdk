# Changelog

What changed in cipi/sdk, for the PHP developers who use it, and which cipi/api and Cipi versions a method needs. A pull request that changes something adds its entry under `## [Unreleased]`, in `### Added`, `### Changed`, `### Fixed` (or `Deprecated`, `Removed`, `Security`, `Breaking`).

A release is a pull request that runs `python3 .github/scripts/changelog.py release`. It picks the version from what Unreleased holds — `Breaking` or `Removed` make a major, `Added`, `Changed` or `Deprecated` a minor, anything else a patch — turns Unreleased into that version's section, and writes the version into `src/Options.php` (`Cipi::VERSION` and the user agent). Merging it makes the tag `X.Y.Z` and the GitHub release; Packagist reads the tag.

Versions are SemVer `X.Y.Z` from the release after 1.26 on. The tags up to 1.26 mix `X.Y` and `X.Y.Z`, and there is no 1.7.0. The sections up to 1.26 were rebuilt from the Git history in December 2026.

## [Unreleased]

### Fixed

- **`Cipi::VERSION` and the user agent (`cipi-php-sdk/<version>`) gave an old version in every release from 1.15 to 1.26**: 1.15, 1.16 and 1.17 said `1.14.0`, and 1.18 to 1.26 said `1.15.0`, because `Options::VERSION` was written by hand and not moved with the tags. From this release on, `changelog.py release` writes the release's version there, and CI fails while it differs from the latest release in this file.

## [1.26] — 2026-12-21

### Added

- **Cipi 6** (cipi/api 1.63, Cipi 6.0): eighteen resources, with one method for each of the API's 170 operations for what Cipi 6 adds — `shield()` (rate limits, IP rules, blocked paths, refused bots and the WAF of an app), `waf()` (the server's WAF engine), `securityScanner()`, `balancers()` (HTTP and TCP), `optimizer()`, `traffic()`, `analytics()`, `swap()`, `pitr()` (point-in-time recovery of a database, always into a new one), `slowQueries()`, `wordpress()`, `docker()`, `mailer()` (Cipi Mailer), `storage()` (Cipi Storage), `encryption()`, `sshPort()`, `realIp()` and `logForwarding()`. Nothing here is the server's shell: encryption at rest is read only, the SSH port moves in two steps, no method removes the WAF, the mail service or the storage, and a Docker service is a preset.
- **`docker()`: any image and Compose projects** — `addImage()`, `addFromGit()`, `stage()` (the server reads a compose file and answers what it would run, or why not) and `addStaged()`, `deployKey()` for a private repository, `login()` and `logout()` for private registries. `logs()` takes a project's container.
- **`phpIni()`**: the PHP settings of the server and of each app — `server()`, `app()`, `keys()`, and `setServer()`, `setApp()`, `unsetServer()`, `unsetApp()` as jobs that restart PHP-FPM once per call. Only the settings `keys()` lists as settable can be written; nothing resets everything at once (API 1.63+, Cipi 6.0+).
- **`cache()->cookies()`**: the whole list of an app's own cookies that keep a request out of its page cache (API 1.63+, Cipi 6.0+). **`cache()->params()`**, **`warm()`** and **`warmNow()`**: the tracking parameters the page cache ignores, and warming it from the sitemap after a deploy or a purge, or now (API 1.63, Cipi 6.0).
- **Backups**: a profile takes `buckets` (the buckets of Cipi Storage it keeps, `*` for every one) and the `storage` scope for the buckets alone (cipi/api 1.63+, Cipi 6.0.0+).

### Fixed

- The Optimizer's description and its README example put the page rules under `pages`; they are under `rules`.
- The README's balancer example deployed with `deploys()->deploy()`; a deploy is `deploys()->start()`.

## [1.25] — 2026-12-17

### Added

- **`apps()->deployKey()` and `regenerateDeployKey()`**: the key an app reads its repository with. A forge that does not take the new key is a `ValidationException` whose `forgeRefused()` is true and whose `hint()` is `manual`; nothing changed, and `manual: true` makes the key without asking the forge (cipi/api 1.62.0, Cipi CLI 5.34.0).
- **`deploys()->start()` and `rollback()` take `verbose`**: 1 to 3, for `-v`, `-vv` and `-vvv` (cipi/api 1.62.0, Cipi CLI 5.34.0).
- **`databases()->uninstallPlan()` and `uninstallEngine()`**: what an uninstall of a database server would do, and the job that removes it or replaces it (`action` remove or switch, `force`, `noDump`). `engines()` documents `local` (cipi/api 1.62.0, Cipi CLI 5.34.0).

### Changed

- `wait()` follows the removal of a database server (`db-uninstall`) for as long as a deploy, two hours, where it gave it five minutes.

## [1.24] — 2026-12-15

### Added

- **`ssl()`: the CAs of a private network** (cipi/api 1.61, Cipi 5.33) — `trust()` (PEM text) and `trustFromFile()` add a CA to the server's trusted CAs, `trusted()` lists them, `untrust()` takes one away; `setAcme()` asks every new certificate of an ACME server of your own (with an EAB key if it needs one), `acme()` says which one and whether it answers, `removeAcme()` goes back to Let's Encrypt.

## [1.23] — 2026-12-11

### Added

- **`aws()`: an app's database on RDS, its cache on ElastiCache and its jobs on SQS** (API 1.60, Cipi 5.32.0+) — `instances()`, `enableDatabase()` (`dedicated`, `class`, `storage`, `copy`, `replace`, `force`), `disableDatabase()`, `enableCache()` (`dedicated`, `class`, `sessions`), `disableCache()`, `enableQueues()`, `disableQueues()`. Class names, storage, queue names and `replace` without a copy are checked before anything is sent (`ConfigurationException`). Nothing here deletes a database, a cache, queues or an instance.

## [1.22] — 2026-12-10

### Added

- **`serverless()`: a Laravel app on AWS Lambda with Bref** (API 1.59+, Cipi 5.31.0+) — `server()`, `setup()`, `get()`, `doctor()`, `logs()`, `eject()` (a `serverless.yml` for plain Bref), and as jobs `enableOffload()` (some routes), `enablePrimary()` (the whole app behind CloudFront), `enable()`, `disable()`, `deploy()`, `syncEnv()`, `cutover()`, `failback()`. `aws()->policy()` documents its third policy, `server_lambda_policy`.
- **`bans()`**: the addresses fail2ban and CrowdSec keep out — `list()` by jail, `check()` where one address is banned and until when, `lift()` every ban of an address or the ban of one source (`recidive`, `sshd`, any jail, `crowdsec`). `check()` and `lift()` of one source need API 1.59+ and Cipi 5.31.0+. The address and the source are checked before anything is sent.

## [1.21] — 2026-12-10

### Added

- **`aws()`: SES mail and S3 storage for an app on EC2** (API 1.58+, Cipi 5.30.0+) — `server()`, `policy()`, `install()`, `get()`, `doctor()`, `enableMail()` and `disableMail()`, `enableStorage()` and `disableStorage()`, `sync()`, `rotateKey()`. Nothing deletes: destroying and uninstalling stay at the server's shell.
- **`auditLog()->server()`**: the server's ledger of changes made over SSH, by cron and by timers (API 1.58+, Cipi 5.30.0+).
- **The `actor_ip` option**: where the person an app acts for is, sent as `X-Cipi-Actor-Ip` and recorded as claimed (API 1.58+). It must be one IP address.

## [1.20] — 2026-12-10

### Added

- **`sbom()`**: what an app's release is made of (Composer, Cargo, Go, npm, WordPress) as CycloneDX 1.6 (`cyclonedx()`), SPDX 2.3 (`spdx()`) or a `summary()`, for the live release or a past one, development dependencies on request (API 1.57+, Cipi 5.29.0+).
- **`auditLog()`**: the panel API's audit trail — `list()` with filters, and `verify()` of its hash chain (API 1.57+, ability `audit-view`).
- **The `actor` option** (`CIPI_ACTOR` in Laravel): who is acting behind the token, sent with every request as `X-Cipi-Actor` and recorded as claimed. One line of at most 190 characters.

## [1.19] — 2026-12-09

### Added

- **`disableFunctions()`**: `list()` and `add()` the PHP functions disabled for an app (API 1.56+, Cipi 5.28.1+; cipi-sh/cipi#617). Taking a function off the list stays at the server's shell.

## [1.18] — 2026-12-06

### Added

- **`apps()->clone()`**: a copy of a Laravel or a custom app (`domain`, `name`, `branch`, `env`, `with_db`); other app types are copied as a preview.
- **`apps()->status()`**: an app's scheduler, processes, database and Valkey sizes, and checks on its `.env`.
- `apps()->create()` and `update()` document `shared_dirs` (directories kept between releases) and `switch` (`bluegreen` or `recreate`); `deploys()->history()` and `last()` document each live release's `commit` and `subject`.

All of it needs cipi/api 1.55.0+ and Cipi CLI 5.26.0+ (cloning a Laravel app works on older ones).

## [1.17] — 2026-12-05

### Added

- **`ssl()`: a certificate of your own** — `custom()`, `installCustom()` (PEM text), `installCustomFromFiles()`, `removeCustom()`; `install(replaceCustom: true)` issues Let's Encrypt's over it, and without it that is a `ConflictException` (cipi/api 1.54.0, Cipi 5.25.0).
- **`go()`: the Go of Laravel Go apps** — `status()`, `install()`, `update()`, `clean()`; `apps()->create()` documents the `laravel-go` framework and `go_main` (cipi/api 1.54.0, Cipi 5.25.0).

## [1.16] — 2026-12-02

### Added

- **`serverDomain()`**: the server's domain — `show()`, `set()` and `remove()` as jobs, `sync()` (cipi/api 1.53, Cipi 5.24).
- **`webhooks()`**: an app's webhook for every app type — `show()`, automatic deploys on and off (`setAuto()`, `enableAuto()`, `disableAuto()`), `rotate()` (cipi/api 1.53, Cipi 5.24).
- **`previews()`**: `list()`, `create()`, `keep()`, `delete()` (cipi/api 1.53, Cipi 5.24).
- **`run()->commandsFor()`**: what is worth running in an app, by its type (API 1.53+).
- `logs()` takes the type `app`, the application's own log whatever the app is, and `symfony`, `wordpress`, `node` and `rust` (API 1.53+).

## [1.15] — 2026-12-02

### Added

- **WordPress, Symfony and Laravel Rust apps**: `apps()->create()` documents the three `framework` values (`wordpress`, `symfony`, `laravel-rust`), the repository each requires and their options — docroot `web` for Bedrock, `db` and `no_db`, `queue` and `scheduler`, a Symfony app's `worker` and `scheduler`, a Laravel Rust app's `ssr`; `apps()->update()` takes `queue`, `scheduler` and `ssr` (cipi/api 1.52.0, Cipi 5.23.0). The SDK already passed these keys through.
- **`rust()`**: the toolchain of Laravel Rust apps — `status()`, `install()`, `update()`, `prune()`, and `clean()` of an app's build cache (cipi/api 1.52+, Cipi 5.23+).
- **`nginx()->wildcards()` and `syncWildcards()`**: the names under another app's wildcard that Cipi holds until they have HTTPS of their own (cipi/api 1.52+, Cipi 5.23.0+).

## [1.14] — 2026-11-29

### Added

- **`protocols()`**: HTTP/2 and HTTP/3 for the whole server — `status()`, `enableHttp2()`, `disableHttp2()`, `enableHttp3()`, `disableHttp3()`, each off until turned on (cipi/api 1.51, Cipi 5.22.0). What the server refuses is a `ValidationException` in its words; nothing is forced over the API.

## [1.13.0] — 2026-11-29

### Added

- **`objectCache()`**: the WordPress object cache of a custom app, on a Valkey of its own — `show()`, `enable()`, `disable()`, `flush()` (cipi/api 1.50, Cipi 5.20.0). No password is returned.
- **`cache()->enable(storage:)`**: `memory` keeps an app's cached pages in a tmpfs of its own, `disk` puts them back on disk (API 1.50+, Cipi 5.20+).

### Fixed

- `Options::VERSION`, and with it `Cipi::VERSION` and the user agent, says `1.13.0`: 1.10.0, 1.11.0 and 1.12 said `1.9.0`.

## [1.12] — 2026-11-28

### Added

- **Zero Trust: the mesh network** (Tailscale, NetBird; cipi/api 1.48, Cipi 5.18.0) — `zeroTrust()->mesh()`, and `joinMesh()`, `leaveMesh()`, `lockMesh()`, `unlockMesh()`, `tailscaleSsh()` with the `zt-manage` ability; `status()` and `lockMesh()` take the address of the person at the panel. `ZeroTrust::TAILSCALE` and `ZeroTrust::NETBIRD`.
- **`sync()`**: apps sent to another server — `key()`, `check()`, `ready()`, `trust()`, `untrust()`, `push()` (cipi/api 1.48+, Cipi 5.18.0+, ability `sync-manage`). Node apps are skipped.
- **Backups set up from the panel**: `configure()` (the local folder and a nightly profile), S3 buckets and SFTP servers as destinations — `addS3Destination()`, `updateS3Destination()`, `addSftpDestination()`, `updateSftpDestination()`, `destinationKey()`, `removeDestination()` — with `profiles` (Cipi 5.19.1+), and `encryptionKey()`, `rotateKey()`, `prune()` (SFTP destinations API 1.48+, the rest API 1.49+).
- **`updates()`**: how the server updates Cipi — `policy()` and `setPolicy()` (cipi/api 1.48+, Cipi 5.18.0+).
- **`cache()->purge()`**: some pages of an app's page cache, not all (API 1.48+).
- `apps()->create()` documents `db`, a database made with a custom or a Node app (cipi/api 1.48.0+, Cipi 5.18.0+), and `deployConfig()->update()` documents `build_timeout` and `step_timeout` (Cipi 5.18.0+).

### Changed

- **`wait()` follows a deploy for as long as the panel lets it run.** It gave every job 300 seconds unless told otherwise, so a deploy with a long frontend build threw `TimeoutException` while it was still going. Without a timeout, a deploy (`app-deploy`) and a transfer of apps (`sync-push`) are now followed for two hours (`Jobs::DEPLOY_WAIT_SECONDS`, 7260 seconds) and every other job for 300 seconds, as before (`Jobs::WAIT_SECONDS`). `$timeoutSeconds` is `?int`, null by default; a timeout that is given may be up to 7200 seconds, where it was 3600.

## [1.11.0] — 2026-11-27

### Added

- **`packages()->install()` and `remove()`**: an entry of the server's closed catalog of optional packages, installed or removed as a job (cipi/api 1.44+, Cipi 5.14.0+, ability `packages-manage`). `install()` also completes a partial install and updates an outdated upstream entry. `list()` documents `kind`, `binaries`, `missing`, `source`, `version`, `installed_version` and `outdated`.
- **`nginx()`**: an app's own nginx directives — `show()`, `update()`, `reset()` (cipi/api 1.44, Cipi 5.14.0). `nginx -t` runs before the reload, and a refused text changes nothing.
- **`cache()`**: the nginx page cache of an app — `list()`, `show()`, `enable()`, `disable()`, `clear()`, and `exclude()` for the paths it never caches, also `enable(exclude:)` (API 1.47, Cipi 5.17).
- **`octane()`**: the PHP of an Octane app — `show()`, `php()`, `restart()`, `builds()`, `upgrade()` (API 1.47, Cipi 5.17).
- **`valkey()`**: Valkey per app — `list()`, `isolate()`, `isolateAll()`, `share()`, `restart()`, `flushShared()` (API 1.47, Cipi 5.17).
- **`notifications()->settings()`, `setTimezone()` and `setServerName()`**: the time zone and the server name notifications use (API 1.47, Cipi 5.17).

## [1.10.0] — 2026-11-24

### Added

- **`env()->reorder()` and `env()->update(order:)`**: the keys of an app's `.env` in the order given, every key once; comments above a key move with it (cipi/api 1.43, Cipi 5.13.0). An order that is not a list of keys, each once, throws `ConfigurationException` before anything is sent.

### Changed

- Documented for cipi/api 1.43 and Cipi 5.13.0: a backup profile's `exclude_paths`; `deploys()->status()`'s `paused_commit`, and what `unlock()` resumes; `server` and `label` in `databases()->engines()`; `agent` in `basicAuth()->status()` and `notice` in `basicAuth()->enable()`.

## [1.9.0] — 2026-11-23

### Added

- **`notifications()`**: every notification channel of the server (SMTP, Resend, SES, Slack, Discord, Mattermost, Google Chat, Telegram, ntfy, Pushover, webhook) — `get()`, `add()`, `update()`, `remove()`, `enable()`, `disable()`, `test()` — and its triggers: `triggers()`, `setTriggers()`, `setAllTriggers()`, `resetTriggers()` (API 1.42, Cipi 5.12). Secrets are never returned; an update that leaves one out keeps it.

## [1.8.0] — 2026-11-23

### Fixed

- `Options::VERSION`, and with it `Cipi::VERSION` and the user agent, says `1.8.0`: the 1.6.0 release said `1.7.0`, a version that was never tagged, and 1.5.0 said `1.4.0`. Nothing else changed.

## [1.6.0] — 2026-11-23

### Added

- **`metrics()`**: metrics and health history — `overview()`, `series()`, `uptime()`, `events()`, `settings()`, `updateSettings()`, `retention()`, `setHeartbeat()`, `removeHeartbeat()`, `testHeartbeat()` (cipi/api 1.41, Cipi 5.11). They were written as 1.7.0 and released in 1.6.0; there is no 1.7.0 tag.
- **`basicAuth()->agent()` and `setAgent()`**: whether the cipi/agent routes of an app are left out of its basic auth (cipi/api 1.41).
- **`backups()`**: `status()`, `runs()`, `run()`, `verify()`, `testDestinations()`, and profiles — `createProfile()`, `updateProfile()`, `deleteProfile()`, `enableProfile()`, `disableProfile()` (cipi/api 1.39.0+, Cipi CLI 5.9.0+, abilities `backups-view` and `backups-manage`).
- **`deploys()->status()`, `history()` and `last()`**: a deploy's state and the tail of its log (cipi/api 1.37.0+, Cipi CLI 5.8.4+), an app's deploys and the last one of every app (cipi/api 1.39.0+, Cipi CLI 5.9.0+).
- **`node()->install()`, `upgrade()`, `setDefault()` and `remove()`**: Node runtimes, as jobs (cipi/api 1.39.0+, Cipi CLI 5.9.0+, ability `node-runtimes-manage`).
- **Databases linked to an app, and a dump restored from your machine**: `databases()->create(app:)`, `link()`, `unlink()`; `restoreLocal()` sends a `.sql` or `.sql.gz` from the machine the SDK runs on, a chunk at a time, and starts the restore, with each step on its own — `uploadLimits()`, `upload()`, `startUpload()`, `uploadChunk()`, `cancelUpload()`, `restoreUpload()` (cipi/api 1.39.0+, Cipi CLI 5.9.0+).

### Changed

- The tests run on PHP 8.2 to 8.6 (8.5 and 8.6 added).

### Fixed

- **Requests could reach the panel without their body on PHP 8.3+.** The redirect protocols were set to an empty list, which libcurl refuses, and `curl_setopt_array()` stops at the first option that fails, so every option after it, the request body among them, was left unset. They are narrowed to HTTPS now, and a request whose options cannot all be set throws `TransportException` instead of being sent.

## [1.5.0] — 2026-10-28

### Changed

- `jobs()->get()` documents that with cipi/api 1.36.1+ the token must hold the ability the job was created under: without it the panel answers 404, as for an unknown id, and the method throws `NotFoundException`.

## [1.4.0] — 2026-10-27

### Added

- **An app's environment label, `env`** (cipi/api 1.36.0+, Cipi CLI 5.8.0+): set with `apps()->create()`, changed with `update()`, read from `list()` and `get()`. It is `production` unless set; an older panel omits the key, so read it as `$app['env'] ?? 'production'`. A bad label is a `ValidationException` (422).
- `yml()` follows the label: the server reads `cipi-<env>.yml` first, then `cipi.yml`; `status()` returns `env` next to `file`, and the file may set `deploy.branch`.

## [1.3.0] — 2026-10-22

### Added

- **`yml()`**: an app's `cipi.yml` — `status()` (the file, its validation and the plan of what `apply()` would change), `apply()` as a job (`app-yml-apply`), `enableAuto()` and `disableAuto()` to apply it after every deploy (cipi/api 1.35.0+, Cipi CLI 5.6.4+, abilities `yml-view` and `yml-manage`). An apply that ends `partial`, `blocked`, `invalid` or `no-file` fails the job but keeps its result: read it with `jobs()->wait($job, throwOnFailure: false)`.

## [1.2.0] — 2026-10-15

### Added

- `apps()->create()` documents and types `node_build`, the asset build of a Laravel app run in every deploy before the release goes live, for example `npm ci && npm run build` (cipi/api 1.34.0+, Cipi CLI 5.6.0+). A command the panel refuses is a `ValidationException` (422).
- `jobs()->get()` documents `repository_access` in the result of `app-create`, and of an `app-edit` that changed the repository or the branch: whether the app's deploy key can read its repository. `app-create` also gains `build`. Both keys may be absent on older servers.

## [1.1.0] — 2026-10-09

### Added

- **`limits()`**: an app's FPM, memory, worker and soft disk limits — `get()`, and `update()` as a job (cipi/api 1.33; Cipi CLI 5.5.0+ for `disk_limit_gb`).
- **`ssl()->install()` takes `dns`, `account`, `wildcard` and `http`**: DNS-01 through Cloudflare, a wildcard, or back to HTTP-01 (Cipi CLI 5.5.0+). With no options it reissues the certificate as it was last issued (Cipi CLI 5.5.1+ for DNS-01).
- **`ssl()->dnsAccounts()`, `setDnsAccount()` and `removeDnsAccount()`**: the Cloudflare accounts DNS-01 uses. Tokens are never returned.
- **`disk()->usage()` and `disk()->databases()`**: read-only disk usage of the filesystem `/home` is on and of every app, and the size of every database (Cipi CLI 5.5.2+).

## [1.0] — 2026-10-07

### Added

- **The first release**: a PHP client for the Cipi panel API (cipi/api) with a Sanctum token, for PHP 8.2+ with `ext-curl` and `ext-json`. `Cipi::connect($baseUrl, $token, $options)`; responses are the JSON body as an array, and `wait()` polls a queued job until it is `completed` or `failed`.
- Resources: `apps()`, `basicAuth()`, `env()`, `authJson()`, `artisan()`, `run()`, `deployConfig()`, `logs()`, `aliases()`, `www()`, `redirects()`, `proxies()`, `node()`, `deploys()`, `ssl()`, `databases()`, `php()`, `ssh()`, `services()`, `smtp()`, `health()`, `search()`, `packages()`, `monitor()`, `zeroTrust()`, `server()`, `ipWhitelist()`, `jobs()`, and `request()` for any `/api` path the SDK does not wrap.
- Laravel 11, 12 and 13, optional: a service provider, a published config (`CIPI_BASE_URL`, `CIPI_TOKEN`, `CIPI_TIMEOUT`, `CIPI_ALLOW_HTTP`) and the `Cipi` facade.
- A typed exception for each failure: `AuthenticationException` (401), `AuthorizationException` (403), `NotFoundException` (404), `ConflictException` (409), `ValidationException` (422), `RateLimitException` (429), `ServerException` (5xx), and `JobFailedException` and `TimeoutException` from `wait()`.
- HTTPS and certificate checks by default (`allow_http` for a local panel); redirects are not followed; the token is sent only in the `Authorization` header and removed from exception messages and dumps; reads retry 429 and 503 when `Retry-After` is at most 10 seconds, writes are never retried; response bodies are capped at 16 MiB.
