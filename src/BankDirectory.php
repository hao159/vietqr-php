<?php

declare(strict_types=1);

namespace Hao159\VietQR;

use Hao159\VietQR\Internal\Fields;
use Hao159\VietQR\Internal\Text;

/** Purely local bank alias registry; neither an account lookup nor a reachability check. */
final class BankDirectory
{
    private array $entries = [];
    private array $aliases = [];
    private array $metadata = [];

    /**
     * @param array<int,array{bin:string,code:string,name:string,aliases?:string[]}> $entries
     * Use an explicit reviewed local data set, or standard() for the bundled snapshot.
     */
    public function __construct(array $entries)
    {
        foreach ($entries as $entry) {
            if (!is_array($entry) || !is_string($entry['bin'] ?? null)
                || !is_string($entry['code'] ?? null) || !is_string($entry['name'] ?? null)
                || !is_array($entry['aliases'] ?? [])) {
                throw new ValidationException('bankDirectory', 'Invalid directory entry.');
            }
            $bin = Fields::bin($entry['bin']);
            if (isset($this->entries[$bin])) {
                throw new ValidationException('bankDirectory', 'Duplicate BIN; put alternate names in aliases.');
            }
            $names = array_merge([$entry['code'], $entry['name']], $entry['aliases'] ?? []);
            foreach ($names as $alias) {
                $key = self::alias($alias);
                if ($key === '' || preg_match('/\A[0-9]+\z/D', $key)) {
                    throw new ValidationException('bankDirectory', 'Invalid bank alias.');
                }
                if (isset($this->aliases[$key]) && $this->aliases[$key] !== $bin) {
                    throw new ValidationException('bankDirectory', 'Conflicting bank alias.');
                }
                $this->aliases[$key] = $bin;
            }
            $this->entries[$bin] = [
                'bin' => $bin,
                'code' => $entry['code'],
                'name' => $entry['name'],
                'aliases' => array_values($entry['aliases'] ?? []),
            ];
        }
    }

    public static function standard(): self
    {
        static $directory;
        if ($directory === null) {
            $json = file_get_contents(__DIR__ . '/../data/banks.json');
            if ($json === false) {
                throw new \RuntimeException('Bundled bank directory is missing.');
            }
            $data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
            $directory = new self($data);
            $metadata = file_get_contents(__DIR__ . '/../data/bank-metadata.json');
            if ($metadata === false) {
                throw new \RuntimeException('Bundled bank metadata is missing.');
            }
            $directory->metadata = json_decode($metadata, true, 32, JSON_THROW_ON_ERROR);
        }

        return $directory;
    }

    /** @return array<int,array{bin:string,code:string,name:string,aliases:string[]}> */
    public function all(): array
    {
        return array_values($this->entries);
    }

    public function find($bank): ?array
    {
        if (!is_string($bank) && !is_int($bank)) {
            return null;
        }
        if (preg_match('/\A[0-9]{6}\z/D', (string) $bank)) {
            return $this->entries[(string) $bank] ?? null;
        }
        try {
            $key = self::alias((string) $bank);
        } catch (ValidationException $e) {
            return null;
        }
        $bin = $this->aliases[$key] ?? null;

        return $bin === null ? null : $this->entries[$bin];
    }

    /**
     * Return an explicit six-digit BIN even if it was not in the snapshot.
     * Alias resolution is exact (case/spacing/dash-insensitive); no fuzzy guesses.
     */
    public function resolve($bank): string
    {
        if ((is_string($bank) || is_int($bank)) && preg_match('/\A[0-9]{6}\z/D', (string) $bank)) {
            return Fields::bin($bank);
        }
        $entry = $this->find($bank);
        if ($entry === null) {
            throw new ValidationException('acqId', 'Unknown bank alias; provide a verified six-digit BIN.');
        }

        return $entry['bin'];
    }

    /**
     * Display name from the local metadata snapshot. It is not a live legal
     * identity or account verification. Custom directories retain their names.
     */
    public function fullName($bank): ?string
    {
        $entry = $this->find($bank);
        if ($entry === null) {
            return null;
        }
        return $this->metadataFor($bank, $entry['bin'])['fullName'] ?? $entry['name'];
    }

    /**
     * Optional references to the asset publisher, not bundled logo artwork.
     * Unknown entries or custom directories without metadata return null.
     * No URL is fetched or used by QR rendering.
     *
     * @return array{rectangle:array{png:?string,svg:?string},circle:array{png:?string,svg:?string}}|null
     */
    public function logos($bank): ?array
    {
        $entry = $this->find($bank);
        return $entry === null ? null : ($this->metadataFor($bank, $entry['bin'])['logos'] ?? null);
    }

    /**
     * Get an optional external logo reference. Use only a permitted local copy
     * of the PNG bytes for withLogo(); do not pass a URL into the QR renderer.
     */
    public function logoUrl($bank, $shape = 'rectangle', $format = 'png'): ?string
    {
        if (!in_array($shape, ['rectangle', 'circle'], true)) {
            throw new ValidationException('logoShape', 'Choose rectangle or circle.');
        }
        if (!in_array($format, ['png', 'svg'], true)) {
            throw new ValidationException('logoFormat', 'Choose png or svg.');
        }
        return $this->logos($bank)[$shape][$format] ?? null;
    }

    /** @internal A BIN alone cannot distinguish co-branded wallets. */
    private function metadataFor($bank, string $bin): array
    {
        $metadata = $this->metadata[$bin] ?? [];
        // Preserve the explicitly chosen brand if it is an exact known variant.
        // Resolving a numeric BIN yields only the canonical organisation's data.
        if (isset($metadata['variants']) && is_string($bank) && !preg_match('/\A[0-9]{6}\z/D', $bank)) {
            $alias = self::alias($bank);
            return $metadata['variants'][$alias] ?? $metadata;
        }
        return $metadata;
    }

    private static function alias($value): string
    {
        $ascii = Text::ascii($value, 'bankDirectory', 80);
        if (!preg_match('/\A[A-Za-z0-9 ._-]+\z/D', $ascii)) {
            throw new ValidationException('bankDirectory', 'Unsupported bank alias characters.');
        }

        return strtoupper(str_replace([' ', '.', '-', '_'], '', $ascii));
    }
}
