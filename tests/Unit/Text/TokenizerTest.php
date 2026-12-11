<?php

declare(strict_types=1);

use Random\Engine\Mt19937;
use Random\Randomizer;
use Yilanboy\Preview\Exceptions\InvalidInput;
use Yilanboy\Preview\Exceptions\PreviewException;
use Yilanboy\Preview\Text\Tokenizer;

it('can wrap the English sentence into words', function () {
    $tokenizer = new Tokenizer;

    expect($tokenizer->tokenize('Hello World!'))
        ->toBe(['Hello', ' ', 'World', '!']);
});

it('can wrap the Chinese sentence into character', function () {
    $tokenizer = new Tokenizer;

    expect($tokenizer->tokenize('你好世界！'))
        ->toBe(['你', '好', '世', '界', '！']);
});

it('can wrap the Japanese sentence into character', function () {
    $tokenizer = new Tokenizer;

    expect($tokenizer->tokenize('こんにちは世界！'))
        ->toBe(['こ', 'ん', 'に', 'ち', 'は', '世', '界', '！']);
});

it('can wrap Japanese prolonged sound and iteration marks into characters', function () {
    $tokenizer = new Tokenizer;

    expect($tokenizer->tokenize('コーヒー人々'))->toBe(['コ', 'ー', 'ヒ', 'ー', '人', '々']);
});

it('can wrap the Korean sentence into character', function () {
    $tokenizer = new Tokenizer;

    expect($tokenizer->tokenize('안녕하세요'))
        ->toBe(['안', '녕', '하', '세', '요']);
});

it('can wrap the Bopomofo sentence into character', function () {
    $tokenizer = new Tokenizer;

    expect($tokenizer->tokenize('ㄅㄆㄇㄈ'))->toBe(['ㄅ', 'ㄆ', 'ㄇ', 'ㄈ']);
});

it('can wrap sentence that mix English and Chinese', function () {
    $tokenizer = new Tokenizer;

    expect($tokenizer->tokenize('Hello 世界！'))
        ->toBe(['Hello', ' ', '世', '界', '！']);
});

it('separates adjacent CJK and non-CJK words without whitespace', function () {
    $tokenizer = new Tokenizer;

    expect($tokenizer->tokenize('Hello世界'))
        ->toBe(['Hello', '世', '界'])
        ->and($tokenizer->tokenize('foo_bar測試'))
        ->toBe(['foo_bar', '測', '試']);
});

it('normalizes CRLF and bare CR newlines to LF', function () {
    $tokenizer = new Tokenizer;

    expect($tokenizer->tokenize("a\r\nb\rc"))
        ->toBe(['a', "\n", 'b', "\n", 'c']);
});

it('trims surrounding whitespace and newlines', function () {
    $tokenizer = new Tokenizer;

    expect($tokenizer->tokenize("\n  Hello  \n"))
        ->toBe(['Hello']);
});

it('returns an empty array for empty or whitespace-only input', function () {
    $tokenizer = new Tokenizer;

    expect($tokenizer->tokenize(''))->toBeEmpty()->and($tokenizer->tokenize("\n  \t  \n"))->toBeEmpty();
});

it('will keep underscores', function () {
    $tokenizer = new Tokenizer;

    expect($tokenizer->tokenize('Hello_World'))->toBe(['Hello_World']);
});

it('keeps accented Latin and Cyrillic words intact', function () {
    $tokenizer = new Tokenizer;

    expect($tokenizer->tokenize('Café résumé naïve über'))
        ->toBe(['Café', ' ', 'résumé', ' ', 'naïve', ' ', 'über'])
        ->and($tokenizer->tokenize('Привет мир'))
        ->toBe(['Привет', ' ', 'мир']);
});

it('keeps combining marks and compound emoji intact as single tokens', function () {
    $tokenizer = new Tokenizer;

    expect($tokenizer->tokenize("か\u{3099}き\u{3099}"))
        ->toBe(["か\u{3099}", "き\u{3099}"])
        ->and($tokenizer->tokenize("\u{1100}\u{1161}\u{11AB}"))
        ->toBe(["\u{1100}\u{1161}\u{11AB}"])
        ->and($tokenizer->tokenize("Cafe\u{0301}"))
        ->toBe(["Cafe\u{0301}"])
        ->and($tokenizer->tokenize('Hi 👨‍👩‍👧‍👦🎉'))
        ->toBe(['Hi', ' ', '👨‍👩‍👧‍👦', '🎉']);
});

it('throws InvalidInput on malformed UTF-8 input', function (string $badInput) {
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    try {
        $caught = null;

        try {
            new Tokenizer()->tokenize($badInput);
        } catch (Throwable $e) {
            $caught = $e;
        }

        expect($caught)
            ->toBeInstanceOf(InvalidInput::class)
            ->toBeInstanceOf(PreviewException::class);
    } finally {
        restore_error_handler();
    }
})->with([
    'invalid single byte' => ["\xFF"],
    'incomplete sequence' => ["\xC3\x28"],
]);

it('losslessly preserves all normalized text across randomized mixed-script inputs', function () {
    $rng = new Randomizer(new Mt19937(77));
    $tokenizer = new Tokenizer;
    $chunks = [
        'Hello',
        'world_123',
        'Café',
        'Привет',
        '你',
        '好',
        '世',
        '界',
        'こ',
        'ん',
        '안',
        'ㄅ',
        '👨‍👩‍👧‍👦',
        '🎉',
        ' ',
        "\t",
        "\n",
        "\r\n",
        "\r",
    ];

    for ($trial = 0; $trial < 40; $trial++) {
        $input = '';
        $count = $rng->getInt(0, 20);

        for ($i = 0; $i < $count; $i++) {
            $input .= $chunks[$rng->getInt(0, count($chunks) - 1)];
        }

        $tokens = $tokenizer->tokenize($input);

        expect(implode('', $tokens))->toBe(trim(str_replace(["\r\n", "\r"], "\n", $input)));
    }
});
