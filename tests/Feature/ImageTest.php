<?php

declare(strict_types=1);

use Yilanboy\Preview\Canvas\Enums\Format;
use Yilanboy\Preview\Canvas\Enums\GradientDirection;
use Yilanboy\Preview\Canvas\Enums\ImageFit;
use Yilanboy\Preview\Canvas\Enums\Size;
use Yilanboy\Preview\Canvas\Gradient;
use Yilanboy\Preview\Canvas\Image as ImageBackground;
use Yilanboy\Preview\Canvas\Solid;
use Yilanboy\Preview\Generator;
use Yilanboy\Preview\Text\Enums\Alignment;
use Yilanboy\Preview\Text\Enums\Font;
use Yilanboy\Preview\Text\Enums\LineHeight;
use Yilanboy\Preview\Text\Enums\Position;
use Yilanboy\Preview\Text\TextBlock;

it('can save png image', function () {
    $filename = tempPath();

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new Solid('#10b981'))
            ->description(new TextBlock(text: 'A true master is an eternal student', color: 'white'))
            ->save($filename);

        expect(file_exists($filename))->toBeTrue();
    } finally {
        if (is_file($filename)) {
            unlink($filename);
        }
    }
});

it('matches snapshot', function () {
    $actual = tempPath();
    $fixture = __DIR__.'/../Fixtures/images/snapshot.png';

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new Solid('#10b981'))
            ->title(new TextBlock(text: 'My Blog'))
            ->description(new TextBlock(text: 'A true master is an eternal student', color: 'white'))
            ->save($actual);

        if (getenv('UPDATE_SNAPSHOTS') || ! file_exists($fixture)) {
            copy($actual, $fixture);
        }

        expect(imagesMatch($actual, $fixture))->toBeTrue();
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
});

it('stacks title above description without overlap when they share a position', function (Position $position) {
    $actual = tempPath();

    try {
        // Title near-black (#030712), description white (#ffffff), background green.
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new Solid('#10b981'))
            ->title(new TextBlock(text: 'My Blog', position: $position))
            ->description(new TextBlock(text: 'A true master is an eternal student', color: 'white', position: $position))
            ->save($actual);

        $image = imagecreatefrompng($actual);

        if ($image === false) {
            throw new RuntimeException('Failed to read the generated image');
        }

        $width = imagesx($image);
        $height = imagesy($image);

        // Classify each row by the text color it contains.
        $titleRows = [];
        $descriptionRows = [];
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $rgb = imagecolorat($image, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;

                if ($r < 40 && $g < 40 && $b < 40) {
                    $titleRows[$y] = true;
                } elseif ($r > 220 && $g > 220 && $b > 220) {
                    $descriptionRows[$y] = true;
                }
            }
        }

        if ($titleRows === [] || $descriptionRows === []) {
            throw new RuntimeException('Expected both title and description glyph rows to be present');
        }

        // No row contains both glyph colors, and the title band sits entirely
        // above the description band.
        expect(array_intersect_key($titleRows, $descriptionRows))
            ->toBeEmpty()
            ->and(max(array_keys($titleRows)))
            ->toBeLessThan(min(array_keys($descriptionRows)));
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
})->with([Position::Top, Position::Center, Position::Bottom]);

it('fails snapshot when title color changes', function () {
    $actual = tempPath();
    $fixture = __DIR__.'/../Fixtures/images/snapshot.png';

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new Solid('#10b981'))
            ->title(new TextBlock(text: 'My Blog', color: 'red'))
            ->description(new TextBlock(text: 'A true master is an eternal student', color: 'white'))
            ->save($actual);

        expect(imagesMatch($actual, $fixture))->toBeFalse();
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
});

it('fails snapshot when description color changes', function () {
    $actual = tempPath();
    $fixture = __DIR__.'/../Fixtures/images/snapshot.png';

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new Solid('#10b981'))
            ->title(new TextBlock(text: 'My Blog'))
            ->description(new TextBlock(text: 'A true master is an eternal student', color: 'red'))
            ->save($actual);

        expect(imagesMatch($actual, $fixture))->toBeFalse();
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
});

it('fails snapshot when background color changes', function () {
    $actual = tempPath();
    $fixture = __DIR__.'/../Fixtures/images/snapshot.png';

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new Solid('red'))
            ->title(new TextBlock(text: 'My Blog'))
            ->description(new TextBlock(text: 'A true master is an eternal student', color: 'white'))
            ->save($actual);

        expect(imagesMatch($actual, $fixture))->toBeFalse();
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
});

