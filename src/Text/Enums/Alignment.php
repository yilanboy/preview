<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Text\Enums;

enum Alignment
{
    case Left;
    case Center;
    case Right;

    public function offsetX(int $containerWidth, int $margin, int $textWidth): int
    {
        return match ($this) {
            self::Left => $margin,
            self::Center => intval(($containerWidth - $textWidth) / 2),
            self::Right => $containerWidth - $textWidth - $margin,
        };
    }
}
