<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Canvas;

use GdImage;
use Yilanboy\Preview\Canvas\Enums\ImageFit;
use Yilanboy\Preview\Exceptions\RenderFailure;

/**
 * @internal
 */
final readonly class ImageRenderer
{
    public function __construct(
        private ImageFit $fit,
        private float $opacity,
        private string $tint,
    ) {}

    /**
     * @param  int<1, max>  $dstWidth
     * @param  int<1, max>  $dstHeight
     */
    public function draw(GdImage $dst, GdImage $src, int $dstWidth, int $dstHeight): void
    {
        if ($this->fit === ImageFit::Tile) {
            $this->tile($dst, $src, $dstWidth, $dstHeight);

            return;
        }

        $this->blendResized($dst, $src, $dstWidth, $dstHeight);
    }

    /**
     * @param  int<1, max>  $dstWidth
     * @param  int<1, max>  $dstHeight
     */
    private function tile(GdImage $dst, GdImage $src, int $dstWidth, int $dstHeight): void
    {
        $pct = (int) round($this->opacity * 100);
        $tile = $src;

        if ($pct < 100) {
            $srcWidth = max(1, imagesx($src));
            $srcHeight = max(1, imagesy($src));

            $flat = $this->createTintedBuffer($srcWidth, $srcHeight);
            imagecopy($flat, $src, 0, 0, 0, 0, $srcWidth, $srcHeight);

            $tile = $this->createTintedBuffer($srcWidth, $srcHeight);
            imagecopymerge($tile, $flat, 0, 0, 0, 0, $srcWidth, $srcHeight, $pct);
        }

        imagesettile($dst, $tile);
        imagefilledrectangle($dst, 0, 0, $dstWidth - 1, $dstHeight - 1, IMG_COLOR_TILED);
    }

    /**
     * @param  int<1, max>  $dstWidth
     * @param  int<1, max>  $dstHeight
     */
    private function blendResized(GdImage $dst, GdImage $src, int $dstWidth, int $dstHeight): void
    {
        [$srcX, $srcY, $srcW, $srcH, $dstX, $dstY, $dstW, $dstH] = $this->fitRegion(
            $dstWidth,
            $dstHeight,
            max(1, imagesx($src)),
            max(1, imagesy($src)),
        );
        $pct = (int) round($this->opacity * 100);

        if ($pct === 100) {
            imagecopyresampled($dst, $src, $dstX, $dstY, $srcX, $srcY, $dstW, $dstH, $srcW, $srcH);

            return;
        }

        $resized = $this->createTintedBuffer($dstW, $dstH);

        imagecopyresampled($resized, $src, 0, 0, $srcX, $srcY, $dstW, $dstH, $srcW, $srcH);
        imagecopymerge($dst, $resized, $dstX, $dstY, 0, 0, $dstW, $dstH, $pct);
    }

    /**
     * @param  int<1, max>  $dstWidth
     * @param  int<1, max>  $dstHeight
     * @param  int<1, max>  $srcWidth
     * @param  int<1, max>  $srcHeight
     * @return array{int, int, int<1, max>, int<1, max>, int, int, int<1, max>, int<1, max>}
     */
    private function fitRegion(int $dstWidth, int $dstHeight, int $srcWidth, int $srcHeight): array
    {
        return match ($this->fit) {
            ImageFit::Stretch => [0, 0, $srcWidth, $srcHeight, 0, 0, $dstWidth, $dstHeight],
            ImageFit::Cover => $this->coverRegion($dstWidth, $dstHeight, $srcWidth, $srcHeight),
            default => $this->containRegion($dstWidth, $dstHeight, $srcWidth, $srcHeight),
        };
    }

    /**
     * @param  int<1, max>  $dstWidth
     * @param  int<1, max>  $dstHeight
     * @param  int<1, max>  $srcWidth
     * @param  int<1, max>  $srcHeight
     * @return array{int, int, int<1, max>, int<1, max>, int, int, int<1, max>, int<1, max>}
     */
    private function coverRegion(int $dstWidth, int $dstHeight, int $srcWidth, int $srcHeight): array
    {
        $scale = max($dstWidth / $srcWidth, $dstHeight / $srcHeight);
        $cropW = max(1, min($srcWidth, (int) round($dstWidth / $scale)));
        $cropH = max(1, min($srcHeight, (int) round($dstHeight / $scale)));

        return [
            intdiv($srcWidth - $cropW, 2),
            intdiv($srcHeight - $cropH, 2),
            $cropW,
            $cropH,
            0,
            0,
            $dstWidth,
            $dstHeight,
        ];
    }

    /**
     * @param  int<1, max>  $dstWidth
     * @param  int<1, max>  $dstHeight
     * @param  int<1, max>  $srcWidth
     * @param  int<1, max>  $srcHeight
     * @return array{int, int, int<1, max>, int<1, max>, int, int, int<1, max>, int<1, max>}
     */
    private function containRegion(int $dstWidth, int $dstHeight, int $srcWidth, int $srcHeight): array
    {
        $scale = min($dstWidth / $srcWidth, $dstHeight / $srcHeight);
        $newWidth = max(1, (int) round($srcWidth * $scale));
        $newHeight = max(1, (int) round($srcHeight * $scale));

        return [
            0,
            0,
            $srcWidth,
            $srcHeight,
            intdiv($dstWidth - $newWidth, 2),
            intdiv($dstHeight - $newHeight, 2),
            $newWidth,
            $newHeight,
        ];
    }

    /**
     * @param  int<1, max>  $width
     * @param  int<1, max>  $height
     */
    private function createTintedBuffer(int $width, int $height): GdImage
    {
        $buffer = imagecreatetruecolor($width, $height);

        if ($buffer === false) {
            throw new RenderFailure('Failed to allocate intermediate image buffer');
        }

        new Solid($this->tint)->draw($buffer, $width, $height);

        return $buffer;
    }
}
