<?php

declare(strict_types=1);

use Yilanboy\Preview\Canvas\Enums\ImageFit;
use Yilanboy\Preview\Canvas\Image;
use Yilanboy\Preview\Exceptions\InvalidInput;

it('throws when the file does not exist', function () {
    new Image('/this/path/does/not/exist.png');
})->throws(InvalidInput::class, 'Background image not found');

it('throws when the file exists but is not a valid image', function () {
    $fake = tempnam(sys_get_temp_dir(), 'preview_').'.png';
    file_put_contents($fake, 'this is not a png');

    try {
        new Image($fake);
    } finally {
        unlink($fake);
    }
})->throws(InvalidInput::class, 'Invalid background image');

it('defaults to Cover fit', function () {
    $fixture = __DIR__.'/../../Fixtures/images/snapshot.png';
    $bg = new Image($fixture);

    expect($bg->fit)->toBe(ImageFit::Cover);
});

it('stores path and fit', function () {
    $fixture = __DIR__.'/../../Fixtures/images/snapshot.png';
    $bg = new Image($fixture, ImageFit::Tile);

    expect($bg->path)->toBe($fixture)->and($bg->fit)->toBe(ImageFit::Tile);
});

it('defaults opacity to 1.0 and tint to #000000', function () {
    $fixture = __DIR__.'/../../Fixtures/images/snapshot.png';
    $bg = new Image($fixture);

    expect($bg->opacity)->toBe(1.0)->and($bg->tint)->toBe('#000000');
});

it('throws when opacity is below 0', function () {
    $fixture = __DIR__.'/../../Fixtures/images/snapshot.png';
    new Image($fixture, opacity: -0.1);
})->throws(InvalidInput::class, 'Opacity must be between 0.0 and 1.0');

it('throws when opacity is above 1', function () {
    $fixture = __DIR__.'/../../Fixtures/images/snapshot.png';
    new Image($fixture, opacity: 1.5);
})->throws(InvalidInput::class, 'Opacity must be between 0.0 and 1.0');

it('throws when the tint color is invalid', function () {
    $fixture = __DIR__.'/../../Fixtures/images/snapshot.png';
    new Image($fixture, tint: 'not-a-color');
})->throws(InvalidInput::class, 'Invalid color: not-a-color');

it('decodes the source image only once across draws', function () {
    $tmp = tempnam(sys_get_temp_dir(), 'preview_').'.png';
    copy(__DIR__.'/../../Fixtures/images/snapshot.png', $tmp);

    $bg = new Image($tmp);
    $canvas = imagecreatetruecolor(100, 100);
    $bg->draw($canvas, 100, 100);

    // A second draw can only succeed by reusing the cached decode.
    unlink($tmp);

    expect(fn () => $bg->draw($canvas, 100, 100))->not->toThrow(Exception::class);
});

it('preserves tint color in transparent areas across all fit modes when opacity < 1.0', function (ImageFit $fit) {
    $srcPath = createPngWithAlpha(20, 20, 0, 0, 0, 127);

    try {
        $canvas = imagecreatetruecolor(40, 40);

        if ($canvas === false) {
            throw new RuntimeException('Failed to create test canvas');
        }

        new Image($srcPath, fit: $fit, opacity: 0.5, tint: '#ffffff')->draw($canvas, 40, 40);

        expect(samplePixelRgb($canvas, 5, 5))->toBe([255, 255, 255])
            ->and(samplePixelRgb($canvas, 20, 20))->toBe([255, 255, 255]);
    } finally {
        @unlink($srcPath);
    }
})->with(ImageFit::cases());

it('preserves colored tint in transparent areas when opacity < 1.0', function () {
    $srcPath = createPngWithAlpha(20, 20, 0, 0, 0, 127);

    try {
        $canvas = imagecreatetruecolor(40, 40);

        if ($canvas === false) {
            throw new RuntimeException('Failed to create test canvas');
        }

        new Image($srcPath, fit: ImageFit::Cover, opacity: 0.4, tint: '#10b981')->draw($canvas, 40, 40);

        expect(samplePixelRgb($canvas, 20, 20))->toBe([16, 185, 129]);
    } finally {
        @unlink($srcPath);
    }
});

it('blends semi-transparent pixels accurately over tint across all fit modes when opacity < 1.0', function (ImageFit $fit) {
    $srcPath = createPngWithAlpha(20, 20, 255, 0, 0, 64);

    try {
        $canvas = imagecreatetruecolor(40, 40);

        if ($canvas === false) {
            throw new RuntimeException('Failed to create test canvas');
        }

        new Image($srcPath, fit: $fit, opacity: 0.5, tint: '#ffffff')->draw($canvas, 40, 40);

        [$r, $g, $b] = samplePixelRgb($canvas, 20, 20);

        expect($r)->toBe(255)
            ->and($g)->toBeGreaterThanOrEqual(190)->toBeLessThanOrEqual(193)
            ->and($b)->toBeGreaterThanOrEqual(190)->toBeLessThanOrEqual(193);
    } finally {
        @unlink($srcPath);
    }
})->with(ImageFit::cases());

it('blends opaque pixels with tint across all fit modes when opacity < 1.0', function (ImageFit $fit) {
    $srcPath = createPngWithAlpha(20, 20, 255, 0, 0, 0);

    try {
        $canvas = imagecreatetruecolor(40, 40);

        if ($canvas === false) {
            throw new RuntimeException('Failed to create test canvas');
        }

        new Image($srcPath, fit: $fit, opacity: 0.5, tint: '#ffffff')->draw($canvas, 40, 40);

        [$r, $g, $b] = samplePixelRgb($canvas, 20, 20);

        expect($r)->toBe(255)
            ->and($g)->toBeGreaterThanOrEqual(127)->toBeLessThanOrEqual(128)
            ->and($b)->toBeGreaterThanOrEqual(127)->toBeLessThanOrEqual(128);
    } finally {
        @unlink($srcPath);
    }
})->with(ImageFit::cases());

/**
 * @param  int<1, max>  $width
 * @param  int<1, max>  $height
 * @param  int<0, 255>  $red
 * @param  int<0, 255>  $green
 * @param  int<0, 255>  $blue
 * @param  int<0, 127>  $alpha
 */
function createPngWithAlpha(int $width, int $height, int $red, int $green, int $blue, int $alpha): string
{
    $image = imagecreatetruecolor($width, $height);

    if ($image === false) {
        throw new RuntimeException('Failed to create fixture image');
    }

    imagealphablending($image, false);
    imagesavealpha($image, true);

    $color = imagecolorallocatealpha($image, $red, $green, $blue, $alpha);

    if ($color === false) {
        throw new RuntimeException('Failed to allocate RGBA color');
    }

    imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $color);

    $path = sys_get_temp_dir().'/preview_'.bin2hex(random_bytes(4)).'.png';

    if (! imagepng($image, $path)) {
        throw new RuntimeException('Failed to write fixture PNG');
    }

    return $path;
}

/**
 * @return array{int, int, int}
 */
function samplePixelRgb(GdImage $image, int $x, int $y): array
{
    $rgb = imagecolorat($image, $x, $y);

    if ($rgb === false) {
        throw new RuntimeException('Failed to read pixel color');
    }

    return [
        ($rgb >> 16) & 0xFF,
        ($rgb >> 8) & 0xFF,
        $rgb & 0xFF,
    ];
}