it('renders with a gradient background', function (GradientDirection $direction) {
    $actual = tempPath();

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new Gradient('#10b981', '#3b82f6', $direction))
            ->title(new TextBlock(text: 'Gradient', color: 'white'))
            ->save($actual);

        expect(file_exists($actual))->toBeTrue()->and(filesize($actual))->toBeGreaterThan(0);
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
})->with(GradientDirection::cases());

it('renders with an image background', function (ImageFit $fit) {
    $actual = tempPath();
    $bg = __DIR__.'/../Fixtures/images/snapshot.png';

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new ImageBackground($bg, $fit))
            ->title(new TextBlock(text: 'Image bg', color: 'white'))
            ->save($actual);

        expect(file_exists($actual))->toBeTrue()->and(filesize($actual))->toBeGreaterThan(0);
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
})->with(ImageFit::cases());

it('renders with a semi-transparent image background', function () {
    $actual = tempPath();
    $bg = __DIR__.'/../Fixtures/images/snapshot.png';

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new ImageBackground($bg, ImageFit::Cover, opacity: 0.3, tint: '#000000'))
            ->title(new TextBlock(text: 'Dimmed', color: 'white'))
            ->save($actual);

        expect(file_exists($actual))->toBeTrue()->and(filesize($actual))->toBeGreaterThan(0);
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
});

it('renders Contain background with letterbox tint margins and blended center pixels', function () {
    $srcPath = createFeatureTestPng(20, 20, static function (GdImage $img): void {
        $red = imagecolorallocate($img, 255, 0, 0);

        if ($red === false) {
            throw new RuntimeException('Failed to allocate color');
        }

        imagefill($img, 0, 0, $red);
    });

    try {
        $bytes = new Generator()
            ->dimensions(80, 40)
            ->background(new ImageBackground($srcPath, ImageFit::Contain, opacity: 0.5, tint: '#ffffff'))
            ->bytes();

        expect(decodePngPixelRgb($bytes, 5, 20))->toBe([255, 255, 255])
            ->and(decodePngPixelRgb($bytes, 75, 20))->toBe([255, 255, 255]);

        [$r, $g, $b] = decodePngPixelRgb($bytes, 40, 20);

        expect($r)->toBe(255)
            ->and($g)->toBeGreaterThanOrEqual(127)->toBeLessThanOrEqual(128)
            ->and($b)->toBeGreaterThanOrEqual(127)->toBeLessThanOrEqual(128);
    } finally {
        if (is_file($srcPath)) {
            unlink($srcPath);
        }
    }
});

it('renders Tile background by repeating the pattern across the canvas', function () {
    $srcPath = createFeatureTestPng(10, 10, static function (GdImage $img): void {
        $red = imagecolorallocate($img, 255, 0, 0);
        $blue = imagecolorallocate($img, 0, 0, 255);

        if ($red === false || $blue === false) {
            throw new RuntimeException('Failed to allocate colors');
        }

        imagefilledrectangle($img, 0, 0, 4, 9, $red);
        imagefilledrectangle($img, 5, 0, 9, 9, $blue);
    });

    try {
        $bytes = new Generator()
            ->dimensions(40, 40)
            ->background(new ImageBackground($srcPath, ImageFit::Tile))
            ->bytes();

        expect(decodePngPixelRgb($bytes, 2, 2))->toBe([255, 0, 0])
            ->and(decodePngPixelRgb($bytes, 22, 22))->toBe([255, 0, 0])
            ->and(decodePngPixelRgb($bytes, 7, 2))->toBe([0, 0, 255])
            ->and(decodePngPixelRgb($bytes, 27, 22))->toBe([0, 0, 255]);
    } finally {
        if (is_file($srcPath)) {
            unlink($srcPath);
        }
    }
});

it('renders Stretch background across the full canvas with opacity and tint', function () {
    $srcPath = createFeatureTestPng(10, 20, static function (GdImage $img): void {
        $red = imagecolorallocate($img, 255, 0, 0);

        if ($red === false) {
            throw new RuntimeException('Failed to allocate color');
        }

        imagefill($img, 0, 0, $red);
    });

    try {
        $bytes = new Generator()
            ->dimensions(40, 40)
            ->background(new ImageBackground($srcPath, ImageFit::Stretch, opacity: 0.5, tint: '#ffffff'))
            ->bytes();

        foreach ([[2, 2], [20, 20], [37, 37]] as [$x, $y]) {
            [$r, $g, $b] = decodePngPixelRgb($bytes, $x, $y);

            expect($r)->toBe(255)
                ->and($g)->toBeGreaterThanOrEqual(127)->toBeLessThanOrEqual(128)
                ->and($b)->toBeGreaterThanOrEqual(127)->toBeLessThanOrEqual(128);
        }
    } finally {
        if (is_file($srcPath)) {
            unlink($srcPath);
        }
    }
});

