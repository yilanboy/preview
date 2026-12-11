<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Text;

use Yilanboy\Preview\Text\Data\MeasuredBlock;
use Yilanboy\Preview\Text\Data\MeasuredLine;
use Yilanboy\Preview\Text\Data\PositionedLine;

final readonly class TextLayout
{
    private const float GD_DPI_SCALE = 96 / 72;

    public function __construct(
        private LineWrapper $lineWrapper = new LineWrapper,
        private FontReader $fontReader = new FontReader,
    ) {}

    /**
     * Resolve blocks to their placed lines on a canvas of the given size.
     *
     * Blocks sharing a Position are stacked in input order (e.g. title above
     * description) and anchored as a single group, so they never overlap.
     *
     * @param  array<int, TextBlock>  $blocks
     * @return array<int, PositionedLine>
     */
    public function place(int $width, int $height, int $margin, array $blocks): array
    {
        $positionGroups = [];
        foreach ($blocks as $block) {
            $positionGroups[$block->position->name][] = $this->measure($block, $width, $margin);
        }

        $placed = [];
        foreach ($positionGroups as $positionGroup) {
            array_push($placed, ...$this->placeStack($positionGroup, $width, $height, $margin));
        }

        return $placed;
    }

    /**
     * Wrap the text to multiple lines based on the maximum width.
     *
     * @return array<int, MeasuredLine>
     */
    public function wrapText(
        string $text,
        int $fontSize,
        string $fontPath,
        int $maxWidth,
    ): array {
        return $this->lineWrapper->wrap($text, $fontSize, $fontPath, $maxWidth);
    }

    /**
     * Calculate the width of the text image.
     */
    public function calculateLineWidth(
        string $text,
        int $fontSize,
        string $fontPath,
    ): int {
        return $this->lineWrapper->measureWidth($text, $fontSize, $fontPath);
    }

    private function measure(TextBlock $block, int $width, int $margin): MeasuredBlock
    {
        $fontPath = $block->fontPath();
        $fontSize = $block->fontSizePixels();
        $lines = $this->lineWrapper->wrap($block->text, $fontSize, $fontPath, $width - ($margin * 2));

        // GD treats $fontSize as 96-DPI points, so pixel metrics scale by 96/72.
        $metrics = $this->fontReader->parseLineMetrics($fontPath);
        $scale = ($fontSize * self::GD_DPI_SCALE) / $metrics->unitsPerEm;
        $ascent = (int) round($metrics->ascender * $scale);
        $descent = (int) round(-$metrics->descender * $scale);
        $lineGap = (int) round($metrics->lineGap * $scale);
        $lineHeight = $ascent + $descent + $lineGap;

        $lineAdvance = (int) round($lineHeight * $block->lineHeight->multiplier());
        $blockHeight = $ascent + $descent + ($lineAdvance * (count($lines) - 1));

        return new MeasuredBlock(
            block: $block,
            lines: $lines,
            lineAdvance: $lineAdvance,
            ascent: $ascent,
            height: $blockHeight,
        );
    }

    /**
     * @param  non-empty-array<int, MeasuredBlock>  $positionGroup
     * @return array<int, PositionedLine>
     */
    private function placeStack(array $positionGroup, int $width, int $height, int $margin): array
    {
        $heights = array_sum(array_map(static fn (MeasuredBlock $m): int => $m->height, $positionGroup));
        $gaps = array_sum(array_map(
            static fn (MeasuredBlock $m): int => intval($m->block->fontSizePixels() * 0.6),
            array_slice($positionGroup, 0, -1),
        ));

        $cursorY = $positionGroup[0]->block->position->offsetY($height, $margin, $heights + $gaps);
        $placed = [];

        foreach ($positionGroup as $measured) {
            array_push($placed, ...$this->placeBlock($measured, $cursorY, $width, $margin));
            $cursorY += $measured->height + intval($measured->block->fontSizePixels() * 0.6);
        }

        return $placed;
    }

    /**
     * @return array<int, PositionedLine>
     */
    private function placeBlock(MeasuredBlock $item, int $top, int $width, int $margin): array
    {
        $fontPath = $item->block->fontPath();
        $placed = [];

        foreach ($item->lines as $i => $line) {
            $placed[] = new PositionedLine(
                x: $item->block->alignment->offsetX($width, $margin, $line->width),
                y: $top + $item->ascent + ($i * $item->lineAdvance),
                text: $line->text,
                fontPath: $fontPath,
                block: $item->block,
            );
        }

        return $placed;
    }
}
