<?php

declare(strict_types=1);

use Yilanboy\Preview\Canvas\Background;
use Yilanboy\Preview\Canvas\Enums\Format;
use Yilanboy\Preview\Canvas\Enums\GradientDirection;
use Yilanboy\Preview\Canvas\Enums\Margin;
use Yilanboy\Preview\Canvas\Enums\Size;
use Yilanboy\Preview\Canvas\Gradient;
use Yilanboy\Preview\Canvas\Solid;
use Yilanboy\Preview\Exceptions\InvalidInput;
use Yilanboy\Preview\Exceptions\PreviewException;
use Yilanboy\Preview\Exceptions\RenderFailure;
use Yilanboy\Preview\Generator;
use Yilanboy\Preview\Text\Enums\Alignment;
use Yilanboy\Preview\Text\Enums\Position;
use Yilanboy\Preview\Text\TextBlock;

it('applies a size preset', function () {
    $bytes = new Generator()
        ->size(Size::Square)
        ->bytes();
    $info = getimagesizefromstring($bytes);

    expect($info)->toBeArray();

    if ($info === false) {
        throw new RuntimeException('Failed to inspect generated image');
    }

    expect($info[0])->toBe(1080)->and($info[1])->toBe(1080);
});

it('applies custom dimensions', function () {
    $bytes = new Generator()
        ->dimensions(width: 800, height: 400)
        ->bytes();
    $info = getimagesizefromstring($bytes);

    expect($info)->toBeArray();

    if ($info === false) {
        throw new RuntimeException('Failed to inspect generated image');
    }

    expect($info[0])->toBe(800)->and($info[1])->toBe(400);
});

it('rejects dimensions below 1', function (int $width, int $height) {
    new Generator()->dimensions($width, $height);
})->with([
    'zero width' => [0, 400],
    'negative height' => [800, -1],
])->throws(InvalidInput::class, 'Width and height must be at least 1');

it('defaults to a medium margin', function () {
    $block = new TextBlock(
        text: 'H',
        color: '#ffffff',
        font: __DIR__.'/../Fixtures/fonts/inter-regular.ttf',
        alignment: Alignment::Left,
        position: Position::Top,
    );

    $defaultBytes = new Generator()
        ->dimensions(300, 200)
        ->background(new Solid('#000000'))
        ->title($block)
        ->bytes();

    $mediumBytes = new Generator()
        ->dimensions(300, 200)
        ->margin(Margin::Medium)
        ->background(new Solid('#000000'))
        ->title($block)
        ->bytes();

    $defaultX = firstNonBlackPixelX($defaultBytes);

    expect($defaultX)
        ->toBe(firstNonBlackPixelX($mediumBytes))
        ->and($defaultX)
        ->toBeGreaterThanOrEqual(Margin::Medium->value);
});

it('applies a margin preset', function () {
    $block = new TextBlock(
        text: 'H',
        color: '#ffffff',
        font: __DIR__.'/../Fixtures/fonts/inter-regular.ttf',
        alignment: Alignment::Left,
        position: Position::Top,
    );

    $mediumBytes = new Generator()
        ->dimensions(300, 200)
        ->margin(Margin::Medium)
        ->background(new Solid('#000000'))
        ->title($block)
        ->bytes();

    $largeBytes = new Generator()
        ->dimensions(300, 200)
        ->margin(Margin::Large)
        ->background(new Solid('#000000'))
        ->title($block)
        ->bytes();

    expect(firstNonBlackPixelX($largeBytes) - firstNonBlackPixelX($mediumBytes))
        ->toBe(Margin::Large->value - Margin::Medium->value);
});

it('applies output quality', function () {
    $lowQuality = new Generator()
        ->dimensions(200, 200)
        ->format(Format::JPEG)
        ->quality(10)
        ->background(new Gradient('#ef4444', '#1d4ed8', GradientDirection::Diagonal))
        ->bytes();

    $highQuality = new Generator()
        ->dimensions(200, 200)
        ->format(Format::JPEG)
        ->quality(95)
        ->background(new Gradient('#ef4444', '#1d4ed8', GradientDirection::Diagonal))
        ->bytes();

    expect($lowQuality)
        ->not->toBeEmpty()->and($highQuality)
        ->not->toBeEmpty()->and(strlen($highQuality))->toBeGreaterThan(strlen($lowQuality));
});

it('rejects output quality outside 0 and 100', function (int $quality) {
    new Generator()->quality($quality);
})->with([
    'below minimum' => [-1],
    'above maximum' => [101],
])->throws(InvalidInput::class, 'Quality must be between 0 and 100');

it('does not leak an output buffer when rendering fails in bytes', function () {
    $levelBefore = ob_get_level();

    $generator = new Generator(
        background: new class implements Background
        {
            public function draw(GdImage $image, int $width, int $height): void
            {
                throw new RenderFailure('Background failure');
            }
        },
    );

    expect($generator->bytes(...))
        ->toThrow(RenderFailure::class, 'Background failure')
        ->and(ob_get_level())
        ->toBe($levelBefore);
});

it('throws RenderFailure instead of leaking PHP warnings when save path is invalid', function () {
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    try {
        $caught = null;

        try {
            new Generator()
                ->dimensions(40, 40)
                ->save('/nonexistent_dir_preview_test/out.png');
        } catch (Throwable $e) {
            $caught = $e;
        }

        expect($caught)
            ->toBeInstanceOf(RenderFailure::class)
            ->toBeInstanceOf(PreviewException::class)
            ->and($caught?->getMessage())
            ->toContain('Failed to write image in PNG format')
            ->toContain('Failed to open stream');
    } finally {
        restore_error_handler();
    }
});

function firstNonBlackPixelX(string $pngBytes): int
{
    $image = imagecreatefromstring($pngBytes);

    if ($image === false) {
        throw new RuntimeException('Failed to decode PNG image');
    }

    $width = imagesx($image);
    $height = imagesy($image);

    for ($x = 0; $x < $width; $x++) {
        for ($y = 0; $y < $height; $y++) {
            $rgb = imagecolorat($image, $x, $y);

            if ($rgb === false) {
                throw new RuntimeException('Failed to read pixel color');
            }

            if (($rgb & 0xFF_FFFF) !== 0) {
                return $x;
            }
        }
    }

    throw new RuntimeException('Expected at least one non-black pixel');
}
