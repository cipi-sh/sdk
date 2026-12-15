<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

use Cipi\Sdk\Exception\ConfigurationException;

final class Ssl extends Resource
{
    /** What the panel takes for a certificate, its chain and its key together. */
    private const CUSTOM_MAX_BYTES = 262144;

    /**
     * Issue or reissue the app certificate.
     *
     * Omit the options to reissue as the certificate was last issued. Pass dns: "cloudflare"
     * for DNS-01, wildcard to add or drop *.<apex>, or http: true to go back to HTTP-01.
     * Requires Cipi CLI ≥ 5.5.0 for DNS-01 and ≥ 5.5.1 to reissue DNS-01 without a body.
     *
     * An app served with a certificate of your own (custom()) is a 409
     * (ConflictException) unless replaceCustom is true: Let's Encrypt's then
     * takes its place once issued, and yours is removed (cipi/api ≥ 1.54.0, Cipi ≥ 5.25.0).
     *
     * @return array<string, mixed>
     */
    public function install(
        string $app,
        ?string $dns = null,
        ?string $account = null,
        ?bool $wildcard = null,
        ?bool $http = null,
        ?bool $replaceCustom = null,
    ): array {
        $body = $this->withoutNulls([
            'dns' => $dns,
            'account' => $account,
            'wildcard' => $wildcard,
            'http' => $http,
            'replace_custom' => $replaceCustom,
        ]);

        return $this->client->post($this->appPath($app).'/ssl', $body === [] ? null : $body);
    }

    /**
     * Re-apply the HTTP to HTTPS redirect without a new certificate.
     *
     * @return array<string, mixed>
     */
    public function force(string $app): array
    {
        return $this->client->post($this->appPath($app).'/ssl/force');
    }

    /**
     * The certificate of its own an app has — one bought from a CA, issued by
     * a company's CA or made by hand, served instead of the Let's Encrypt one.
     *
     * `data`: `installed`, `active` (the app is served with it), `names`,
     * `subject`, `issuer`, `self_signed`, `not_before`, `not_after` (as openssl
     * prints them), `expires_at` (ISO 8601), `days_left`, `chain_length`,
     * `fingerprint_sha256`. Never the certificate, never the key.
     *
     * Needs cipi/api ≥ 1.54.0 and Cipi ≥ 5.25.0; on an older core the panel
     * answers 503 (ServerException).
     *
     * @return array<string, mixed>
     */
    public function custom(string $app): array
    {
        return $this->client->get($this->appPath($app).'/ssl/custom');
    }

    /**
     * Install a certificate of your own, or the next one over the one installed.
     * Synchronous: the private key is handed to the server in this request and
     * is never queued, stored by the panel's API or returned.
     *
     * $certificate is the PEM certificate — with its chain after it, as in a
     * fullchain.pem, or the chain in $chain. $privateKey is its PEM key, without
     * a passphrase.
     *
     * 422 (ValidationException), in the server's words: a key that is not the
     * certificate's, an expired certificate, one that is not valid for the
     * app's domain. `notes` lists what the server only warned about: an alias
     * the certificate does not cover, an expiry within 30 days, a missing chain.
     * Nothing renews such a certificate: custom() says when it expires.
     *
     * @return array<string, mixed>
     */
    public function installCustom(string $app, string $certificate, string $privateKey, ?string $chain = null): array
    {
        if (! str_contains($certificate, '-----BEGIN ')) {
            throw new ConfigurationException('The certificate is not PEM text. Pass the content of the file, or use installCustomFromFiles().');
        }
        if (! str_contains($privateKey, 'PRIVATE KEY-----')) {
            throw new ConfigurationException('The private key is not PEM text. Pass the content of the file, or use installCustomFromFiles().');
        }

        return $this->client->put($this->appPath($app).'/ssl/custom', $this->withoutNulls([
            'certificate' => $certificate,
            'private_key' => $privateKey,
            'chain' => $chain !== null && trim($chain) !== '' ? $chain : null,
        ]));
    }

    /**
     * installCustom() with the files a CA gives: the certificate (or the full
     * chain), its key and, when it is a file of its own, the chain.
     *
     * @return array<string, mixed>
     */
    public function installCustomFromFiles(string $app, string $certificateFile, string $privateKeyFile, ?string $chainFile = null): array
    {
        return $this->installCustom(
            $app,
            $this->pemFile($certificateFile, 'certificate'),
            $this->pemFile($privateKeyFile, 'private key'),
            $chainFile !== null ? $this->pemFile($chainFile, 'chain') : null,
        );
    }

    /**
     * Remove the certificate of your own: the app is served with its Let's
     * Encrypt (or Cloudflare Origin CA) certificate again, or over http:// when
     * it has none — `notes` says which. 404 (NotFoundException) when the app has none.
     *
     * @return array<string, mixed>
     */
    public function removeCustom(string $app): array
    {
        return $this->client->delete($this->appPath($app).'/ssl/custom');
    }

