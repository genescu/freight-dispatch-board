import { expect, test } from '@playwright/test';

/**
 * No word alone on a last line, measured in the browser (not only the CSS value): every running-text block is cut
 * into its words, each word's line is read from its position, and the last line must hold at least two words.
 * A route ("Bremen → Copenhagen") is a two-part label: it may break before the arrow, never after it, so a
 * destination on a line of its own always keeps its arrow. Words break only at their own hyphen, never inside, and
 * no block runs out of its box.
 */
const BLOCKS = 'p, li, dd, td, figcaption, blockquote, .fleet__load, .fleet__driver > span:first-child';
const NO_BREAK_SPACE = '\u00a0';

type Block = { text: string; route: boolean; lines: string[][]; brokenWords: string[]; overflow: number };

test('running text never leaves a word alone on its last line', async ({ page }) => {
    await page.goto('/');
    await expect(page.locator('.card')).not.toHaveCount(0);

    const blocks: Block[] = await page.evaluate((selector) => {
        const result: Block[] = [];

        for (const element of Array.from(document.querySelectorAll<HTMLElement>(selector))) {
            // containers of other blocks (a list item holding a card) are measured through their children
            if (element.querySelector(selector) || element.getClientRects().length === 0) {
                continue;
            }
            const words: { word: string; tops: number[] }[] = [];
            const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
            for (let node = walker.nextNode(); node; node = walker.nextNode()) {
                if (node.parentElement?.closest('.visually-hidden')) {
                    continue;
                }
                // a unit = characters between ordinary spaces; a no-break space binds two words into one unit
                for (const match of (node.textContent ?? '').matchAll(/[^ \t\r\n]+/g)) {
                    const range = document.createRange();
                    range.setStart(node, match.index);
                    range.setEnd(node, match.index + match[0].length);
                    const rects = Array.from(range.getClientRects()).filter((r) => r.width > 0);
                    if (rects.length > 0) {
                        words.push({ word: match[0], tops: [...new Set(rects.map((r) => Math.round(r.top)))] });
                    }
                }
            }
            const lines: string[][] = [];
            let lineTop = Number.NEGATIVE_INFINITY;
            // a word that breaks at its own hyphen ("Saint-" / "Étienne") stands on both lines
            for (const { word, top } of words.flatMap(({ word, tops }) => tops.map((top) => ({ word, top })))) {
                if (top - lineTop > 4) {
                    lines.push([]);
                    lineTop = top;
                }
                lines[lines.length - 1].push(word);
            }
            result.push({
                text: (element.textContent ?? '').replace(/\s+/g, ' ').trim(),
                route: element.matches('.card__route'),
                lines,
                // a unit on two lines that has no hyphen to break at: a word broken inside, or a bound pair split
                brokenWords: words.filter((w) => w.tops.length > 1 && !w.word.includes('-')).map((w) => w.word),
                overflow: element.scrollWidth - element.clientWidth,
            });
        }
        return result;
    }, BLOCKS);

    expect(blocks.length, 'running-text blocks measured').toBeGreaterThan(20);

    // words on a line: units split at no-break spaces too, symbols (→, ·, /) are not words
    const wordCount = (line: string[]): number =>
        line.flatMap((unit) => unit.split(NO_BREAK_SPACE)).filter((word) => /[\p{L}\p{N}]/u.test(word)).length;
    const lonely = blocks
        .filter((b) => b.lines.length > 1)
        .filter((b) => {
            const last = b.lines[b.lines.length - 1];
            return wordCount(last) < 2 && !(b.route && last.includes('→'));
        })
        .map((b) => `${b.text} → last line "${b.lines[b.lines.length - 1].join(' ')}"`);

    expect(lonely, 'blocks whose last line holds one word alone').toEqual([]);
    expect(blocks.flatMap((b) => b.brokenWords), 'words broken inside themselves').toEqual([]);
    expect(blocks.filter((b) => b.overflow > 1).map((b) => b.text), 'blocks running out of their box').toEqual([]);
});
