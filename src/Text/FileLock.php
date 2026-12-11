<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Text;

use Yilanboy\Preview\Exceptions\RenderFailure;

/**
 * Exclusive per-file lock verified by inode so unlinking on release cannot
 * cause concurrent processes to lock distinct inodes.
 *
 * @internal
 */
final readonly class FileLock
{
    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function run(string $lockPath, callable $callback): mixed
    {
        [$lock, $inode] = self::acquire($lockPath);

        try {
            return $callback();
        } finally {
            self::release($lock, $lockPath, $inode);
        }
    }

    /**
     * @return array{resource, int}
     */
    private static function acquire(string $lockPath): array
    {
        while (true) {
            $lock = self::invokeQuietly(static fn () => fopen($lockPath, 'c'));

            if ($lock === false) {
                throw new RenderFailure("Failed to open lock file: {$lockPath}");
            }

            if (! flock($lock, LOCK_EX)) {
                fclose($lock);

                throw new RenderFailure("Failed to acquire lock: {$lockPath}");
            }

            $fdStat = fstat($lock);

            if ($fdStat === false) {
                flock($lock, LOCK_UN);
                fclose($lock);

                throw new RenderFailure("Failed to inspect lock file: {$lockPath}");
            }

            clearstatcache(true, $lockPath);
            $pathStat = self::invokeQuietly(static fn (): array|false => stat($lockPath));

            if ($pathStat !== false && $pathStat['ino'] === $fdStat['ino'] && $pathStat['dev'] === $fdStat['dev']) {
                return [$lock, $fdStat['ino']];
            }

            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * @param  resource  $lock
     */
    private static function release(mixed $lock, string $lockPath, int $inode): void
    {
        if ($inode !== 0) {
            self::invokeQuietly(static fn (): bool => unlink($lockPath));
        }

        flock($lock, LOCK_UN);
        fclose($lock);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private static function invokeQuietly(callable $callback): mixed
    {
        set_error_handler(static fn (): bool => true);

        try {
            return $callback();
        } finally {
            restore_error_handler();
        }
    }
}
