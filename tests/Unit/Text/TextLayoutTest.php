<?php

declare(strict_types=1);

use Yilanboy\Preview\Text\Enums\Alignment;
use Yilanboy\Preview\Text\Enums\Font;
use Yilanboy\Preview\Text\Enums\LineHeight;
use Yilanboy\Preview\Text\Enums\Position;
use Yilanboy\Preview\Text\FontReader;
use Yilanboy\Preview\Text\TextBlock;
use Yilanboy\Preview\Text\TextLayout;

it('anchors a left-aligned block at the margin', function () {
    $lines = new TextLayout()->place(1200, 630, 60, [
        new TextBlock(text: 'Hello', alignment: Alignment::Left),
    ]);

    expect($lines)->toHaveCount(1)->and($lines[0]->x)->toBe(60);
});

it('right-aligns a line against the far margin', function () {
    $block = new TextBlock(text: 'Hello', alignment: Alignment::Right);
    $lines = new TextLayout()->place(1200, 630, 60, [$block]);

    $width = new TextLayout()->calculateLineWidth('Hello', $block->fontSizePixels(), $block->fontPath());

    expect($lines[0]->x)->toBe(1200 - $width - 60);
});

it('centers a line horizontally', function () {
    $block = new TextBlock(text: 'Hello', alignment: Alignment::Center);
    $lines = new TextLayout()->place(1200, 630, 60, [$block]);

    $width = new TextLayout()->calculateLineWidth('Hello', $block->fontSizePixels(), $block->fontPath());

    expect($lines[0]->x)->toBe(intval((1200 - $width) / 2));
});

it('places a Top block one 96-DPI ascent below the margin', function () {
    $block = new TextBlock(text: 'Hello', position: Position::Top);
    $lines = new TextLayout()->place(1200, 630, 60, [$block]);

    $metrics = new FontReader()->parseLineMetrics($block->fontPath());
    $scale = ($block->fontSizePixels() * 96 / 72) / $metrics->unitsPerEm;
    $ascent = (int) round($metrics->ascender * $scale);

    expect($lines[0]->y)->toBe(60 + $ascent);
});

it('stacks the first block above the second when they share a position', function (Position $position) {
    $lines = new TextLayout()->place(1200, 630, 60, [
        new TextBlock(text: 'My Blog', position: $position),
        new TextBlock(text: 'A true master is an eternal student', position: $position),
    ]);

    expect(count($lines))->toBeGreaterThanOrEqual(2)->and($lines[0]->y)->toBeLessThan($lines[1]->y);
})->with([Position::Top, Position::Center, Position::Bottom]);

it('steps each wrapped line down by the 96-DPI line advance', function () {
    $block = new TextBlock(
        text: 'The quick brown fox jumps over the lazy dog while the early bird catches the worm and a stitch in time saves nine',
        lineHeight: LineHeight::Loose,
    );
    $lines = new TextLayout()->place(1200, 630, 60, [$block]);

    expect(count($lines))->toBeGreaterThan(1);

    $metrics = new FontReader()->parseLineMetrics($block->fontPath());
    $scale = ($block->fontSizePixels() * 96 / 72) / $metrics->unitsPerEm;
    $lineHeight =
        (int) round($metrics->ascender * $scale)
        + (int) round(-$metrics->descender * $scale)
        + (int) round($metrics->lineGap * $scale);
    $advance = (int) round($lineHeight * LineHeight::Loose->multiplier());

    for ($i = 1; $i < count($lines); $i++) {
        expect($lines[$i]->y - $lines[$i - 1]->y)->toBe($advance);
    }
});

it('passes the block color through untouched', function () {
    $lines = new TextLayout()->place(1200, 630, 60, [
        new TextBlock(text: 'Hi', color: 'white'),
    ]);

    expect($lines[0]->block->color)->toBe('white');
});

it('returns no lines when given no blocks', function () {
    expect(new TextLayout()->place(1200, 630, 60, []))->toBe([]);
});

