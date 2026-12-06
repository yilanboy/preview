<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Text;

use Throwable;
use Yilanboy\Preview\Exceptions\RenderFailure;
use Yilanboy\Preview\Text\Enums\Font;

final class FontStorage
{
    private const string DEFAULT_BASE_URL = 'https://cdn.jsdelivr.net/gh/yilanboy/preview@main/fonts';

    private static ?string $storagePath = null;

    private static ?string $baseUrl = null;

    public static function setStoragePath(?string $path): void
    {
        self::$storagePath = $path !== null ? rtrim($path, '/\\') : null;
    }

    public static function getStoragePath(): string
    {
        return self::$storagePath ?? sys_get_temp_dir().'/yilanboy-preview/fonts';
    }

    public static function setBaseUrl(?string $url): void
    {
        self::$baseUrl = $url !== null ? rtrim($url, '/') : null;
    }

    public static function getBaseUrl(): string
    {
        return self::$baseUrl ?? self::DEFAULT_BASE_URL;
    }

    public static function resolve(Font $font): string
    {
        $dir = self::getStoragePath();
        $targetPath = $dir.'/'.$font->value;

        if (is_file($targetPath)) {
            return $targetPath;
        }

        self::ensureDirectory($dir);

        return self::withLock($targetPath.'.lock', static function () use ($font, $targetPath): string {
            clearstatcache(true, $targetPath);

            if (is_file($targetPath)) {
                return $targetPath;
            }

            return self::fetchAndSave($font, $targetPath);
        });
    }

    public static function download(Font $font): string
    {
        $dir = self::getStoragePath();
        self::ensureDirectory($dir);

        $targetPath = $dir.'/'.$font->value;

        return self::withLock(
            $targetPath.'.lock',
            static fn (): string => self::fetchAndSave($font, $targetPath),
        );
    }

    public static function downloadAll(): void
    {
        foreach (Font::cases() as $font) {
            self::download($font);
        }
    }

    public static function reset(): void
    {
        self::$storagePath = null;
        self::$baseUrl = null;
    }

    private static function ensureDirectory(string $dir): void
    {
        $dirReady = is_dir($dir) || self::invokeQuietly(static fn (): bool => mkdir($dir, 0o777, true)) || is_dir($dir);

        if (! $dirReady) {
            throw new RenderFailure("Failed to create font directory: {$dir}");
        }
    }

    /**
     * Execute a callback while holding an exclusive per-font file lock.
     * Verifies the locked descriptor still matches the path's inode so
     * unlinking on release cannot cause two processes to lock different inodes.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private static function withLock(string $lockPath, callable $callback): mixed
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
                break;
            }

            flock($lock, LOCK_UN);
            fclose($lock);
        }

        try {
            return $callback();
        } finally {
            if ($fdStat['ino'] !== 0) {
                self::invokeQuietly(static fn (): bool => unlink($lockPath));
            }

            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function fetchAndSave(Font $font, string $targetPath): string
    {
        $tempPath = $targetPath.'.tmp.'.bin2hex(random_bytes(4)).'.ttf';
        $url = self::getBaseUrl().'/'.$font->value;

        $out = self::invokeQuietly(
            static fn () => fopen($tempPath, 'wb'),
        );

        if ($out === false) {
            throw new RenderFailure("Failed to open temporary file for writing: {$tempPath}");
        }

        try {
            try {
                $error = self::fetchToStream($url, $out);
            } finally {
                fclose($out);
            }

            if ($error !== null) {
                throw new RenderFailure("Failed to download font [{$font->value}] from {$url}: {$error}");
            }

            if (! FontValidator::isValidFont($tempPath)) {
                throw new RenderFailure("Downloaded file for [{$font->value}] from {$url} is not a valid font");
            }

            if (! self::invokeQuietly(static fn (): bool => rename($tempPath, $targetPath))) {
                throw new RenderFailure("Failed to save font to: {$targetPath}");
            }
        } catch (Throwable $e) {
            self::invokeQuietly(static fn (): bool => is_file($tempPath) && unlink($tempPath));

            throw $e;
        }

        return $targetPath;
    }

    /**
     * Download a URL (or local path) directly into an open stream via libcurl.
     * Returns an error message on failure, or null when the transfer succeeded.
     *
     * @param  resource  $out
     */
    private static function fetchToStream(string $url, mixed $out): ?string
    {
        $curlUrl = preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) === 1 ? $url : 'file://'.$url;
        $ch = curl_init($curlUrl);

        if ($ch === false) {
            return 'Failed to initialize cURL';
        }

        curl_setopt_array($ch, [
            CURLOPT_FILE => $out,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_REDIR_PROTOCOLS_STR => 'http,https',
            CURLOPT_FAILONERROR => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERAGENT => 'yilanboy-preview',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        if (curl_exec($ch) === false) {
            $message = curl_error($ch);

            return $message !== '' ? $message : 'Unknown cURL error';
        }

        return null;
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
