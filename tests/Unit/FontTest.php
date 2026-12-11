<?php

declare(strict_types=1);

use Yilanboy\Preview\Text\Enums\Font;
use Yilanboy\Preview\Text\FontStorage;

afterEach(function () {
    FontStorage::reset();
});

it('has a .ttf filename for every font case', function (Font $font) {
    expect($font->value)->toEndWith('.ttf');
})->with(Font::cases());

it('pins the sha256 of the font file in the repository', function (Font $font) {
    expect(hash_file('sha256', __DIR__.'/../../fonts/'.$font->value))->toBe($font->sha256());
})->with(Font::cases());

it('resolves font path from the configured storage directory when cached', function (Font $font) {
    $tempDir = sys_get_temp_dir().'/preview-test-font-path';
    if (! is_dir($tempDir)) {
        mkdir($tempDir, 0o777, true);
    }
    $targetFile = $tempDir.'/'.$font->value;
    file_put_contents($targetFile, 'dummy-content');

    FontStorage::setStoragePath($tempDir);

    expect($font->path())->toBe($targetFile);

    unlink($targetFile);
})->with(Font::cases());
