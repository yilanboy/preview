<?php

declare(strict_types=1);

namespace Yilanboy\Preview;

use Yilanboy\Preview\Exceptions\InvalidInput;

final class ColorConverter
{
    /**
     * Supported color names mapped to their hex codes.
     *
     * @var array<string, string>
     */
    private const array NAMES = [
        'red' => '#ff0000',
        'green' => '#00ff00',
        'blue' => '#0000ff',
        'yellow' => '#ffff00',
        'orange' => '#ffa500',
        'white' => '#ffffff',
        'black' => '#000000',
    ];

    /**
     * Check the string is a color hex format
     */
    public static function isValidHex(string $hex): bool
    {
        return preg_match('/^#[a-f0-9]{6}\z/i', $hex) === 1;
    }

    /**
     * Check the string is a supported color: either a known color name
     * (e.g. white, black) or a valid hex code.
     */
    public static function isValidColor(string $color): bool
    {
        return self::isValidHex($color) || array_key_exists(strtolower($color), self::NAMES);
    }

    /**
     * Convert color hex code to RGB
     *
     * @return array{0: int<0, 255>, 1: int<0, 255>, 2: int<0, 255>}
     */
    public static function hexToRgb(string $hex): array
    {
        if (! self::isValidHex($hex)) {
            throw new InvalidInput('Invalid hex color');
        }

        return [
            self::parseChannel($hex, 1),
            self::parseChannel($hex, 3),
            self::parseChannel($hex, 5),
        ];
    }

    /**
     * @return int<0, 255>
     */
    private static function parseChannel(string $hex, int $offset): int
    {
        return max(0, min(255, (int) hexdec(substr($hex, $offset, 2))));
    }

    /**
     * Convert color name to hex code
     */
    public static function nameToHex(string $word): string
    {
        return self::NAMES[strtolower($word)] ?? throw new InvalidInput('Invalid color name');
    }

    /**
     * Normalize a hex code or color name to a hex code.
     */
    public static function toHex(string $color): string
    {
        return self::isValidHex($color) ? $color : self::nameToHex($color);
    }

    /**
     * Convert a hex code or known color name to RGB channels.
     *
     * @return array{0: int<0, 255>, 1: int<0, 255>, 2: int<0, 255>}
     */
    public static function toRgb(string $color): array
    {
        if (! self::isValidColor($color)) {
            throw new InvalidInput("Invalid color: {$color}");
        }

        return self::hexToRgb(self::toHex($color));
    }
}