it('preserves tint color on transparent PNG regions when rendered through Generator with opacity < 1.0', function () {
    $srcPath = createFeatureTestPng(20, 20, static function (GdImage $img): void {
        imagealphablending($img, false);
        imagesavealpha($img, true);

        $red = imagecolorallocatealpha($img, 255, 0, 0, 0);
        $transparent = imagecolorallocatealpha($img, 0, 0, 0, 127);

        if ($red === false || $transparent === false) {
            throw new RuntimeException('Failed to allocate RGBA colors');
        }

        imagefilledrectangle($img, 0, 0, 9, 19, $red);
        imagefilledrectangle($img, 10, 0, 19, 19, $transparent);
    });

    try {
        $bytes = new Generator()
            ->dimensions(40, 40)
            ->background(new ImageBackground($srcPath, ImageFit::Stretch, opacity: 0.5, tint: '#ffffff'))
            ->bytes();

        [$r, $g, $b] = decodePngPixelRgb($bytes, 10, 20);

        expect($r)->toBe(255)
            ->and($g)->toBeGreaterThanOrEqual(127)->toBeLessThanOrEqual(128)
            ->and($b)->toBeGreaterThanOrEqual(127)->toBeLessThanOrEqual(128)
            ->and(decodePngPixelRgb($bytes, 30, 20))->toBe([255, 255, 255]);
    } finally {
        if (is_file($srcPath)) {
            unlink($srcPath);
        }
    }
});

it('can render a webp image with a quality option', function () {
    $actual = tempPath('webp');
    $fixture = __DIR__.'/../Fixtures/images/snapshot.webp';

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->format(Format::WEBP)
            ->quality(100)
            ->background(new Solid('#10b981'))
            ->title(new TextBlock(text: 'My Blog'))
            ->description(new TextBlock(text: 'A true master is an eternal student', color: 'white'))
            ->save($actual);

        if (getenv('UPDATE_SNAPSHOTS') || ! file_exists($fixture)) {
            copy($actual, $fixture);
        }

        expect(imagesMatch($actual, $fixture))->toBeTrue();
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
});

it('can render a jpeg image with a quality option', function () {
    $actual = tempPath('jpeg');
    $fixture = __DIR__.'/../Fixtures/images/snapshot.jpeg';

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->format(Format::JPEG)
            ->quality(100)
            ->background(new Solid('#10b981'))
            ->title(new TextBlock(text: 'My Blog'))
            ->description(new TextBlock(text: 'A true master is an eternal student', color: 'white'))
            ->save($actual);

        if (getenv('UPDATE_SNAPSHOTS') || ! file_exists($fixture)) {
            copy($actual, $fixture);
        }

        expect(imagesMatch($actual, $fixture))->toBeTrue();
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
});

it('matches gradient-vertical snapshot', function () {
    $actual = tempPath();
    $fixture = __DIR__.'/../Fixtures/images/gradient-vertical.png';

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new Gradient('#10b981', '#3b82f6', GradientDirection::Vertical))
            ->title(new TextBlock(text: 'My Blog', color: 'white'))
            ->description(new TextBlock(text: 'A true master is an eternal student', color: 'white'))
            ->save($actual);

        if (getenv('UPDATE_SNAPSHOTS') || ! file_exists($fixture)) {
            copy($actual, $fixture);
        }

        expect(imagesMatch($actual, $fixture))->toBeTrue();
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
});

it('matches gradient-diagonal snapshot', function () {
    $actual = tempPath();
    $fixture = __DIR__.'/../Fixtures/images/gradient-diagonal.png';

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new Gradient('#fb923c', '#7c3aed', GradientDirection::Diagonal))
            ->title(new TextBlock(text: 'My Blog', color: 'white'))
            ->description(new TextBlock(text: 'A true master is an eternal student', color: 'white'))
            ->save($actual);

        if (getenv('UPDATE_SNAPSHOTS') || ! file_exists($fixture)) {
            copy($actual, $fixture);
        }

        expect(imagesMatch($actual, $fixture))->toBeTrue();
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
});

