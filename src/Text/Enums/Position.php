<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Text\Enums;

enum Position
{
    case Top;
    case Center;
    case Bottom;

    public function offsetY(int $containerHeight, int $margin, int $contentHeight): int
    {
        return match ($this) {
            self::Top => $margin,
            self::Center => intval(($containerHeight - $contentHeight) / 2),
            self::Bottom => $containerHeight - $margin - $contentHeight,
        };
    }
}
