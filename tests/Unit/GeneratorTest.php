<?php

declare(strict_types=1);

use Yilanboy\Preview\Canvas\Background;
use Yilanboy\Preview\Canvas\Enums\Margin;
use Yilanboy\Preview\Canvas\Enums\Size;
use Yilanboy\Preview\Exceptions\InvalidInput;
use Yilanboy\Preview\Exceptions\PreviewException;
use Yilanboy\Preview\Exceptions\RenderFailure;
use Yilanboy\Preview\Generator;

it('applies a size preset', function () {
    $generator = new Generator()->size(Size::Square);

    $reflection = new ReflectionClass($generator);
    $width = $reflection->getProperty('width')->getValue($generator);
    $height = $reflection->getProperty('height')->getValue($generator);

    expect($width)->toBe(1080)->and($height)->toBe(1080);
});

it('applies custom dimensions', function () {
    $generator = new Generator()->dimensions(width: 800, height: 400);

    $reflection = new ReflectionClass($generator);
    $width = $reflection->getProperty('width')->getValue($generator);
    $height = $reflection->getProperty('height')->getValue($generator);

    expect($width)->toBe(800)->and($height)->toBe(400);
});

it('rejects dimensions below 1', function (int $width, int $height) {
    new Generator()->dimensions($width, $height);
})->with([
    'zero width' => [0, 400],
    'negative height' => [800, -1],
])->throws(InvalidInput::class, 'Width and height must be at least 1');

it('defaults to a medium margin', function () {
    $generator = new Generator;

    $margin = new ReflectionClass($generator)
        ->getProperty('margin')
        ->getValue($generator);

    expect($margin)->toBe(Margin::Medium);
});

it('applies a margin preset', function () {
    $generator = new Generator()->margin(Margin::Large);

    $margin = new ReflectionClass($generator)
        ->getProperty('margin')
        ->getValue($generator);

    expect($margin)->toBe(Margin::Large);
});

it('applies output quality', function () {
    $generator = new Generator()->quality(85);

    $quality = new ReflectionClass($generator)
        ->getProperty('quality')
        ->getValue($generator);

    expect($quality)->toBe(85);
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
            ->toBeInstanceOf(PreviewException::class);
    } finally {
        restore_error_handler();
    }
});