it('matches image-cover snapshot', function () {
    $source = tempPath();
    $actual = tempPath();
    $fixture = __DIR__.'/../Fixtures/images/image-cover.png';

    try {
        new Generator()
            ->size(Size::Square)
            ->background(new Gradient('#ef4444', '#1d4ed8', GradientDirection::Diagonal))
            ->save($source);

        new Generator()
            ->size(Size::OpenGraph)
            ->background(new ImageBackground($source, ImageFit::Cover))
            ->title(new TextBlock(text: 'Image bg', color: 'white'))
            ->save($actual);

        if (getenv('UPDATE_SNAPSHOTS') || ! file_exists($fixture)) {
            copy($actual, $fixture);
        }

        expect(imagesMatch($actual, $fixture))->toBeTrue();
    } finally {
        if (is_file($source)) {
            unlink($source);
        }
        if (is_file($actual)) {
            unlink($actual);
        }
    }
});

it('matches inter-font snapshot', function () {
    $actual = tempPath();
    $fixture = __DIR__.'/../Fixtures/images/inter-font.png';

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new Solid('#10b981'))
            ->title(new TextBlock(text: 'My Blog', font: Font::Inter))
            ->description(new TextBlock(text: 'A true master is an eternal student', color: 'white', font: Font::Inter))
            ->save($actual);

        if (getenv('UPDATE_SNAPSHOTS') || ! file_exists($fixture)) {
            copy($actual, $fixture);
        }

        // Variable fonts (Inter) have higher cross-platform FreeType variance than
        // the static-weight Noto Sans TC — relax the cluster threshold accordingly.
        expect(imagesMatch($actual, $fixture, clusterThreshold: 0.01))->toBeTrue();
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
});

it('matches Japanese text snapshot', function () {
    $actual = tempPath();
    $fixture = __DIR__.'/../Fixtures/images/japanese-text.png';

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new Solid('#10b981'))
            ->title(new TextBlock(text: '私のブログ', font: Font::NotoSansJP))
            ->description(new TextBlock(
                text: '真のマスターは、永遠に学徒の心をもつ',
                color: 'white',
                font: Font::NotoSansJP,
            ))
            ->save($actual);

        if (getenv('UPDATE_SNAPSHOTS') || ! file_exists($fixture)) {
            copy($actual, $fixture);
        }

        expect(imagesMatch($actual, $fixture))->toBeTrue();
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
});

it('matches Simplified Chinese text snapshot', function () {
    $actual = tempPath();
    $fixture = __DIR__.'/../Fixtures/images/simplified-chinese-text.png';

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new Solid('#10b981'))
            ->title(new TextBlock(text: '我的博客', font: Font::NotoSansSC))
            ->description(new TextBlock(text: '真正的大师，永远怀着一颗学徒的心', color: 'white', font: Font::NotoSansSC))
            ->save($actual);

        if (getenv('UPDATE_SNAPSHOTS') || ! file_exists($fixture)) {
            copy($actual, $fixture);
        }

        expect(imagesMatch($actual, $fixture))->toBeTrue();
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
});

it('matches Traditional Chinese text snapshot', function () {
    $actual = tempPath();
    $fixture = __DIR__.'/../Fixtures/images/traditional-chinese-text.png';

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new Solid('#10b981'))
            ->title(new TextBlock(text: '我的部落格', font: Font::NotoSansTC))
            ->description(new TextBlock(text: '真正的大師，永遠懷著一顆學徒的心', color: 'white', font: Font::NotoSansTC))
            ->save($actual);

        if (getenv('UPDATE_SNAPSHOTS') || ! file_exists($fixture)) {
            copy($actual, $fixture);
        }

        expect(imagesMatch($actual, $fixture))->toBeTrue();
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
});

it('matches centered-text snapshot', function () {
    $actual = tempPath();
    $fixture = __DIR__.'/../Fixtures/images/centered-text.png';

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new Solid('#10b981'))
            ->title(new TextBlock(text: 'My Blog', alignment: Alignment::Center))
            ->description(new TextBlock(
                text: 'A true master is an eternal student',
                color: 'white',
                alignment: Alignment::Center,
            ))
            ->save($actual);

        if (getenv('UPDATE_SNAPSHOTS') || ! file_exists($fixture)) {
            copy($actual, $fixture);
        }

        expect(imagesMatch($actual, $fixture))->toBeTrue();
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
});

