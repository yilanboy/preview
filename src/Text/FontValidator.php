<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Text;

final readonly class FontValidator
{
    private const string VALID_TTF_HEADER = "\x00\x01\x00\x00";

    public static function isValidFont(string $filePath): bool
    {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            return false;
        }

        $header = file_get_contents($filePath, length: 4);
        if (! in_array($header, [self::VALID_TTF_HEADER, 'OTTO', 'true'], true)) {
            return false;
        }

        set_error_handler(static fn (): bool => true);
        try {
            return imagettfbbox(12, 0, $filePath, 'A') !== false;
        } finally {
            restore_error_handler();
        }
    }
}
