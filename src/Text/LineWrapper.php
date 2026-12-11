<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Text;

use Yilanboy\Preview\Exceptions\RenderFailure;
use Yilanboy\Preview\Text\Data\MeasuredLine;

/**
 * @internal
 */
final readonly class LineWrapper
{
    public function __construct(
        private Tokenizer $tokenizer = new Tokenizer,
    ) {}

    /**
     * Wrap text into measured lines within maxWidth using binary search per line.
     *
     * @return array<int, MeasuredLine>
     */
    public function wrap(string $text, int $fontSize, string $fontPath, int $maxWidth): array
    {
        $paragraphs = $this->splitParagraphs($this->tokenizer->tokenize($text));
        $lines = [];

        foreach ($paragraphs as $paragraph) {
            array_push($lines, ...$this->wrapParagraph($paragraph, $fontSize, $fontPath, $maxWidth));
        }

        return $lines;
    }

    public function measureWidth(string $text, int $fontSize, string $fontPath): int
    {
        $boundingBox = imagettfbbox(
            size: $fontSize,
            angle: 0,
            font_filename: $fontPath,
            string: $text,
        );

        if ($boundingBox === false) {
            throw new RenderFailure('Failed to calculate text bounding box');
        }

        return (int) $boundingBox[2] - (int) $boundingBox[0];
    }

    /**
     * @param  array<int, string>  $pieces
     * @return array<int, list<string>>
     */
    private function splitParagraphs(array $pieces): array
    {
        $paragraphs = [[]];
        $index = 0;

        foreach ($pieces as $piece) {
            if ($piece === "\n") {
                $index++;
                $paragraphs[$index] = [];

                continue;
            }

            $paragraphs[$index][] = $piece;
        }

        return $paragraphs;
    }

    /**
     * @param  list<string>  $pieces
     * @return array<int, MeasuredLine>
     */
    private function wrapParagraph(array $pieces, int $fontSize, string $fontPath, int $maxWidth): array
    {
        $lines = [];
        $count = count($pieces);
        $index = 0;

        while ($index < $count) {
            if (trim($pieces[$index]) === '') {
                $index++;

                continue;
            }

            [$line, $index] = $this->takeNextLine($pieces, $index, $fontSize, $fontPath, $maxWidth);
            $lines[] = $line;
        }

        return $lines === [] ? [new MeasuredLine('', 0)] : $lines;
    }

    /**
     * @param  list<string>  $pieces
     * @return array{MeasuredLine, int}
     */
    private function takeNextLine(array $pieces, int $start, int $fontSize, string $fontPath, int $maxWidth): array
    {
        $end = count($pieces) - 1;

        if ($maxWidth > 0) {
            $full = $this->joinSlice($pieces, $start, $end);
            $fullWidth = $this->measureWidth($full, $fontSize, $fontPath);

            if ($fullWidth <= $maxWidth) {
                return [new MeasuredLine($full, $fullWidth), $end + 1];
            }
        }

        $first = $pieces[$start];
        $firstWidth = $this->measureWidth($first, $fontSize, $fontPath);

        if ($maxWidth <= 0 || $firstWidth > $maxWidth) {
            return [new MeasuredLine($first, $firstWidth), $start + 1];
        }

        $lo = $start;
        $hi = $end;
        $bestText = $first;
        $bestWidth = $firstWidth;

        while (($lo + 1) < $hi) {
            $mid = intdiv($lo + $hi, 2);
            $candidate = $this->joinSlice($pieces, $start, $mid);
            $candidateWidth = $this->measureWidth($candidate, $fontSize, $fontPath);

            if ($candidateWidth > $maxWidth) {
                $hi = $mid;

                continue;
            }

            $lo = $mid;
            $bestText = $candidate;
            $bestWidth = $candidateWidth;
        }

        return [new MeasuredLine($bestText, $bestWidth), $lo + 1];
    }

    /**
     * @param  list<string>  $pieces
     */
    private function joinSlice(array $pieces, int $start, int $end): string
    {
        return rtrim(implode('', array_slice($pieces, $start, $end - $start + 1)));
    }
}
