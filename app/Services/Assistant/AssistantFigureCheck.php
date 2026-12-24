<?php

namespace App\Services\Assistant;

/**
 * Checks that the figures in a chat reply come from the store records or from the chat itself.
 *
 * Plain arithmetic on money ("₱300 more", "₱900 for both") and everyday numbers that are not store
 * figures ("3 ideas", "20% off", "post at 7 PM") are allowed.
 */
class AssistantFigureCheck
{
    /** Words that turn a small number into a claim about the store. */
    private const STORE_UNITS = 'left|sold|pieces?|pcs|units?|sales?|stocks?|items?|products?|transactions?|orders?|customers?|buyers?|unpaid|balances?|available|remaining|buok|nabilin|nahalin|nabenta|natira|natitira|piraso|produkto';

    /**
     * Numbers written as words ("baynte-kuwatro", "twenty-four") cannot be compared with the records, and the
     * model gets them wrong in Cebuano and Tagalog, so they are sent back to be written in digits.
     */
    private const SPELLED_NUMBER = '/(?<!\pL)(?:b[ae][iy]?nte|tr[ae][iy]?nta|kwarenta|kuwarenta|singkwenta|singkuwenta|sais[ei]nta|set[ei]nta|uts[ei]nta|otsenta|nobenta|dalawampu|tatlumpu|apatnapu|limampu|kawhaan|katloan|kap-?atan|kalim-?an|twenty|thirty|forty|fifty|sixty|seventy|eighty|ninety)(?:[\s-]*(?:y|\'t|t)?[\s-]*(?:uno|dos|tres|k[uw]+atro|kwatro|singko|sais|s[iy]+ete|otso|nuwebe|nueve|isa|dalawa|tatlo|apat|lima|anim|pito|walo|siyam|one|two|three|four|five|six|seven|eight|nine)(?!\pL))?/iu';

    /** Small numbers in words, which printed notes must also write in digits. */
    private const SMALL_NUMBER_WORD = '/(?<!\pL)(?:two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|duha|tulo|upat|lima|unom|pito|walo|siyam|napulo|dalawa(?:ng)?|tatlo(?:ng)?|apat|limang|anim|pitong|walong|sampu(?:ng)?)(?!\pL)/iu';

    private const PRICE_IDEA = '/(?:off|discount|discounted|less|markdown|mark down|promo|tawad|bawas)/iu';

    /**
     * The first few figures that are not supported, or an empty list when the reply is fine.
     *
     * @param  list<array<string, mixed>>  $facts  Results of the lookups made for this reply.
     * @param  list<string>  $chat  Text already in the chat, including the current question.
     * @return list<string>
     */
    public function unsupported(string $reply, array $facts, array $chat): array
    {
        $factNumbers = $this->numbersIn(json_encode($facts, JSON_UNESCAPED_UNICODE) ?: '');
        $known = [...$factNumbers, ...$this->numbersIn(implode("\n", $chat))];
        $unsupported = [];
        // "1. First idea" numbers a list, it is not a figure.
        $text = preg_replace('/^\s*\d{1,2}[.)]\s/mu', '', $reply) ?? $reply;

        preg_match_all('/(?<money>₱\s?|\bPHP\s?|\bP(?=\d))?(?<!\d)(?<number>\d[\d,]*(?:\.\d+)?)(?<percent>\s?%)?/u', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        foreach ($matches as $match) {
            $value = (float) str_replace(',', '', $match['number'][0]);
            $isMoney = ($match['money'][0] ?? '') !== '';
            $isPercent = ($match['percent'][0] ?? '') !== '';
            $after = mb_strcut($text, $match[0][1] + strlen($match[0][0]), 40);
            $before = mb_strcut($text, max(0, $match[0][1] - 40), min(40, $match[0][1]));

            $isSupported = match (true) {
                $this->contains($known, $value) => true,
                $isPercent => $this->contains(array_map(round(...), $known), $value) || $this->isShareOf($known, $value) || preg_match(self::PRICE_IDEA, $before.$after) === 1,
                $isMoney => $this->isArithmeticOn($known, $value),
                default => preg_match('/^\s?(?:am|pm)\b/iu', $after) === 1
                    || ($value <= 10 && preg_match('/^(?:\s|\*)*(?:\pL+\s){0,2}(?:'.self::STORE_UNITS.')\b/iu', $after) !== 1),
            };

            if (! $isSupported) {
                $unsupported[] = trim($match[0][0]);
            }
        }

        preg_match_all(self::SPELLED_NUMBER, $text, $spelled);

        return array_slice(array_values(array_unique([...$unsupported, ...array_map(trim(...), $spelled[0])])), 0, 5);
    }

    /**
     * The strict check for text that is printed in a file: every number must stand in the given figures.
     * No arithmetic, no rounding of amounts and no numbers of the writer's own.
     *
     * @return list<string>
     */
    public function notIn(string $text, string $figures): array
    {
        $known = $this->numbersIn($figures);
        preg_match_all('/\d[\d,]*(?:\.\d+)?/u', $text, $matches);
        preg_match_all(self::SPELLED_NUMBER, $text, $spelled);
        preg_match_all(self::SMALL_NUMBER_WORD, $text, $small);
        $wrong = array_filter($matches[0], fn (string $number): bool => ! $this->contains($known, (float) str_replace(',', '', $number)));

        return array_slice(array_values(array_unique(array_map(fn (string $number): string => trim($number, ' ,'), [...$wrong, ...$spelled[0], ...$small[0]]))), 0, 5);
    }

    /** @return list<float> */
    private function numbersIn(string $text): array
    {
        preg_match_all('/\d[\d,]*(?:\.\d+)?/u', $text, $matches);

        return array_values(array_unique(array_map(fn (string $number): float => (float) str_replace(',', '', rtrim($number, ',')), $matches[0])));
    }

    /** @param list<float> $numbers */
    private function contains(array $numbers, float $value): bool
    {
        foreach ($numbers as $number) {
            if (abs($number - $value) < 0.006) {
                return true;
            }
        }

        return false;
    }

    /**
     * A sum, a difference or a price times pieces of two known figures.
     *
     * @param  list<float>  $numbers
     */
    private function isArithmeticOn(array $numbers, float $value): bool
    {
        foreach ($numbers as $first) {
            if ($this->contains($numbers, $value - $first) || $this->contains($numbers, $value + $first)
                || ($first >= 2 && $this->contains($numbers, $value / $first))) {
                return true;
            }
        }

        return false;
    }

    /**
     * "That is 40% of this month" for two known amounts.
     *
     * @param  list<float>  $numbers
     */
    private function isShareOf(array $numbers, float $value): bool
    {
        $amounts = array_filter($numbers, fn (float $number): bool => $number >= 50);

        foreach ($amounts as $part) {
            foreach ($amounts as $whole) {
                if ($part !== $whole && abs(round(abs($part - $whole) / $whole * 100) - round($value)) < 1 || abs(round($part / $whole * 100) - round($value)) < 1) {
                    return true;
                }
            }
        }

        return false;
    }
}
