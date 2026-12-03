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