it('returns a single line when text fits in the max width', function () {
    $layout = new TextLayout;
    $fontPath = Font::NotoSansTC->path();

    $lines = $layout->wrapText(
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
        ->toBe($layout->calculateLineWidth('Hello World', 40, $fontPath));
});

it('splits long text into multiple trimmed lines', function () {
    $layout = new TextLayout;
    $fontPath = Font::NotoSansTC->path();

    $lines = $layout->wrapText(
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
            ->toBe($layout->calculateLineWidth($line->text, 50, $fontPath));
    }
});

it('wraps text when containing manual newlines', function () {
    $layout = new TextLayout;
    $fontPath = Font::NotoSansTC->path();

    $lines = $layout->wrapText(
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
    $layout = new TextLayout;
    $fontPath = Font::NotoSansTC->path();

    $lines = $layout->wrapText(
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
    $layout = new TextLayout;
    $lines = $layout->wrapText(
        text: 'Supercalifragilisticexpialidocious',
        fontSize: 50,
        fontPath: Font::Inter->path(),
        maxWidth: 200,
    );

    expect($lines)->toHaveCount(1)
        ->and($lines[0]->text)->toBe('Supercalifragilisticexpialidocious');
});

it('does not insert a blank line when trailing whitespace pushes width past maxWidth', function () {
    $layout = new TextLayout;
    $fontPath = Font::Inter->path();
    $helloWidth = $layout->calculateLineWidth('Hello', 50, $fontPath);
    $helloSpaceWidth = $layout->calculateLineWidth('Hello ', 50, $fontPath);

    expect($helloSpaceWidth)->toBeGreaterThan($helloWidth);

    $lines = $layout->wrapText(
        text: 'Hello World',
        fontSize: 50,
        fontPath: $fontPath,
        maxWidth: $helloWidth + 1,
    );

    expect(array_map(static fn ($line): string => $line->text, $lines))
        ->toBe(['Hello', 'World']);
});

it('wraps cleanly without blank lines when maxWidth is zero or negative', function (int $maxWidth) {
    $layout = new TextLayout;
    $lines = $layout->wrapText(
        text: 'Return bytes',
        fontSize: 50,
        fontPath: Font::Inter->path(),
        maxWidth: $maxWidth,
    );

    expect(array_map(static fn ($line): string => $line->text, $lines))
        ->toBe(['Return', 'bytes']);
})->with([0, -20]);

it('keeps text on one line when its width exactly equals maxWidth', function () {
    $layout = new TextLayout;
    $fontPath = Font::Inter->path();
    $exactWidth = $layout->calculateLineWidth('Hello World', 40, $fontPath);

    $lines = $layout->wrapText(
        text: 'Hello World',
        fontSize: 40,
        fontPath: $fontPath,
        maxWidth: $exactWidth,
    );

    expect($lines)->toHaveCount(1)
        ->and($lines[0]->text)->toBe('Hello World');
});

it('wraps long CJK paragraphs greedily via binary search without exceeding maxWidth', function () {
    $layout = new TextLayout;
    $fontPath = Font::NotoSansTC->path();
    $text = str_repeat('繁體中文排版測試字元寬度與斷行邏輯', 4);
    $maxWidth = 420;

    $lines = $layout->wrapText(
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
            expect($layout->calculateLineWidth($prevWithFirstChar, 32, $fontPath))
                ->toBeGreaterThan($maxWidth);
        }

        $rejoined .= $line->text;
    }

    expect($rejoined)->toBe($text);
});

it('prevents Tight line spacing overlap and Top clipping under GD 96 DPI scaling', function () {
    $layout = new TextLayout;
    $fontPath = Font::Inter->path();
    $fontSize = 100;

    $bbox = imagettfbbox($fontSize, 0, $fontPath, 'Ágyj|');
    expect($bbox)->toBeArray();
    /** @var array<int, int> $bbox */
    $glyphHeight = $bbox[1] - $bbox[7];

    $tightLines = $layout->place(1200, 800, 0, [
        new TextBlock(
            text: "Ágyj|\nÁgyj|",
            fontSize: $fontSize,
            font: Font::Inter,
            lineHeight: LineHeight::Tight,
        ),
    ]);

    expect($tightLines)->toHaveCount(2)
        ->and($tightLines[1]->y - $tightLines[0]->y)->toBeGreaterThan($glyphHeight);

    $topLines = $layout->place(1200, 800, 0, [
        new TextBlock(
            text: 'Á',
            fontSize: $fontSize,
            font: Font::Inter,
            position: Position::Top,
        ),
    ]);

    $accentBbox = imagettfbbox($fontSize, 0, $fontPath, 'Á');
    expect($accentBbox)->toBeArray();
    /** @var array<int, int> $accentBbox */
    expect($topLines[0]->y)->toBeGreaterThanOrEqual(abs($accentBbox[7]));
});