    /**
     * Cloudflare accounts for DNS-01 and the certificates that renew with each.
     * Tokens are never returned. Requires Cipi CLI ≥ 5.5.0.
     *
     * @return array<string, mixed>
     */
    public function dnsAccounts(): array
    {
        return $this->client->get('/ssl/dns');
    }

    /**
     * Add a Cloudflare account or rotate its token. Synchronous, so the token is not queued.
     * Omit $name to use the account named "default".
     *
     * @return array<string, mixed>
     */
    public function setDnsAccount(string $token, ?string $name = null): array
    {
        return $this->client->put('/ssl/dns', $this->withoutNulls([
            'name' => $name,
            'token' => $token,
        ]));
    }

    /**
     * Remove a Cloudflare account. The panel returns 409 while a certificate still renews with it.
     *
     * @return array<string, mixed>
     */
    public function removeDnsAccount(string $account): array
    {
        return $this->client->delete('/ssl/dns/'.$this->client->segment($account));
    }

    /**
     * The certificate authorities of your own the server trusts, besides the
     * public ones: name, subject, issuer, expiry, SHA-256. API 1.61+, Cipi 5.33+.
     *
     * @return array<string, mixed>
     */
    public function trusted(): array
    {
        return $this->client->get('/ssl/trust');
    }

    /**
     * Trust a CA of your own on the server — the root of the company's CA, say:
     * curl and the post-deploy health check, PHP, Git, Composer and certbot on
     * the server then trust what it signs. $certificate is its PEM certificate
     * (one); $name comes from its CN when left out. Synchronous; the answer's
     * `data.added` is false when the same certificate was trusted already.
     * A server's certificate, an expired one or several in one text are a
     * ValidationException in the server's words.
     *
     * @return array<string, mixed>
     */
    public function trust(string $certificate, ?string $name = null): array
    {
        if (! str_contains($certificate, '-----BEGIN CERTIFICATE-----')) {
            throw new ConfigurationException('The CA certificate is not PEM text. Pass the content of the file, or use trustFromFile().');
        }

        return $this->client->post('/ssl/trust', $this->withoutNulls([
            'certificate' => $certificate,
            'name' => $name,
        ]));
    }

    /**
     * trust() with the file the CA gives (root-ca.pem, ca.crt in PEM).
     *
     * @return array<string, mixed>
     */
    public function trustFromFile(string $certificateFile, ?string $name = null): array
    {
        return $this->trust($this->pemFile($certificateFile, 'CA certificate'), $name);
    }

    /**
     * Stop trusting a CA of your own. 404 (NotFoundException) for a name the server does not have.
     *
     * @return array<string, mixed>
     */
    public function untrust(string $name): array
    {
        return $this->client->delete('/ssl/trust/'.$this->client->segment($name));
    }

    /**
     * Where new certificates are asked for: `ca` is "letsencrypt" or "custom",
     * with the ACME `server`, whether it answers now (`reachable`), the EAB key
     * id (never the HMAC key) and the certificates that renew from it.
     * API 1.61+, Cipi 5.33+.
     *
     * @return array<string, mixed>
     */
    public function acme(): array
    {
        return $this->client->get('/ssl/acme');
    }

    /**
     * Ask every new certificate — apps, previews, panels — of the ACME server of
     * a CA of your own (step-ca, Vault PKI, EJBCA…) instead of Let's Encrypt.
     * $server is the https:// URL of its ACME directory; $eabKid and $eabHmac
     * together when the CA asks for an external account binding. The server is
     * asked for its directory first: one that does not answer, or whose
     * certificate the server does not trust (trust() its root first), is a
     * ValidationException. Each certificate renews where it was issued.
     *
     * @return array<string, mixed>
     */
    public function setAcme(string $server, ?string $eabKid = null, ?string $eabHmac = null): array
    {
        if (($eabKid === null || $eabKid === '') !== ($eabHmac === null || $eabHmac === '')) {
            throw new ConfigurationException('An external account binding takes both the key id and the HMAC key.');
        }

        return $this->client->put('/ssl/acme', $this->withoutNulls([
            'server' => $server,
            'eab_kid' => $eabKid !== '' ? $eabKid : null,
            'eab_hmac' => $eabHmac !== '' ? $eabHmac : null,
        ]));
    }

    /**
     * Back to Let's Encrypt for new certificates.
     *
     * @return array<string, mixed>
     */
    public function removeAcme(): array
    {
        return $this->client->delete('/ssl/acme');
    }

    private function pemFile(string $path, string $what): string
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new ConfigurationException("The {$what} file does not exist or is not readable.");
        }
        $size = filesize($path);
        if ($size === false || $size < 1 || $size > self::CUSTOM_MAX_BYTES) {
            throw new ConfigurationException("The {$what} file is empty, or too large to be a {$what}.");
        }
        $text = file_get_contents($path);
        if ($text === false) {
            throw new ConfigurationException("The {$what} file could not be read.");
        }

        return $text;
    }
}
