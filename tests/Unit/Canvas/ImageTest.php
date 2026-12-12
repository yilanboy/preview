<?php

declare(strict_types=1);

use Random\Engine\Mt19937;
use Random\Randomizer;
use Yilanboy\Preview\Canvas\Enums\ImageFit;
use Yilanboy\Preview\Canvas\Image;
use Yilanboy\Preview\Exceptions\InvalidInput;

it('throws when the file does not exist', function () {
    new Image('/this/path/does/not/exist.png');
})->throws(InvalidInput::class, 'Background image not found');

it('throws when the file exists but is not a valid image', function () {
    $fake = tempPath();
    file_put_contents($fake, 'this is not a png');

    try {
        new Image($fake);
    } finally {
        if (is_file($fake)) {
            unlink($fake);
        }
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
})->throws(InvalidInput::class, 'Invalid tint color: not-a-color');

it('decodes the source image only once across draws', function () {
    $tmp = tempPath();
    copy(__DIR__.'/../../Fixtures/images/snapshot.png', $tmp);

    try {
        $bg = new Image($tmp);
        $canvas = imagecreatetruecolor(100, 100);

        if ($canvas === false) {
            throw new RuntimeException('Failed to create test canvas');
        }

        $bg->draw($canvas, 100, 100);

        // A second draw can only succeed by reusing the cached decode.
        unlink($tmp);

        expect(fn () => $bg->draw($canvas, 100, 100))->not->toThrow(Exception::class);
    } finally {
        if (is_file($tmp)) {
            unlink($tmp);
        }
    }
});

it('preserves tint color in transparent areas across all fit modes when opacity < 1.0', function (ImageFit $fit) {
    $srcPath = createPngWithAlpha(20, 20, 0, 0, 0, 127);

    try {
        $canvas = imagecreatetruecolor(40, 40);

        if ($canvas === false) {
            throw new RuntimeException('Failed to create test canvas');
        }

        new Image($srcPath, fit: $fit, opacity: 0.5, tint: '#ffffff')->draw($canvas, 40, 40);

        expect(samplePixelRgb($canvas, 5, 5))
            ->toBe([255, 255, 255])
            ->and(samplePixelRgb($canvas, 20, 20))
            ->toBe([255, 255, 255]);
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

it('blends semi-transparent pixels accurately over tint across all fit modes when opacity < 1.0', function (
    ImageFit $fit,
) {
    $srcPath = createPngWithAlpha(20, 20, 255, 0, 0, 64);

    try {
        $canvas = imagecreatetruecolor(40, 40);

        if ($canvas === false) {
            throw new RuntimeException('Failed to create test canvas');
        }

        new Image($srcPath, fit: $fit, opacity: 0.5, tint: '#ffffff')->draw($canvas, 40, 40);

        [$r, $g, $b] = samplePixelRgb($canvas, 20, 20);

        expect($r)
            ->toBe(255)
            ->and($g)
            ->toBeGreaterThanOrEqual(190)
            ->toBeLessThanOrEqual(193)
            ->and($b)
            ->toBeGreaterThanOrEqual(190)
            ->toBeLessThanOrEqual(193);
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

        expect($r)
            ->toBe(255)
            ->and($g)
            ->toBeGreaterThanOrEqual(127)
            ->toBeLessThanOrEqual(128)
            ->and($b)
            ->toBeGreaterThanOrEqual(127)
            ->toBeLessThanOrEqual(128);
    } finally {
        @unlink($srcPath);
    }
})->with(ImageFit::cases());

it('rejects non-finite opacity values such as NAN and INF', function (float $opacity) {
    $fixture = __DIR__.'/../../Fixtures/images/snapshot.png';
    new Image($fixture, opacity: $opacity);
})->with([
    'NAN' => [NAN],
    'INF' => [INF],
    '-INF' => [-INF],
])->throws(InvalidInput::class, 'Opacity must be between 0.0 and 1.0');

it('renders extreme aspect ratio images consistently with Contain at full and partial opacity', function () {
    $srcPath = createPngWithAlpha(500, 1, 255, 0, 0, 0);

    try {
        $opaqueCanvas = imagecreatetruecolor(100, 100);
        $partialCanvas = imagecreatetruecolor(100, 100);

        if ($opaqueCanvas === false || $partialCanvas === false) {
            throw new RuntimeException('Failed to create test canvas');
        }

        new Image($srcPath, fit: ImageFit::Contain, opacity: 1.0, tint: '#000000')->draw($opaqueCanvas, 100, 100);
        new Image($srcPath, fit: ImageFit::Contain, opacity: 0.5, tint: '#ffffff')->draw($partialCanvas, 100, 100);

        expect(samplePixelRgb($opaqueCanvas, 50, 49))
            ->toBe([255, 0, 0])
            ->and(samplePixelRgb($opaqueCanvas, 50, 0))
            ->toBe([0, 0, 0]);

        [$r, $g, $b] = samplePixelRgb($partialCanvas, 50, 49);

        expect($r)
            ->toBe(255)
            ->and($g)
            ->toBeGreaterThanOrEqual(127)
            ->toBeLessThanOrEqual(128)
            ->and($b)
            ->toBeGreaterThanOrEqual(127)
            ->toBeLessThanOrEqual(128)
            ->and(samplePixelRgb($partialCanvas, 50, 0))
            ->toBe([255, 255, 255]);
    } finally {
        @unlink($srcPath);
    }
});

it('crops the centered visible source band in Cover mode without oversized buffers', function () {
    $image = imagecreatetruecolor(20, 200);

    if ($image === false) {
        throw new RuntimeException('Failed to create fixture image');
    }

    $red = imagecolorallocate($image, 255, 0, 0);
    $green = imagecolorallocate($image, 0, 255, 0);
    $blue = imagecolorallocate($image, 0, 0, 255);

    if ($red === false || $green === false || $blue === false) {
        throw new RuntimeException('Failed to allocate colors');
    }

    imagefilledrectangle($image, 0, 0, 19, 89, $red);
    imagefilledrectangle($image, 0, 90, 19, 109, $green);
    imagefilledrectangle($image, 0, 110, 19, 199, $blue);

    $srcPath = sys_get_temp_dir().'/preview_'.bin2hex(random_bytes(4)).'.png';

    if (! imagepng($image, $srcPath)) {
        throw new RuntimeException('Failed to write fixture PNG');
    }

    try {
        $canvas = imagecreatetruecolor(40, 40);

        if ($canvas === false) {
            throw new RuntimeException('Failed to create test canvas');
        }

        new Image($srcPath, fit: ImageFit::Cover, opacity: 0.5, tint: '#ffffff')->draw($canvas, 40, 40);

        foreach ([[5, 5], [20, 20], [35, 35]] as [$x, $y]) {
            [$r, $g, $b] = samplePixelRgb($canvas, $x, $y);

            expect($r)
                ->toBeGreaterThanOrEqual(127)
                ->toBeLessThanOrEqual(128)
                ->and($g)
                ->toBe(255)
                ->and($b)
                ->toBeGreaterThanOrEqual(127)
                ->toBeLessThanOrEqual(128);
        }
    } finally {
        @unlink($srcPath);
    }
});

it('preserves tile alignment and transparency at both partial and full opacity', function () {
    $image = imagecreatetruecolor(10, 10);

    if ($image === false) {
        throw new RuntimeException('Failed to create fixture image');
    }

    imagealphablending($image, false);
    imagesavealpha($image, true);

    $red = imagecolorallocatealpha($image, 255, 0, 0, 0);
    $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);

    if ($red === false || $transparent === false) {
        throw new RuntimeException('Failed to allocate RGBA colors');
    }

    imagefilledrectangle($image, 0, 0, 4, 9, $red);
    imagefilledrectangle($image, 5, 0, 9, 9, $transparent);

    $srcPath = sys_get_temp_dir().'/preview_'.bin2hex(random_bytes(4)).'.png';

    if (! imagepng($image, $srcPath)) {
        throw new RuntimeException('Failed to write fixture PNG');
    }

    try {
        $partialCanvas = imagecreatetruecolor(35, 25);
        $opaqueCanvas = imagecreatetruecolor(35, 25);

        if ($partialCanvas === false || $opaqueCanvas === false) {
            throw new RuntimeException('Failed to create test canvas');
        }

        new Image($srcPath, fit: ImageFit::Tile, opacity: 0.5, tint: '#ffffff')->draw($partialCanvas, 35, 25);

        foreach ([[2, 2], [12, 12], [22, 22], [32, 2]] as [$x, $y]) {
            [$r, $g, $b] = samplePixelRgb($partialCanvas, $x, $y);

            expect($r)
                ->toBe(255)
                ->and($g)
                ->toBeGreaterThanOrEqual(127)
                ->toBeLessThanOrEqual(128)
                ->and($b)
                ->toBeGreaterThanOrEqual(127)
                ->toBeLessThanOrEqual(128);
        }

        foreach ([[7, 2], [17, 12], [27, 22]] as [$x, $y]) {
            expect(samplePixelRgb($partialCanvas, $x, $y))->toBe([255, 255, 255]);
        }

        $blue = imagecolorallocate($opaqueCanvas, 0, 0, 255);

        if ($blue === false) {
            throw new RuntimeException('Failed to allocate blue');
        }

        imagefill($opaqueCanvas, 0, 0, $blue);
        new Image($srcPath, fit: ImageFit::Tile, opacity: 1.0)->draw($opaqueCanvas, 35, 25);

        expect(samplePixelRgb($opaqueCanvas, 2, 2))
            ->toBe([255, 0, 0])
            ->and(samplePixelRgb($opaqueCanvas, 12, 12))
            ->toBe([255, 0, 0])
            ->and(samplePixelRgb($opaqueCanvas, 7, 2))
            ->toBe([0, 0, 255])
            ->and(samplePixelRgb($opaqueCanvas, 17, 12))
            ->toBe([0, 0, 255]);
    } finally {
        @unlink($srcPath);
    }
});

it('satisfies the alpha x opacity compositing law across randomized inputs', function () {
    $rng = new Randomizer(new Mt19937(42));
    $fits = ImageFit::cases();

    for ($trial = 0; $trial < 32; $trial++) {
        $fit = $fits[$rng->getInt(0, count($fits) - 1)];
        $srcR = $rng->getInt(0, 255);
        $srcG = $rng->getInt(0, 255);
        $srcB = $rng->getInt(0, 255);
        $alpha = $rng->getInt(0, 127);
        $tintR = $rng->getInt(0, 255);
        $tintG = $rng->getInt(0, 255);
        $tintB = $rng->getInt(0, 255);
        $tint = sprintf('#%02x%02x%02x', $tintR, $tintG, $tintB);
        $opacity = $rng->getInt(0, 99) / 100;

        $srcPath = createPngWithAlpha(13, 17, $srcR, $srcG, $srcB, $alpha);

        try {
            $canvas = imagecreatetruecolor(40, 40);

            if ($canvas === false) {
                throw new RuntimeException('Failed to create test canvas');
            }

            new Image($srcPath, fit: $fit, opacity: $opacity, tint: $tint)->draw($canvas, 40, 40);

            $srcAlpha = (127 - $alpha) / 127;
            $p = round($opacity * 100) / 100;
            $eff = $srcAlpha * $p;

            [$actualR, $actualG, $actualB] = samplePixelRgb($canvas, 20, 20);
            $expectedR = (int) round(($eff * $srcR) + ((1.0 - $eff) * $tintR));
            $expectedG = (int) round(($eff * $srcG) + ((1.0 - $eff) * $tintG));
            $expectedB = (int) round(($eff * $srcB) + ((1.0 - $eff) * $tintB));

            expect(abs($actualR - $expectedR))
                ->toBeLessThanOrEqual(3)
                ->and(abs($actualG - $expectedG))
                ->toBeLessThanOrEqual(3)
                ->and(abs($actualB - $expectedB))
                ->toBeLessThanOrEqual(3);
        } finally {
            @unlink($srcPath);
        }
    }
});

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
