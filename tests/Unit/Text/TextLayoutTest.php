<?php

declare(strict_types=1);

use Yilanboy\Preview\Text\Enums\Alignment;
use Yilanboy\Preview\Text\Enums\Font;
use Yilanboy\Preview\Text\Enums\LineHeight;
use Yilanboy\Preview\Text\Enums\Position;
use Yilanboy\Preview\Text\FontReader;
use Yilanboy\Preview\Text\LineWrapper;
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

    $width = new LineWrapper()->measureWidth('Hello', $block->fontSizePixels(), $block->fontPath());

    expect($lines[0]->x)->toBe(1200 - $width - 60);
});

it('centers a line horizontally', function () {
    $block = new TextBlock(text: 'Hello', alignment: Alignment::Center);
    $lines = new TextLayout()->place(1200, 630, 60, [$block]);

    $width = new LineWrapper()->measureWidth('Hello', $block->fontSizePixels(), $block->fontPath());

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
