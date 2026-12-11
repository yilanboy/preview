<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Canvas\Enums;

enum Format
{
    case PNG;
    case JPEG;
    case WEBP;

    public function mimeType(): string
    {
        return match ($this) {
            self::PNG => 'image/png',
            self::JPEG => 'image/jpeg',
            self::WEBP => 'image/webp',
        };
    }
}
