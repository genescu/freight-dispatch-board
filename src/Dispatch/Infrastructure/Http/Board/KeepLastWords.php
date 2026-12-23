<?php

declare(strict_types=1);

namespace App\Dispatch\Infrastructure\Http\Board;

use Twig\Attribute\AsTwigFilter;

/**
 * Typography for the board: the last word of a text never stands alone on its line. CSS `text-wrap: pretty` only
 * lowers the chance (and Firefox ignores it), so the templates join the last two words with a no-break space.
 * Works the same for the page and for the Turbo Streams sent over Mercure, because both render the same templates.
 */
final class KeepLastWords
{
    private const string NO_BREAK_SPACE = "\u{00A0}";

    /**
     * Joins the last two words of a text of at least `$minWords` words with a no-break space; shorter texts stay as
     * they are. Ordinary whitespace between the words becomes one space; words already bound by a no-break space count
     * as one word, so a bound last pair is joined to the word before as well. The result is plain text, still escaped
     * by Twig.
     */
    #[AsTwigFilter('keep_last_words')]
    public static function join(?string $text, int $minWords = 3): string
    {
        $text ??= '';
        $words = \preg_split('/[ \t\r\n\f\v]+/', \trim($text, " \t\r\n\f\v"), -1, \PREG_SPLIT_NO_EMPTY);

        if ($words === false || \count($words) < \max(2, $minWords)) {
            return $text;
        }

        $last = \array_pop($words);

        return \implode(' ', $words) . self::NO_BREAK_SPACE . $last;
    }
}
