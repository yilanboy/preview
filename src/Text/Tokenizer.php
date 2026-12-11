<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Text;

use Yilanboy\Preview\Exceptions\InvalidInput;

final readonly class Tokenizer
{
    private const string CJK = '\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Bopomofo}';

    private const string REGEX = '/(?:(?!['.self::CJK.'])\w\p{M}*)+|\s|\X/u';

    /**
     * Tokenize a string into the smallest units at which a line may wrap.
     *
     * Each token is one unbreakable chunk for LineWrapper::wrap():
     *  - Non-CJK word characters (Latin, accented letters, Cyrillic, digits, underscores)
     *    group into whole words (wrap between words).
     *  - CJK scripts (Han, Hiragana, Katakana, Hangul, Bopomofo) split per grapheme
     *    cluster, since these scripts may wrap between any two characters.
     *  - Whitespace and other grapheme clusters (punctuation, emoji) each become a single token.
     *
     * @return list<string>
     */
    public function tokenize(string $input): array
    {
        // Normalize line endings (CRLF and bare CR → LF) and strip surrounding
        // whitespace, so wrapping never yields leading or trailing empty lines.
        $input = trim(str_replace(["\r\n", "\r"], "\n", $input));

        $matches = null;

        if (preg_match_all(self::REGEX, $input, $matches) === false) {
            throw new InvalidInput('Input text is not valid UTF-8');
        }

        return $matches[0];
    }
}
