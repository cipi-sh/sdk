<?php

declare(strict_types=1);

namespace Cipi\Sdk\Resources;

use Cipi\Sdk\Exception\ConfigurationException;

/**
 * The SBOM of an app (API 1.57+, Cipi 5.29.0+): what its live release — or
 * one kept in releases/ — is made of, read on the server from the files the
 * package managers left in it: Composer, Cargo.lock, the Go binary or go.mod,
 * package-lock.json, WordPress core, plugins and themes. Read-only.
 */
final class Sbom extends Resource
{
    public const FORMATS = ['cyclonedx', 'spdx', 'summary'];

    /**
     * The document: CycloneDX 1.6 (`bomFormat`, `components`…), SPDX 2.3
     * (`spdxVersion`, `packages`…), or with `summary` the panel's `{data}`.
     *
     * @return array<string, mixed>
     */
    public function get(string $app, string $format = 'cyclonedx', bool $dev = false, ?string $release = null): array
    {
        if (! in_array($format, self::FORMATS, true)) {
            throw new ConfigurationException('SBOM format must be cyclonedx, spdx or summary.');
        }

        return $this->client->get($this->appPath($app).'/sbom', $this->withoutNulls([
            'format' => $format,
            'dev' => $dev ? 1 : null,
            'release' => $release,
        ]));
    }

    /** CycloneDX 1.6, as Dependency-Track, OSV-Scanner and Grype read it. @return array<string, mixed> */
    public function cyclonedx(string $app, bool $dev = false, ?string $release = null): array
    {
        return $this->get($app, 'cyclonedx', $dev, $release);
    }

    /** SPDX 2.3. @return array<string, mixed> */
    public function spdx(string $app, bool $dev = false, ?string $release = null): array
    {
        return $this->get($app, 'spdx', $dev, $release);
    }

    /**
     * `data`: release, commit, counts per ecosystem and one line per component
     * (ecosystem, name, version, purl, licenses, dev).
     *
     * @return array<string, mixed>
     */
    public function summary(string $app, bool $dev = false, ?string $release = null): array
    {
        return $this->get($app, 'summary', $dev, $release);
    }
}
