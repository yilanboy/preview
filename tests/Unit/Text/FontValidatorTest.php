<?php

declare(strict_types=1);

use Yilanboy\Preview\Text\FontValidator;

it('accepts a real TrueType font file', function () {
    $validTtf = __DIR__.'/../../Fixtures/fonts/inter-regular.ttf';

    expect(FontValidator::isValidFont($validTtf))->toBeTrue();
});

it('accepts a real OpenType font file', function () {
    $validOtf = __DIR__.'/../../Fixtures/fonts/inter-regular.otf';

    expect(FontValidator::isValidFont($validOtf))->toBeTrue();
});

it('rejects a path that does not exist', function () {
    expect(FontValidator::isValidFont('/no/such/font.ttf'))->toBeFalse();
});

it('rejects a non-font file', function () {
    expect(FontValidator::isValidFont(__FILE__))->toBeFalse();
});

it('rejects a file with a valid TTF header but invalid body', function () {
    $fakeTtf = sys_get_temp_dir().'/preview_fake_'.bin2hex(random_bytes(4)).'.ttf';
    file_put_contents($fakeTtf, "\x00\x01\x00\x00".'not-a-real-font-body');

    try {
        expect(FontValidator::isValidFont($fakeTtf))->toBeFalse();
    } finally {
        @unlink($fakeTtf);
    }
});

it('rejects a file with a valid OTF header but invalid body', function () {
    $fakeOtf = sys_get_temp_dir().'/preview_fake_'.bin2hex(random_bytes(4)).'.otf';
    file_put_contents($fakeOtf, "OTTO\x00\x00\x00\x00");

    try {
        expect(FontValidator::isValidFont($fakeOtf))->toBeFalse();
    } finally {
        @unlink($fakeOtf);
    }
});

it('rejects a truncated real font file', function () {
    $truncated = sys_get_temp_dir().'/preview_trunc_'.bin2hex(random_bytes(4)).'.ttf';
    $partial = file_get_contents(__DIR__.'/../../Fixtures/fonts/inter-regular.ttf', length: 512);
    file_put_contents($truncated, $partial !== false ? $partial : '');

    try {
        expect(FontValidator::isValidFont($truncated))->toBeFalse();
    } finally {
        @unlink($truncated);
    }
});

it('rejects a half-downloaded font whose glyf table is truncated', function () {
    $truncated = sys_get_temp_dir().'/preview_half_trunc_'.bin2hex(random_bytes(4)).'.ttf';
    $full = (string) file_get_contents(__DIR__.'/../../../fonts/inter.ttf');
    file_put_contents($truncated, substr($full, 0, intdiv(strlen($full), 2)));

    try {
        expect(FontValidator::isValidFont($truncated))->toBeFalse();
    } finally {
        @unlink($truncated);
    }
});

it('rejects a TrueType Collection (ttcf) header', function () {
    $ttc = sys_get_temp_dir().'/preview_ttc_'.bin2hex(random_bytes(4)).'.ttc';
    file_put_contents($ttc, "ttcf\x00\x01\x00\x00");

    try {
        expect(FontValidator::isValidFont($ttc))->toBeFalse();
    } finally {
        @unlink($ttc);
    }
});

it('rejects a file shorter than the header', function () {
    $short = sys_get_temp_dir().'/preview_short_'.bin2hex(random_bytes(4)).'.ttf';
    file_put_contents($short, "\x00\x01"); // only 2 of the 4 header bytes

    try {
        expect(FontValidator::isValidFont($short))->toBeFalse();
    } finally {
        @unlink($short);
    }
});
