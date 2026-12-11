<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Text;

use Yilanboy\Preview\Exceptions\RenderFailure;
use Yilanboy\Preview\Text\Data\LineMetrics;

class FontReader
{
    /**
     * Read a font's declared vertical metrics from its sfnt tables. Cached
     * per font path and file metadata, since values are size-independent.
     */
    public function parseLineMetrics(string $fontPath): LineMetrics
    {
        /** @var array<string, LineMetrics> $cache */
        static $cache = [];

        $handle = $this->openFont($fontPath);

        try {
            $stat = fstat($handle);

            if ($stat === false) {
                throw new RenderFailure("Failed to inspect font file: {$fontPath}");
            }

            $cacheKey = "{$fontPath}:{$stat['mtime']}:{$stat['size']}";

            if (array_key_exists($cacheKey, $cache)) {
                return $cache[$cacheKey];
            }

            // Offset table: numTables is a uint16 at byte 4.
            $header = $this->readBytes($handle, 12, $fontPath);
            $numTables = $this->unpackInts('n', substr($header, 4, 2), $fontPath)[1];

            if ($numTables < 1) {
                throw new RenderFailure("Font has no sfnt tables: {$fontPath}");
            }

            $offsets = $this->readTableOffsets($handle, $numTables, $fontPath);

            // head: unitsPerEm is a uint16 at byte 18.
            $unitsPerEm = $this->unpackInts('n', $this->readAt($handle, $offsets['head'] + 18, 2, $fontPath), $fontPath)[1];

            if ($unitsPerEm < 1) {
                throw new RenderFailure("Font has invalid unitsPerEm: {$fontPath}");
            }

            // hhea: ascender, descender, lineGap are three int16 (FWORD) at byte 4.
            $values = $this->unpackInts('n3', $this->readAt($handle, $offsets['hhea'] + 4, 6, $fontPath), $fontPath);
            $toSigned = static fn (int $v): int => $v >= 0x8000 ? $v - 0x1_0000 : $v;

            return $cache[$cacheKey] = new LineMetrics(
                unitsPerEm: $unitsPerEm,
                ascender: $toSigned($values[1]),
                descender: $toSigned($values[2]),
                lineGap: $toSigned($values[3]),
            );
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return resource
     */
    private function openFont(string $fontPath): mixed
    {
        set_error_handler(static fn (): bool => true);

        try {
            $handle = fopen($fontPath, 'rb');
        } finally {
            restore_error_handler();
        }

        if ($handle === false) {
            throw new RenderFailure("Failed to open font file: {$fontPath}");
        }

        return $handle;
    }

    /**
     * @param  resource  $handle
     * @param  int<1, max>  $numTables
     * @return array{head: int, hhea: int}
     */
    private function readTableOffsets(mixed $handle, int $numTables, string $fontPath): array
    {
        $directory = $this->readBytes($handle, $numTables * 16, $fontPath);
        $offsets = [];

        for ($i = 0; $i < $numTables; $i++) {
            $record = substr($directory, $i * 16, 16);
            $tag = substr($record, 0, 4);

            if (in_array($tag, ['head', 'hhea'], true)) {
                $offsets[$tag] = $this->unpackInts('N', substr($record, 8, 4), $fontPath)[1];
            }
        }

        if (! array_key_exists('head', $offsets) || ! array_key_exists('hhea', $offsets)) {
            throw new RenderFailure("Font is missing required head/hhea tables: {$fontPath}");
        }

        return $offsets;
    }

    /**
     * @param  resource  $handle
     * @param  int<1, max>  $length
     */
    private function readAt(mixed $handle, int $offset, int $length, string $fontPath): string
    {
        if (fseek($handle, $offset) !== 0) {
            throw new RenderFailure("Font file is truncated: {$fontPath}");
        }

        return $this->readBytes($handle, $length, $fontPath);
    }

    /**
     * @param  resource  $handle
     * @param  int<1, max>  $length
     */
    private function readBytes(mixed $handle, int $length, string $fontPath): string
    {
        $data = fread($handle, $length);

        if ($data === false || strlen($data) < $length) {
            throw new RenderFailure("Font file is truncated: {$fontPath}");
        }

        return $data;
    }

    /**
     * unpack() with the failure case turned into a RenderFailure, so callers
     * can index into the result directly.
     *
     * @return array<int, int>
     */
    private function unpackInts(string $format, string $data, string $fontPath): array
    {
        $values = unpack($format, $data);

        if ($values === false) {
            throw new RenderFailure("Failed to parse font tables: {$fontPath}");
        }

        /** @var array<int, int> $values */
        return $values;
    }
}
