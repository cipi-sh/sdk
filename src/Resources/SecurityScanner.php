<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

/**
 * A security scanner on the server, per app: Cipi's own checks for the kind of
 * app (Laravel, WordPress, Symfony, Node, Go, Rust, static) and, with the
 * engines installed, Trivy, Gitleaks, Nuclei, WPScan, Nikto, Semgrep, ZAP.
 * It probes only the server's own apps, through 127.0.0.1.
 *
 * A scan is an async job; its report is JSON (`report()`), and `reportPage()`
 * gives the same as HTML, Markdown or text. Issues keep their code across
 * scans (`SHOP-12`) and their state: open, acknowledged, fixed, false positive.
 *
 * The `pentest` profile submits forms: it is started by a person, with
 * `pentestConfirmed: true`, and is never scheduled.
 *
 * API 1.63+, Cipi 6.0+.
 */
final class SecurityScanner extends Resource
{
    /**
     * Every app's Security Scanner — on or off, last grade, open issues — and
     * the engines installed.
     * Ability: `secscan-view`.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->client->get('/secscan');
    }

    /**
     * An app's Security Scanner: its settings, its last scan, its open issues by
     * severity.
     * Ability: `secscan-view`.
     *
     * @return array<string, mixed>
     */
    public function status(string $app): array
    {
        return $this->client->get($this->appPath($app).'/secscan');
    }

    /**
     * Turn the Security Scanner on for an app. Installs the engines asked for
     * (all, standard, none).
     * Ability: `secscan-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function enable(
        string $app,
        ?string $profile = null,
        ?string $schedule = null,
        ?string $at = null,
        ?string $day = null,
        ?string $notify = null,
        ?string $minSeverity = null,
        ?string $engines = null,
        ?string $errors = null,
    ): array {
        return $this->client->post($this->appPath($app).'/secscan', $this->payload([
            'profile' => $profile,
            'schedule' => $schedule,
            'at' => $at,
            'day' => $day,
            'notify' => $notify,
            'min_severity' => $minSeverity,
            'engines' => $engines,
            'errors' => $errors,
        ]));
    }

    /**
     * Change an app's scanner settings: profile, schedule, at, day, notify,
     * min_severity, errors.
     * Ability: `secscan-manage`.
     *
     * @param  array<string, string|int|bool>  $settings
     * @return array<string, mixed>
     */
    public function set(string $app, array $settings): array
    {
        return $this->client->put($this->appPath($app).'/secscan', ['settings' => $settings]);
    }

    /**
     * Turn the Security Scanner off for an app; purge also deletes its reports and
     * its register of issues.
     * Ability: `secscan-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function disable(string $app, bool $purge = false): array
    {
        return $this->client->delete($this->appPath($app).'/secscan', $this->payload(['purge' => $purge ?: null]));
    }

    /**
     * Scan an app now. quick: Cipi's own checks. standard and deep add the
     * engines. pentest runs ZAP's active scan, which submits forms: it needs
     * pentest_confirmed.
     * Ability: `secscan-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function scan(string $app, ?string $profile = null, bool $pentestConfirmed = false): array
    {
        return $this->client->post($this->appPath($app).'/secscan/scan', $this->payload(['profile' => $profile, 'pentest_confirmed' => $pentestConfirmed ?: null]));
    }

    /**
     * An app's register of issues: code, status, severity, title, evidence,
     * remedy, history. Without a status: the open and acknowledged ones.
     * Ability: `secscan-view`.
     *
     * @return array<string, mixed>
     */
    public function issues(string $app, ?string $status = null, ?string $severity = null, ?string $category = null): array
    {
        return $this->client->get($this->appPath($app).'/secscan/issues', ['status' => $status, 'severity' => $severity, 'category' => $category]);
    }

    /**
     * Mark an issue: ack (known), fixed, false-positive, reopen — with a note.
     * Ability: `secscan-manage`.
     *
     * @return array<string, mixed>
     */
    public function markIssue(string $app, string $code, string $status, ?string $note = null): array
    {
        return $this->client->put($this->appPath($app).'/secscan/issues/'.$this->client->segment($code), $this->payload(['status' => $status, 'note' => $note]));
    }

    /**
     * The reports kept for an app: id, when, profile, grade.
     * Ability: `secscan-view`.
     *
     * @return array<string, mixed>
     */
    public function reports(string $app): array
    {
        return $this->client->get($this->appPath($app).'/secscan/reports');
    }

    /**
     * One report, whole: every check, every engine, every finding.
     * Ability: `secscan-view`.
     *
     * @return array<string, mixed>
     */
    public function report(string $app, string $id): array
    {
        return $this->client->get($this->appPath($app).'/secscan/reports/'.$this->client->segment($id));
    }

    /**
     * The last report of an app.
     * Ability: `secscan-view`.
     *
     * @return array<string, mixed>
     */
    public function latestReport(string $app): array
    {
        return $this->client->get($this->appPath($app).'/secscan/report');
    }

    /**
     * A report for people: html (prints to PDF), md or text.
     * Ability: `secscan-view`.
     *
     * @return array<string, mixed>
     */
    public function reportPage(string $app, string $id, string $format): array
    {
        return $this->client->get($this->appPath($app).'/secscan/reports/'.$this->client->segment($id).'/page', ['format' => $format]);
    }

    /**
     * The app's errors read from its logs: each one once, with how many times and
     * when.
     * Ability: `secscan-view`.
     *
     * @return array<string, mixed>
     */
    public function errors(string $app): array
    {
        return $this->client->get($this->appPath($app).'/secscan/errors');
    }

    /**
     * The engines: which are installed, for which profile.
     * Ability: `secscan-view`.
     *
     * @return array<string, mixed>
     */
    public function tools(): array
    {
        return $this->client->get('/secscan/tools');
    }

    /**
     * Install the engines.
     * Ability: `secscan-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function installTools(?string $engines = null): array
    {
        return $this->client->post('/secscan/tools/install', $this->payload(['engines' => $engines]));
    }

    /**
     * Update the engines' own data: Nuclei's templates, Trivy's database.
     * Ability: `secscan-manage`. Async job: poll the returned job_id.
     *
     * @return array<string, mixed>
     */
    public function updateTools(): array
    {
        return $this->client->post('/secscan/tools/update');
    }

    /**
     * The WPScan API token, for the vulnerabilities of plugins and themes. Written
     * to the command's standard input: never on a command line, never in a job.
     * Ability: `secscan-manage`.
     *
     * @return array<string, mixed>
     */
    public function setWpscanToken(string $token): array
    {
        return $this->client->put('/secscan/wpscan-token', ['token' => $token]);
    }

    /**
     * Forget the WPScan API token.
     * Ability: `secscan-manage`.
     *
     * @return array<string, mixed>
     */
    public function clearWpscanToken(): array
    {
        return $this->client->delete('/secscan/wpscan-token');
    }
}
