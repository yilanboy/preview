<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Canvas;

use finfo;
use GdImage;
use Yilanboy\Preview\Canvas\Enums\ImageFit;
use Yilanboy\Preview\ColorConverter;
use Yilanboy\Preview\Exceptions\InvalidInput;
use Yilanboy\Preview\Exceptions\RenderFailure;

final class Image implements Background
{
    private ?GdImage $decoded = null;

    public function __construct(
        public readonly string $path,
        public readonly ImageFit $fit = ImageFit::Cover,
        public readonly float $opacity = 1.0,
        public readonly string $tint = '#000000',
    ) {
        if (! ($opacity >= 0.0 && $opacity <= 1.0)) {
            throw new InvalidInput('Opacity must be between 0.0 and 1.0');
        }

        if (! is_file($path) || ! is_readable($path)) {
            throw new InvalidInput("Background image not found: {$path}");
        }

        $mime = new finfo(FILEINFO_MIME_TYPE)->file($path);

        if (! in_array($mime, ['image/png', 'image/jpeg'], true)) {
            throw new InvalidInput("Invalid background image: {$path}");
        }

        if (! ColorConverter::isValidColor($tint)) {
            throw new InvalidInput("Invalid tint color: {$tint}");
        }
    }

    public function draw(GdImage $image, int $width, int $height): void
    {
        // When opacity < 1, the tint shows through the partial transparency.
        if ($this->opacity < 1.0) {
            new Solid($this->tint)->draw($image, $width, $height);
        }

        new ImageRenderer($this->fit, $this->opacity, $this->tint)
            ->draw($image, $this->decoded(), max(1, $width), max(1, $height));
    }

    /**
     * Decode the source image once and cache it, so rendering many canvases
     * from the same background doesn't re-read and re-decode the file.
     */
    private function decoded(): GdImage
    {
        if ($this->decoded !== null) {
            return $this->decoded;
        }

        $contents = file_get_contents($this->path);

        if ($contents === false) {
            throw new RenderFailure("Failed to read background image: {$this->path}");
        }

        $src = imagecreatefromstring($contents);

        if ($src === false) {
            throw new RenderFailure("Failed to decode background image: {$this->path}");
        }

        return $this->decoded = $src;
    }
}
