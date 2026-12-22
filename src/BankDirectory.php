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

    private static function alias($value): string
    {
        $ascii = Text::ascii($value, 'bankDirectory', 80);
        if (!preg_match('/\A[A-Za-z0-9 ._-]+\z/D', $ascii)) {
            throw new ValidationException('bankDirectory', 'Unsupported bank alias characters.');
        }

        return strtoupper(str_replace([' ', '.', '-', '_'], '', $ascii));
    }
}
