<?php

declare(strict_types=1);

use Yilanboy\Preview\Text\Enums\Font;
use Yilanboy\Preview\Text\LineWrapper;

it('returns a single line when text fits in the max width', function () {
    $wrapper = new LineWrapper;
    $fontPath = Font::NotoSansTC->path();

    $lines = $wrapper->wrap(
        text: 'Hello World',
        fontSize: 40,
        fontPath: $fontPath,
        maxWidth: 1000,
    );

    expect($lines)
        ->toHaveCount(1)
        ->and($lines[0]->text)
        ->toBe('Hello World')
        ->and($lines[0]->width)
        ->toBe($wrapper->measureWidth('Hello World', 40, $fontPath));
});

it('splits long text into multiple trimmed lines', function () {
    $wrapper = new LineWrapper;
    $fontPath = Font::NotoSansTC->path();

    $lines = $wrapper->wrap(
        text: 'The quick brown fox jumps over the lazy dog while the early bird catches the worm',
        fontSize: 50,
        fontPath: $fontPath,
        maxWidth: 600,
    );

    expect($lines)->toBeArray()->and(count($lines))->toBeGreaterThan(1);

    foreach ($lines as $line) {
        expect($line->text)
            ->toBe(trim($line->text))
            ->and($line->text)
            ->not
            ->toBe('')
            ->and($line->width)
            ->toBe($wrapper->measureWidth($line->text, 50, $fontPath));
    }
});

it('wraps text when containing manual newlines', function () {
    $wrapper = new LineWrapper;
    $fontPath = Font::NotoSansTC->path();

    $lines = $wrapper->wrap(
        text: "Line 1\nLine 2\n\nLine 4",
        fontSize: 40,
        fontPath: $fontPath,
        maxWidth: 1000,
    );

    expect($lines)
        ->toHaveCount(4)
        ->and($lines[0]->text)
        ->toBe('Line 1')
        ->and($lines[1]->text)
        ->toBe('Line 2')
        ->and($lines[2]->text)
        ->toBe('')
        ->and($lines[3]->text)
        ->toBe('Line 4');
});

it('wraps text when containing CRLF newlines', function () {
    $wrapper = new LineWrapper;
    $fontPath = Font::NotoSansTC->path();

    $lines = $wrapper->wrap(
        text: "Line 1\r\nLine 2\r\n\r\nLine 4",
        fontSize: 40,
        fontPath: $fontPath,
        maxWidth: 1000,
    );

    expect($lines)
        ->toHaveCount(4)
        ->and($lines[0]->text)
        ->toBe('Line 1')
        ->and($lines[1]->text)
        ->toBe('Line 2')
        ->and($lines[2]->text)
        ->toBe('')
        ->and($lines[3]->text)
        ->toBe('Line 4');
});

it('does not insert a leading blank line when the first word exceeds maxWidth', function () {
    $wrapper = new LineWrapper;
    $lines = $wrapper->wrap(
        text: 'Supercalifragilisticexpialidocious',
        fontSize: 50,
        fontPath: Font::Inter->path(),
        maxWidth: 200,
    );

    expect($lines)->toHaveCount(1)
        ->and($lines[0]->text)->toBe('Supercalifragilisticexpialidocious');
});

it('does not insert a blank line when trailing whitespace pushes width past maxWidth', function () {
    $wrapper = new LineWrapper;
    $fontPath = Font::Inter->path();
    $helloWidth = $wrapper->measureWidth('Hello', 50, $fontPath);
    $helloSpaceWidth = $wrapper->measureWidth('Hello ', 50, $fontPath);

    expect($helloSpaceWidth)->toBeGreaterThan($helloWidth);

    $lines = $wrapper->wrap(
        text: 'Hello World',
        fontSize: 50,
        fontPath: $fontPath,
        maxWidth: $helloWidth + 1,
    );

    expect(array_map(static fn ($line): string => $line->text, $lines))
        ->toBe(['Hello', 'World']);
});

it('wraps cleanly without blank lines when maxWidth is zero or negative', function (int $maxWidth) {
    $wrapper = new LineWrapper;
    $lines = $wrapper->wrap(
        text: 'Return bytes',
        fontSize: 50,
        fontPath: Font::Inter->path(),
        maxWidth: $maxWidth,
    );

    expect(array_map(static fn ($line): string => $line->text, $lines))
        ->toBe(['Return', 'bytes']);
})->with([0, -20]);

it('keeps text on one line when its width exactly equals maxWidth', function () {
    $wrapper = new LineWrapper;
    $fontPath = Font::Inter->path();
    $exactWidth = $wrapper->measureWidth('Hello World', 40, $fontPath);

    $lines = $wrapper->wrap(
        text: 'Hello World',
        fontSize: 40,
        fontPath: $fontPath,
        maxWidth: $exactWidth,
    );

    expect($lines)->toHaveCount(1)
        ->and($lines[0]->text)->toBe('Hello World');
});

it('wraps long CJK paragraphs greedily via binary search without exceeding maxWidth', function () {
    $wrapper = new LineWrapper;
    $fontPath = Font::NotoSansTC->path();
    $text = str_repeat('繁體中文排版測試字元寬度與斷行邏輯', 4);
    $maxWidth = 420;

    $lines = $wrapper->wrap(
        text: $text,
        fontSize: 32,
        fontPath: $fontPath,
        maxWidth: $maxWidth,
    );

    expect(count($lines))->toBeGreaterThan(2);

    $rejoined = '';
    foreach ($lines as $i => $line) {
        expect($line->text)->toBe(trim($line->text))
            ->and($line->text)->not->toBe('')
            ->and($line->width)->toBeLessThanOrEqual($maxWidth);

        if ($i > 0) {
            $prevWithFirstChar = $lines[$i - 1]->text.mb_substr($line->text, 0, 1);
            expect($wrapper->measureWidth($prevWithFirstChar, 32, $fontPath))
                ->toBeGreaterThan($maxWidth);
        }

        $rejoined .= $line->text;
    }

    expect($rejoined)->toBe($text);
});
