<?php

declare(strict_types=1);

use Random\Engine\Mt19937;
use Random\Randomizer;
use Yilanboy\Preview\Exceptions\PreviewException;
use Yilanboy\Preview\Exceptions\RenderFailure;
use Yilanboy\Preview\Text\FontReader;

it('throws RenderFailure on nonexistent font files even when warnings become ErrorException', function () {
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    try {
        expect(fn () => new FontReader()->parseLineMetrics('/nonexistent_dir_preview/missing.ttf'))
            ->toThrow(RenderFailure::class);
    } finally {
        restore_error_handler();
    }
});

it('throws RenderFailure on truncated font files', function (int $length) {
    $source = file_get_contents(__DIR__.'/../../Fixtures/fonts/inter-regular.ttf');
    expect($source)->toBeString();

    $path = sys_get_temp_dir().'/preview_font_trunc_'.bin2hex(random_bytes(4)).'.ttf';
    file_put_contents($path, substr((string) $source, 0, $length));

    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    try {
        expect(fn () => new FontReader()->parseLineMetrics($path))
            ->toThrow(RenderFailure::class);
    } finally {
        restore_error_handler();
        @unlink($path);
    }
})->with([0, 4, 11, 20]);

it('throws RenderFailure when offset table declares more tables than bytes in file', function () {
    $path = sys_get_temp_dir().'/preview_font_numtables_'.bin2hex(random_bytes(4)).'.ttf';
    // sfnt version (4) + numTables=65535 (2) + 6 zero bytes
    file_put_contents($path, pack('Nnnnn', 0x00010000, 65535, 0, 0, 0));

    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    try {
        expect(fn () => new FontReader()->parseLineMetrics($path))
            ->toThrow(RenderFailure::class);
    } finally {
        restore_error_handler();
        @unlink($path);
    }
});

it('throws RenderFailure when required head or hhea tables are missing', function () {
    $path = sys_get_temp_dir().'/preview_font_missing_tables_'.bin2hex(random_bytes(4)).'.ttf';
    $header = pack('Nnnnn', 0x00010000, 1, 16, 0, 0);
    $record = 'name'.pack('NNN', 0, 28, 4).'test';
    file_put_contents($path, $header.$record);

    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    try {
        expect(fn () => new FontReader()->parseLineMetrics($path))
            ->toThrow(RenderFailure::class, 'missing required head/hhea tables');
    } finally {
        restore_error_handler();
        @unlink($path);
    }
});

it('throws RenderFailure instead of DivisionByZeroError when unitsPerEm is zero', function () {
    $path = sys_get_temp_dir().'/preview_font_zero_upm_'.bin2hex(random_bytes(4)).'.ttf';
    // Header (12 bytes) + 2 table records (32 bytes) = 44 bytes; head at 44 (20 bytes), hhea at 64 (10 bytes).
    $header = pack('Nnnnn', 0x00010000, 2, 16, 1, 0);
    $headRecord = 'head'.pack('NNN', 0, 44, 20);
    $hheaRecord = 'hhea'.pack('NNN', 0, 64, 10);
    $headTable = str_repeat("\0", 20); // unitsPerEm at offset 18 is 0
    $hheaTable = pack('Nnnn', 0x00010000, 800, 65336, 0);
    file_put_contents($path, $header.$headRecord.$hheaRecord.$headTable.$hheaTable);

    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    try {
        expect(fn () => new FontReader()->parseLineMetrics($path))
            ->toThrow(RenderFailure::class, 'invalid unitsPerEm');
    } finally {
        restore_error_handler();
        @unlink($path);
    }
});

it('always throws PreviewException on random or truncated font bytes', function () {
    $realBytes = (string) file_get_contents(__DIR__.'/../../Fixtures/fonts/inter-regular.ttf');
    $rng = new Randomizer(new Mt19937(99));

    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    try {
        for ($trial = 0; $trial < 20; $trial++) {
            $path = sys_get_temp_dir().'/preview_font_fuzz_'.bin2hex(random_bytes(4)).'.ttf';
            $payload = $trial % 2 === 0
                ? $rng->getBytes($rng->getInt(1, 128))
                : substr($realBytes, 0, $rng->getInt(0, 60));
            file_put_contents($path, $payload);

            try {
                $caught = null;

                try {
                    new FontReader()->parseLineMetrics($path);
                } catch (Throwable $e) {
                    $caught = $e;
                }

                expect($caught)
                    ->toBeInstanceOf(RenderFailure::class)
                    ->toBeInstanceOf(PreviewException::class);
            } finally {
                @unlink($path);
            }
        }
    } finally {
        restore_error_handler();
    }
});

it('invalidates cached metrics when the font file at the same path is replaced', function () {
    $path = sys_get_temp_dir().'/preview_font_cache_'.bin2hex(random_bytes(4)).'.ttf';
    $reader = new FontReader;

    try {
        copy(__DIR__.'/../../Fixtures/fonts/inter-regular.ttf', $path);
        $first = $reader->parseLineMetrics($path);

        copy(__DIR__.'/../../../fonts/noto-sans-jp.ttf', $path);
        clearstatcache(true, $path);
        $second = $reader->parseLineMetrics($path);

        expect($second->unitsPerEm !== $first->unitsPerEm || $second->ascender !== $first->ascender)
            ->toBeTrue();
    } finally {
        @unlink($path);
    }
});

it('parses valid TrueType and OpenType fonts and reuses cached metrics', function (string $fontPath) {
    $reader = new FontReader;
    $first = $reader->parseLineMetrics($fontPath);
    $second = $reader->parseLineMetrics($fontPath);

    expect($first->unitsPerEm)->toBeGreaterThan(0)
        ->and($first->ascender)->toBeGreaterThan(0)
        ->and($first->descender)->toBeLessThan(0)
        ->and($first->lineGap)->toBeGreaterThanOrEqual(0)
        ->and($second)->toBe($first);
})->with([
    'TrueType (.ttf)' => [__DIR__.'/../../Fixtures/fonts/inter-regular.ttf'],
    'OpenType (.otf)' => [__DIR__.'/../../Fixtures/fonts/inter-regular.otf'],
]);
