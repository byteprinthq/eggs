<?php

declare(strict_types=1);

namespace SwitchGame;

/**
 * What was in the folder of a game when it was put away, written down on the panel. The file manager does not let anybody into that folder, but SFTP and
 * the addresses for uploads do, so before a game comes back it is compared with this. Nobody but the panel can change the list.
 */
final class Stock
{
    /** A game with more than this is written down from the top as far as it goes. What was not looked into is not compared. */
    private const int FOLDERS = 400;

    private const int ENTRIES = 20_000;

    /** So many names are shown. */
    private const int SHOWN = 8;

    /**
     * @param  list<string>  $leave  names at the top that do not belong to it
     * @return array{all: bool, size: int, folders: list<string>, files: array<string, array{int, int}>} size and time of every file; -1 for a folder
     */
    public static function take(ServerFiles $files, string $folder, int $seconds, array $leave = []): array
    {
        $until = microtime(true) + $seconds;
        $stock = ['all' => false, 'size' => 0, 'folders' => [], 'files' => []];
        for ($next = ['']; $next !== []; $stock['folders'][] = $inside) {
            if (count($stock['folders']) >= self::FOLDERS || count($stock['files']) >= self::ENTRIES || microtime(true) > $until) {
                return $stock;
            }
            $inside = array_shift($next);
            foreach (self::look($files, $folder, $inside) as $path => $entry) {
                $path = (string) $path;
                if (in_array($path, $leave, true)) {
                    continue;
                }
                $stock['files'][$path] = $entry;
                if ($entry[0] < 0) {
                    $next[] = $path;
                } else {
                    $stock['size'] += $entry[0];
                }
            }
        }

        return ['all' => true] + $stock;
    }

    /**
     * What is different now. Null: nothing. The mark stands for exactly these differences, so that a yes to them is not a yes to others.
     *
     * @param  array{folders: list<string>, files: array<string, array{int, int}>}  $stock
     * @return array{mark: string, missing: list<string>, added: list<string>, changed: list<string>, more: int}|null
     */
    public static function compare(ServerFiles $files, string $folder, array $stock, int $seconds): ?array
    {
        $until = microtime(true) + $seconds;
        $inside = [];
        foreach ($stock['files'] as $path => $entry) {
            $inside[self::above((string) $path)][$path] = $entry;
        }
        $found = ['missing' => [], 'added' => [], 'changed' => []];
        $gone = [];
        foreach ($stock['folders'] as $one) {
            // Of a folder that is not there any more, only its own name is said.
            if (isset($gone[$one]) || isset($gone[self::above($one)])) {
                $gone[$one] = true;

                continue;
            }
            throw_if(microtime(true) > $until, Refused::class, 'node');
            $now = self::look($files, $folder, $one);
            foreach ($inside[$one] ?? [] as $path => $entry) {
                $there = $now[$path] ?? null;
                if ($there === null || ($entry[0] < 0) !== ($there[0] < 0)) {
                    $found['missing'][$path] = null;
                    $gone[$path] = true;
                } elseif ($entry[0] >= 0 && $entry !== $there) {
                    $found['changed'][$path] = $there;
                }
            }
            $found['added'] += array_diff_key($now, $inside[$one] ?? []);
        }
        if (array_filter($found) === []) {
            return null;
        }
        $names = array_map(fn (array $some): array => array_map(strval(...), array_keys($some)), $found);

        return ['mark' => hash('sha256', (string) json_encode($found))] + array_map(fn (array $some): array => array_slice($some, 0, self::SHOWN), $names)
            + ['more' => array_sum(array_map(fn (array $some): int => max(0, count($some) - self::SHOWN), $names))];
    }

    /** @param array<string, mixed> $stock */
    public static function pack(array $stock): string
    {
        return base64_encode((string) gzcompress((string) json_encode(array_intersect_key($stock, ['folders' => 0, 'files' => 0]), JSON_INVALID_UTF8_SUBSTITUTE)));
    }

    /** @return array{folders: list<string>, files: array<string, array{int, int}>}|null */
    public static function unpack(?string $packed): ?array
    {
        return $packed === null ? null : json_decode((string) gzuncompress((string) base64_decode($packed)), true);
    }

    /** @return array<string, array{int, int}> */
    private static function look(ServerFiles $files, string $folder, string $inside): array
    {
        $all = [];
        foreach ($files->list(trim("$folder/$inside", '/')) as $file) {
            $all[ltrim("$inside/$file[name]", '/')] = $file['directory'] ? [-1, 0] : [(int) $file['size'], (int) strtotime((string) $file['modified'])];
        }

        return $all;
    }

    private static function above(string $path): string
    {
        return str_contains($path, '/') ? substr($path, 0, (int) strrpos($path, '/')) : '';
    }
}
