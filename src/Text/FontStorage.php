<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Text;

use Yilanboy\Preview\Exceptions\RenderFailure;
use Yilanboy\Preview\Text\Enums\Font;

final class FontStorage
{
    // Pinned to an immutable commit so released versions never pick up font changes on main; see Font::sha256().
    private const string DEFAULT_BASE_URL = 'https://cdn.jsdelivr.net/gh/yilanboy/preview@bf95a2d8850db1add91612a492983b87b7bf463b/fonts';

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

        return FileLock::run($targetPath.'.lock', static function () use ($font, $targetPath): string {
            clearstatcache(true, $targetPath);

            if (is_file($targetPath)) {
                return $targetPath;
            }

            return FontDownloader::download($font, self::getBaseUrl(), $targetPath);
        });
    }

    public static function download(Font $font): string
    {
        $dir = self::getStoragePath();
        self::ensureDirectory($dir);

        $targetPath = $dir.'/'.$font->value;

        return FileLock::run(
            $targetPath.'.lock',
            static fn (): string => FontDownloader::download($font, self::getBaseUrl(), $targetPath),
        );
    }

    public static function downloadAll(): void
    {
        $dir = self::getStoragePath();
        self::ensureDirectory($dir);

        FontDownloader::downloadMany(Font::cases(), self::getBaseUrl(), $dir);
    }

    public static function reset(): void
    {
        self::$storagePath = null;
        self::$baseUrl = null;
    }

    private static function ensureDirectory(string $dir): void
    {
        set_error_handler(static fn (): bool => true);

        try {
            $dirReady = is_dir($dir) || mkdir($dir, 0o777, true) || is_dir($dir);
        } finally {
            restore_error_handler();
        }

        if (! $dirReady) {
            throw new RenderFailure("Failed to create font directory: {$dir}");
        }
    }
}
