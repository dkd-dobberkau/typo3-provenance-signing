<?php

declare(strict_types=1);

namespace CmsProvenance\ProvenanceSigning\Registry;

use TYPO3\CMS\Core\Core\Environment;

/**
 * Keeps the signed answer to a registry challenge, one per site, in
 * var/provenance-registry. The answer is served for one hour after it was
 * written; a registry checks it within minutes, and an old answer should not
 * linger at a public URL.
 */
class ChallengeResponseStore
{
    public const LIFETIME = 3600;

    public function __construct(
        private readonly ?string $directory = null,
    ) {}

    public function write(string $siteIdentifier, \stdClass $response): void
    {
        $directory = $this->directory();
        if (!is_dir($directory) && !mkdir($directory, 0o750, true) && !is_dir($directory)) {
            throw new \RuntimeException(sprintf('Cannot create %s', $directory));
        }
        file_put_contents($this->path($siteIdentifier), json_encode($response, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), LOCK_EX);
    }

    /**
     * @return string|null the JSON of a response younger than LIFETIME, or null
     */
    public function read(string $siteIdentifier, ?int $now = null): ?string
    {
        $path = $this->path($siteIdentifier);
        clearstatcache(true, $path);
        if (!is_file($path) || ($now ?? time()) - (int)filemtime($path) >= self::LIFETIME) {
            return null;
        }

        return (string)file_get_contents($path);
    }

    public function remove(string $siteIdentifier): bool
    {
        $path = $this->path($siteIdentifier);
        return is_file($path) && unlink($path);
    }

    private function path(string $siteIdentifier): string
    {
        // Site identifiers are folder names; keep the file name safe all the same.
        return $this->directory() . '/challenge-' . preg_replace('/[^A-Za-z0-9_-]/', '_', $siteIdentifier) . '.json';
    }

    private function directory(): string
    {
        return $this->directory ?? Environment::getVarPath() . '/provenance-registry';
    }
}
