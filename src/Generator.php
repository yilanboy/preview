<?php

declare(strict_types=1);

namespace Yilanboy\Preview;

use GdImage;
use Throwable;
use Yilanboy\Preview\Canvas\Background;
use Yilanboy\Preview\Canvas\Enums\Format;
use Yilanboy\Preview\Canvas\Enums\Margin;
use Yilanboy\Preview\Canvas\Enums\Size;
use Yilanboy\Preview\Canvas\Solid;
use Yilanboy\Preview\Exceptions\InvalidInput;
use Yilanboy\Preview\Exceptions\RenderFailure;
use Yilanboy\Preview\Text\TextBlock;
use Yilanboy\Preview\Text\TextLayout;
use Yilanboy\Preview\Text\Writer;

final class Generator
{
    /** @var positive-int */
    private int $width;

    /** @var positive-int */
    private int $height;

    private Margin $margin = Margin::Medium;

    private ?TextBlock $title = null;

    private ?TextBlock $description = null;

    private Format $format = Format::PNG;

    /** @var int<0, 100>|null */
    private ?int $quality = null;

    public function __construct(
        private Background $background = new Solid(color: '#f9fafb'),
        private readonly TextLayout $layout = new TextLayout,
        private readonly Writer $writer = new Writer,
    ) {
        $this->size(Size::OpenGraph);
    }

    public function size(Size $size): self
    {
        return $this->dimensions($size->width(), $size->height());
    }

    public function dimensions(int $width, int $height): self
    {
        if ($width < 1 || $height < 1) {
            throw new InvalidInput('Width and height must be at least 1');
        }

        $this->width = $width;
        $this->height = $height;

        return $this;
    }

    public function background(Background $background): self
    {
        $this->background = $background;

        return $this;
    }

    public function margin(Margin $margin): self
    {
        $this->margin = $margin;

        return $this;
    }

    public function format(Format $format): self
    {
        $this->format = $format;

        return $this;
    }

    public function quality(?int $quality): self
    {
        if ($quality !== null && ($quality < 0 || $quality > 100)) {
            throw new InvalidInput('Quality must be between 0 and 100');
        }

        $this->quality = $quality;

        return $this;
    }

    public function title(TextBlock $block): self
    {
        $this->title = $block;

        return $this;
    }

    public function description(TextBlock $block): self
    {
        $this->description = $block;

        return $this;
    }

    public function output(): void
    {
        $image = $this->render();
        header('Content-Type: '.$this->format->mimeType());

        if (! $this->encode($image)) {
            throw new RenderFailure("Failed to write image in {$this->format->name} format");
        }
    }

    public function save(string $path): void
    {
        $image = $this->render();

        if (! $this->encode($image, $path)) {
            throw new RenderFailure("Failed to write image in {$this->format->name} format");
        }
    }

    public function bytes(): string
    {
        $image = $this->render();

        ob_start();

        try {
            if (! $this->encode($image)) {
                throw new RenderFailure('Failed to encode image');
            }

            $imageData = ob_get_clean();
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        if ($imageData === false) {
            throw new RenderFailure('Failed to encode image');
        }

        return $imageData;
    }

    private function render(): GdImage
    {
        $image = imagecreatetruecolor($this->width, $this->height);

        if ($image === false) {
            throw new RenderFailure('Failed to create image canvas');
        }

        $this->background->draw($image, $this->width, $this->height);

        // remove empty text blocks
        $blocks = array_filter([$this->title, $this->description]);

        $lines = $this->layout->place($this->width, $this->height, $this->margin->value, $blocks);

        foreach ($lines as $line) {
            $this->writer->stamp($image, $line);
        }

        return $image;
    }

    private function encode(GdImage $image, ?string $path = null): bool
    {
        set_error_handler(static fn (): bool => true);

        try {
            return match ($this->format) {
                Format::PNG => imagepng($image, $path),
                Format::JPEG => imagejpeg($image, $path, $this->quality ?? -1),
                Format::WEBP => imagewebp($image, $path, $this->quality ?? -1),
            };
        } finally {
            restore_error_handler();
        }
    }
}
