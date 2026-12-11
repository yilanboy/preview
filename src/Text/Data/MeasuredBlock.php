<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Text\Data;

use Yilanboy\Preview\Text\TextBlock;

/**
 * A measured TextBlock: wrapped lines plus the vertical metrics needed to place
 * and render it on the canvas.
 */
final readonly class MeasuredBlock
{
    /**
     * @param  array<int, MeasuredLine>  $lines
     */
    public function __construct(
        public TextBlock $block,
        public array $lines,
        public int $lineAdvance,
        public int $ascent,
        public int $height,
    ) {}
}
