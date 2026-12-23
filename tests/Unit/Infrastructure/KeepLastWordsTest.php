<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Dispatch\Infrastructure\Http\Board\KeepLastWords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class KeepLastWordsTest extends TestCase
{
    private const string NBSP = "\u{00A0}";

    #[DataProvider('texts')]
    public function testJoinsTheLastTwoWordsOfLongEnoughTexts(?string $text, int $minWords, string $expected): void
    {
        self::assertSame($expected, KeepLastWords::join($text, $minWords));
    }

    /**
     * @return iterable<string, array{?string, int, string}>
     */
    public static function texts(): iterable
    {
        yield 'sentence' => ['Road closed after a landslide', 3, 'Road closed after a' . self::NBSP . 'landslide'];
        yield 'three words' => ['Pick up done.', 3, 'Pick up' . self::NBSP . 'done.'];
        yield 'two words below the default minimum' => ['Shipment created.', 3, 'Shipment created.'];
        yield 'two words with minimum two' => ['Le Havre', 2, 'Le' . self::NBSP . 'Havre'];
        yield 'one word' => ['Copenhagen', 2, 'Copenhagen'];
        yield 'minimum below two still needs two words' => ['Copenhagen', 1, 'Copenhagen'];
        yield 'plate' => ['FD 330', 2, 'FD' . self::NBSP . '330'];
        yield 'whitespace collapsed and trimmed' => ["  Bridge \t closed\n now  ", 3, 'Bridge closed' . self::NBSP . 'now'];
        yield 'a bound pair is one word, joined to the word before' => ['Frankfurt am' . self::NBSP . 'Main', 2, 'Frankfurt' . self::NBSP . 'am' . self::NBSP . 'Main'];
        yield 'a bound pair counts as one word' => ['to am' . self::NBSP . 'Main', 3, 'to am' . self::NBSP . 'Main'];
        yield 'empty' => ['', 2, ''];
        yield 'null' => [null, 2, ''];
    }

    public function testDefaultMinimumIsThreeWords(): void
    {
        self::assertSame('Shipment created.', KeepLastWords::join('Shipment created.'));
        self::assertSame('Pick up' . self::NBSP . 'done.', KeepLastWords::join('Pick up done.'));
    }
}
