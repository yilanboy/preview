<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Text;

use GdImage;
use Yilanboy\Preview\ColorConverter;
use Yilanboy\Preview\Exceptions\RenderFailure;
use Yilanboy\Preview\Text\Data\PositionedLine;

final readonly class Writer
{
    /**
     * Draw a single placed line onto the canvas at its resolved baseline.
     */
    public function stamp(GdImage $image, PositionedLine $line): void
    {
        $result = imagettftext(
            image: $image,
            size: $line->block->fontSizePixels(),
            angle: 0,
            x: $line->x,
            y: $line->y,
            color: $this->allocateColor($image, ColorConverter::toHex($line->block->color)),
            font_filename: $line->fontPath,
            text: $line->text,
        );

        if ($result === false) {
            throw new RenderFailure('Failed to render text onto the image');
        }
    }

    public function allocateColor(GdImage $image, string $hex): int
    {
        $color = imagecolorallocate($image, ...ColorConverter::hexToRgb($hex));

        if ($color === false) {
            throw new RenderFailure('Failed to allocate color');
        }

        return $color;
    }
}