it('matches long-wrapping-text snapshot', function () {
    $actual = tempPath();
    $fixture = __DIR__.'/../Fixtures/images/long-wrapping-text.png';

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new Solid('#10b981'))
            ->title(new TextBlock(text: 'My Blog'))
            ->description(new TextBlock(
                text: 'The quick brown fox jumps over the lazy dog while the early bird catches the worm and a stitch in time saves nine',
                color: 'white',
            ))
            ->save($actual);

        if (getenv('UPDATE_SNAPSHOTS') || ! file_exists($fixture)) {
            copy($actual, $fixture);
        }

        expect(imagesMatch($actual, $fixture))->toBeTrue();
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
});

it('matches long-wrapping-text-loose snapshot', function () {
    $actual = tempPath();
    $fixture = __DIR__.'/../Fixtures/images/long-wrapping-text-loose.png';

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new Solid('#10b981'))
            ->title(new TextBlock(text: 'My Blog'))
            ->description(new TextBlock(
                text: 'The quick brown fox jumps over the lazy dog while the early bird catches the worm and a stitch in time saves nine',
                color: 'white',
                lineHeight: LineHeight::Loose,
            ))
            ->save($actual);

        if (getenv('UPDATE_SNAPSHOTS') || ! file_exists($fixture)) {
            copy($actual, $fixture);
        }

        expect(imagesMatch($actual, $fixture))->toBeTrue();
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
});

it('renders with a custom font supplied as a file path', function (string $fontFile) {
    $actual = tempPath();

    try {
        new Generator()
            ->size(Size::OpenGraph)
            ->background(new Solid('#10b981'))
            ->title(new TextBlock(text: 'Custom font', font: __DIR__.'/../Fixtures/fonts/'.$fontFile))
            ->save($actual);

        expect(file_exists($actual))->toBeTrue()->and(filesize($actual))->toBeGreaterThan(0);
    } finally {
        if (is_file($actual)) {
            unlink($actual);
        }
    }
})->with([
    'TrueType (.ttf)' => ['inter-regular.ttf'],
    'OpenType (.otf)' => ['inter-regular.otf'],
]);

it('saves in the requested format', function (Format $format, string $ext) {
    $path = tempPath($ext);

    try {
        new Generator()
            ->format($format)
            ->background(new Solid('#10b981'))
            ->title(new TextBlock(text: 'My Blog'))
            ->save($path);

        expect(filesize($path))->toBeGreaterThan(0)->and(mime_content_type($path))->toBe($format->mimeType());
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
    }
})->with([
    [Format::PNG,  'png'],
    [Format::JPEG, 'jpg'],
    [Format::WEBP, 'webp'],
]);

it('uses the configured format, not the file extension', function () {
    $path = tempPath();

    try {
        new Generator()
            ->format(Format::JPEG)
            ->background(new Solid('#10b981'))
            ->title(new TextBlock(text: 'My Blog'))
            ->save($path);

        // The file is named .png, but format(JPEG) is the source of truth,
        // so the bytes on disk are JPEG.
        expect(mime_content_type($path))->toBe(Format::JPEG->mimeType());
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
    }
});

it('can return the image bytes', function (Format $format) {
    $bytes = new Generator()
        ->format($format)
        ->dimensions(width: 100, height: 100)
        ->background(new Solid('#10b981'))
        ->title(new TextBlock(text: 'Return bytes'))
        ->bytes();

    expect($bytes)
        ->toBeString()
        ->and($bytes)
        ->not
        ->toBeEmpty()
        ->and(new finfo(FILEINFO_MIME_TYPE)->buffer($bytes))
        ->toBe($format->mimeType());
})->with([
    Format::PNG,
    Format::JPEG,
    Format::WEBP,
]);

/**
 * @param  int<1, max>  $width
 * @param  int<1, max>  $height
 * @param  Closure(GdImage): void  $paint
 */
function createFeatureTestPng(int $width, int $height, Closure $paint): string
{
    $image = imagecreatetruecolor($width, $height);

    if ($image === false) {
        throw new RuntimeException('Failed to create fixture image');
    }

    $paint($image);

    $path = tempPath();

    if (! imagepng($image, $path)) {
        throw new RuntimeException('Failed to write fixture PNG');
    }

    return $path;
}

/**
 * @return array{int, int, int}
 */
function decodePngPixelRgb(string $bytes, int $x, int $y): array
{
    $image = imagecreatefromstring($bytes);

    if ($image === false) {
        throw new RuntimeException('Failed to decode generated PNG');
    }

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
