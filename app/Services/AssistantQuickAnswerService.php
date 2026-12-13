<?php

namespace App\Services;

use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Answers everyday store questions from the database at once, without a provider call.
 *
 * It answers only when the parser recognized every word of the turn. Anything else returns null
 * and continues to the normal Gemini flow. Product names and figures stay on this server.
 */
class AssistantQuickAnswerService
{
    private const SALES_TOPICS = ['sales', 'average_sale', 'best_day', 'compare'];

    /** Topics that only exist as "right now", so a past period cannot be answered from them. */
    private const CURRENT_ONLY = ['price_extremes', 'discount_ideas', 'inventory', 'low_stock', 'unpaid', 'slow_movers', 'overview', 'activity'];

    /** Rankings can also cover everything recorded so far. */
    private const RANKINGS = ['best_sellers', 'top_earners', 'top_categories'];

    /** What a casual reply may offer to look up. */
    private const OFFERABLE = ['best_sellers', 'top_earners', 'top_categories', 'slow_movers', 'low_stock', 'unpaid', 'compare', 'sales', 'inventory'];

    private const COMBINABLE = ['sales', 'inventory', 'low_stock', 'unpaid', 'best_sellers'];

    private const REGISTRY_PERIODS = ['today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month', 'this_year', 'last_year'];

    private ?string $channel = null;

    private CarbonImmutable $now;

    public function __construct(
        private AssistantQuickIntentParser $parser,
        private AssistantStoreFactsService $facts,
        private AssistantAppGuide $guide,
        private AssistantToolRegistry $toolRegistry,
        private AssistantQuickReplyWriter $writer,
    ) {}

    /**
     * @param  array<string, mixed>|null  $context  The trusted visit context from the previous turn.
     * @return array<string, mixed>|null
     */
    public function answer(string $turn, ?CarbonImmutable $now = null, ?array $context = null): ?array
    {
        $now = ($now ?? CarbonImmutable::now('Asia/Manila'))->setTimezone('Asia/Manila');
        $this->now = $now;
        $parsed = $this->parser->parse($turn, $context);
        $language = $parsed['language'];
        $this->writer->speak($language, $now);

        // In the middle of a casual chat, "thanks" and "bye" deserve a reply that remembers the chat.
        $fullText = trim($this->parser->normalize($turn));
        $closesCasualChat = ($context['chat_history'] ?? []) !== [] && ! isset($context['quick'])
            && preg_match('/(?:^| )(?:thanks?|thank you|salamat|bye|goodbye|good night|see you|paalam) ?/u', $fullText) === 1;

        if (! $closesCasualChat && ($social = $this->writer->social($fullText) ?? $this->writer->social($parsed['text'])) !== null) {
            return $this->result('social', $social['message'], $language, suggestions: $social['suggestions']);
        }

        if (($guide = $this->guide->find($parsed['text'], $language)) !== null) {
            return $this->result($guide['command'] ? 'declined' : 'social', $guide['message'], $language, link: $guide['link']);
        }

        if (($offer = $this->trustedChatOffer($context)) !== null) {
            if (preg_match('/^(?:(?:no|nope|nah|not now|not yet|never mind|dili|ayaw|hindi|huwag|wag)(?: (?:thanks?|thank you|salamat|na|sa|lang|muna|po|need|for now|it s ok|ok))*)$/u', $fullText) === 1) {
                return $this->result('social', $this->writer->declinedOffer(), $language);
            }

            if (preg_match('/^(?:(?:yes|yeah|yep|yup|sure|ok|okay|please|go ahead|go|do it|do|check it|check|show me|show it|that|it|would help|great|good idea|thanks?|oo|opo|sige|cge|palihug|palihog|paki|nga|lang|na|po|ana|tan awa|tingnan mo) ?)+$/u', $fullText) === 1) {
                return $this->compose([...$offer, 'other_period' => null], $parsed, $now, $language);
            }
        }

        $intent = $this->followsUpWithWhy($fullText, $context)
            ? ['topic' => 'sales_reasons', 'period' => null, 'other_period' => null] : $this->resolve($parsed, $turn, $context);

        // A sales channel can narrow sales figures only; nothing else is recorded per channel.
        $this->channel = $parsed['channel'];
        if ($intent === null || ($this->channel !== null && ($this->channel === 'several' || ! in_array($intent['topic'], self::SALES_TOPICS, true)))) {
            return null;
        }

        $this->writer->onlyChannel($this->channel);

        return $this->compose($intent, $parsed, $now, $language);
    }

    /**
     * Turn the recognized words, plus the previous topic for short follow-ups, into one request.
     *
     * @param  array{topics: list<string>, periods: list<string>, language: string, residue: list<string>, text: string, advice: bool, wants_price: bool, channel: ?string}  $parsed
     * @param  array<string, mixed>|null  $context
     * @return array{topic: string, period: ?string, other_period: ?string, topics?: list<string>, products?: Collection<int, Product>}|null
     */
    private function resolve(array $parsed, string $turn, ?array $context): ?array
    {
        $topics = $parsed['topics'];
        $period = $parsed['periods'][0] ?? null;
        $otherPeriod = $parsed['periods'][1] ?? null;
        $previous = $this->previous($context);

        if (count($parsed['periods']) > 2) {
            return null;
        }

        // Costs are not recorded, so this answer is the same whatever the question adds to it.
        if (in_array('profit', $topics, true)) {
            return ['topic' => 'profit', 'period' => null, 'other_period' => null];
        }

        if (in_array('staff_sales', $topics, true)) {
            return ['topic' => 'staff_sales', 'period' => null, 'other_period' => null];
        }

        // "Compare with last month" names only the older period; the current one is the other side.
        if (in_array('compare', $topics, true) && $otherPeriod === null) {
            $otherPeriod = ['yesterday' => 'today', 'last_week' => 'this_week', 'last_month' => 'this_month', 'last_year' => 'this_year'][$period ?? ''] ?? null;
        }

        if ($otherPeriod !== null && $period !== 'all_time' && $otherPeriod !== 'all_time'
            && $this->facts->window($otherPeriod, $this->now)['start']->greaterThan($this->facts->window($period, $this->now)['start'])) {
            [$period, $otherPeriod] = [$otherPeriod, $period];
        }

        if ($parsed['residue'] !== []) {
            return $this->resolveProducts($parsed, $turn, $period, $otherPeriod);
        }

        if ($parsed['wants_price'] && $topics === []) {
            return $previous['products'] !== null ? ['topic' => 'product', 'period' => null, 'other_period' => null, 'products' => $previous['products']] : null;
        }

        if ($parsed['advice']) {
            return array_diff($topics, ['sales', 'slow_movers', 'low_stock', 'best_sellers', 'compare', 'overview', 'inventory']) === [] && $period !== 'all_time'
                ? ['topic' => $topics === ['slow_movers'] || $topics === ['inventory'] ? 'slow_advice' : 'advice', 'period' => null, 'other_period' => null] : null;
        }

        // "How many are left?" right after a product answer is about that product.
        if ($previous['products'] !== null && $period === null && ($topics === ['inventory'] || ($topics === [] && preg_match('/ (?:left|many|nahabilin|natira) /u', ' '.$parsed['text'].' ') === 1))) {
            return ['topic' => 'product', 'period' => null, 'other_period' => null, 'products' => $previous['products']];
        }

        if ($topics === []) {
            return $this->resolveFollowUp($parsed, $previous, $period, $otherPeriod);
        }

        // "Inventory summary" is about inventory; "how is the shop" is about everything.
        if (count($topics) === 2 && in_array('overview', $topics, true) && preg_match('/ (?:stores?|shop|business|tindahan|negosyo) /u', ' '.$parsed['text'].' ') !== 1) {
            $topics = array_values(array_diff($topics, ['overview']));
        }

        // A named measure ("average sale", "best day") is more specific than the word "sales" beside it.
        if (count($topics) > 1) {
            $specific = array_values(array_diff($topics, ['sales']));

            if (count($specific) === 1 && in_array($specific[0], ['average_sale', 'best_day', 'compare', 'sales_reasons', 'profit', 'activity', 'overview'], true)) {
                $topics = $specific;
            } elseif ($specific === ['low_stock', 'inventory'] || $specific === ['slow_movers', 'inventory'] || $specific === ['adjustments', 'inventory']
                || $specific === ['damaged', 'adjustments'] || $specific === ['damaged', 'inventory'] || $specific === ['best_sellers', 'inventory']) {
                $topics = [$specific[0]];
            } elseif (count($topics) <= 3 && array_diff($topics, self::COMBINABLE) === [] && $otherPeriod === null
                && (in_array($period, [null, 'today'], true) || array_diff($topics, ['sales', 'best_sellers']) === [])) {
                return ['topic' => 'combined', 'topics' => $topics, 'period' => $period, 'other_period' => null];
            } else {
                return null;
            }
        }

        $topic = $topics[0];

        // "How many sold last month?" right after a product answer is still about that product.
        if (in_array($topic, ['sales', 'units_sold'], true) && $previous['products'] !== null && $otherPeriod === null && $period !== 'all_time'
            && preg_match('/ (?:how many|pila|pilay|ilan|ilang)(?: \pL+){0,3} (?:sold|nahalin|halin|nabenta) /u', ' '.$parsed['text'].' ') === 1) {
            return ['topic' => 'product_sales', 'period' => $period ?? 'last_30_days', 'other_period' => null, 'products' => $previous['products']];
        }

        // "Just the totals" after a sales answer keeps the period that was being discussed.
        if ($topic === 'sales' && $period === null && $this->asksForTotals($parsed['text']) && in_array($previous['topic'], self::SALES_TOPICS, true)) {
            $period = $previous['period'];
        }

        if (in_array($topic, self::CURRENT_ONLY, true) && ! in_array($period, [null, 'today'], true)) {
            return $topic === 'overview' && $otherPeriod === null && $period !== 'all_time'
                ? ['topic' => 'sales', 'period' => $period, 'other_period' => null] : null;
        }

        if ($topic === 'compare') {
            $period ??= $previous['topic'] !== null && in_array($previous['topic'], ['sales', ...self::SALES_TOPICS], true) ? $previous['period'] : null;
            $namesSales = in_array('sales', $parsed['topics'], true) || $parsed['periods'] !== [] || in_array($previous['topic'], self::SALES_TOPICS, true);

            return $namesSales && $period !== 'all_time' && $otherPeriod !== 'all_time'
                ? ['topic' => 'compare', 'period' => $period ?? 'this_month', 'other_period' => $otherPeriod] : null;
        }

        if ($otherPeriod !== null && $topic !== 'sales') {
            return null;
        }

        if ($period === 'all_time' && ! in_array($topic, self::RANKINGS, true)) {
            return null;
        }

        if ($topic === 'sales_reasons' && ! in_array($period, [null, 'this_month'], true)) {
            return null;
        }

        return ['topic' => $topic, 'period' => $period, 'other_period' => $otherPeriod];
    }

    /**
     * A turn that names only a period, such as "how about last month?".
     *
     * @param  array{periods: list<string>, text: string}  $parsed
     * @param  array{topic: ?string, period: ?string, products: ?Collection<int, Product>}  $previous
     * @return array{topic: string, period: ?string, other_period: ?string, products?: Collection<int, Product>}|null
     */
    private function resolveFollowUp(array $parsed, array $previous, ?string $period, ?string $otherPeriod): ?array
    {
        if ($period === null && $this->asksForTotals($parsed['text']) && in_array($previous['topic'], self::SALES_TOPICS, true)) {
            return ['topic' => 'sales', 'period' => $previous['period'], 'other_period' => null];
        }

        if ($period === null || $period === 'all_time' && ! in_array($previous['topic'], self::RANKINGS, true)) {
            return null;
        }

        // Without an earlier topic, only a bare period counts; a longer sentence could mean anything.
        if ($previous['topic'] === null) {
            return null;
        }

        if ($previous['topic'] === 'product' && $previous['products'] !== null) {
            return ['topic' => 'product_sales', 'period' => $period, 'other_period' => null, 'products' => $previous['products']];
        }

        return match (true) {
            in_array($previous['topic'], ['sales', 'average_sale', 'best_day', 'units_sold', ...self::RANKINGS], true) => $otherPeriod === null
                ? ['topic' => $previous['topic'], 'period' => $period, 'other_period' => null] : null,
            in_array($previous['topic'], ['compare', 'overview', 'store'], true) => ['topic' => 'sales', 'period' => $period, 'other_period' => $otherPeriod],
            default => null,
        };
    }

    /**
     * The words left over may name a product or a category. Every one of them has to match.
     *
     * @param  array{topics: list<string>, periods: list<string>, residue: list<string>, text: string, advice: bool, wants_price: bool, channel: ?string}  $parsed
     * @return array{topic: string, period: ?string, other_period: ?string, products?: Collection<int, Product>, name?: string}|null
     */
    private function resolveProducts(array $parsed, string $turn, ?string $period, ?string $otherPeriod): ?array
    {
        $allowed = array_diff($parsed['topics'], ['inventory', 'sales', 'low_stock', 'best_sellers', 'slow_movers']);

        if ($allowed !== [] || $parsed['advice'] || $otherPeriod !== null || $period === 'all_time') {
            return null;
        }

        $words = $this->parser->productWords($turn);
        $words = in_array('low_stock', $parsed['topics'], true) ? array_values(array_diff($parsed['residue'], ['category'])) : $words;

        // Every unrecognized word must be part of the product name, or a filter would be dropped.
        if ($words === [] || array_diff($parsed['residue'], [...$words, 'category', 'price', 'prices', 'cost', 'costs', 'presyo', 'left', 'available', 'remaining', 'carry', 'natira', 'natitira']) !== []) {
            return null;
        }

        $products = $this->facts->findProducts($words);

        if ($products->isEmpty()) {
            return null;
        }

        if (in_array('low_stock', $parsed['topics'], true)) {
            return $period === null ? ['topic' => 'low_stock', 'period' => null, 'other_period' => null, 'products' => $products, 'name' => implode(' ', $words)] : null;
        }

        if (in_array('sales', $parsed['topics'], true) || ($period !== null && $period !== 'today')) {
            return ['topic' => 'product_sales', 'period' => $period ?? 'last_30_days', 'other_period' => null, 'products' => $products, 'name' => implode(' ', $words)];
        }

        return array_intersect($parsed['topics'], ['best_sellers', 'slow_movers']) === []
            ? ['topic' => 'product', 'period' => null, 'other_period' => null, 'products' => $products, 'name' => implode(' ', $words)] : null;
    }

    /**
     * @param  array{topic: string, period: ?string, other_period: ?string, topics?: list<string>, products?: Collection<int, Product>, name?: string}  $intent
     * @param  array{topics: list<string>, text: string, wants_price: bool}  $parsed
     * @return array<string, mixed>|null
     */
    private function compose(array $intent, array $parsed, CarbonImmutable $now, string $language): ?array
    {
        $topic = $intent['topic'];
        $period = $intent['period'];

        if (in_array($topic, ['activity', 'adjustments', 'damaged'], true)) {
            return $this->fromRegistry($topic, $period, $now, $language);
        }

        [$message, $source] = match ($topic) {
            'sales' => [$this->salesMessage($period, $intent['other_period'], $now), 'sales'],
            'compare' => [$this->compareMessage($period, $intent['other_period'], $now), 'sales'],
            'average_sale' => [$this->writer->averageSale($period ?? 'this_month', $this->facts->window($period ?? 'this_month', $now), $this->facts->sales($this->facts->window($period ?? 'this_month', $now), $this->channel)), 'sales'],
            'best_day' => [$this->writer->bestDay($period ?? 'this_month', $this->facts->window($period ?? 'this_month', $now), $this->facts->bestDay($this->facts->window($period ?? 'this_month', $now), $this->channel)), 'sales'],
            'best_sellers' => [$this->bestSellersMessage($period, $now, preg_match('/ (?:top|best) (?:3|three) /u', ' '.$parsed['text'].' ') === 1 ? 3 : 5), 'best_sellers'],
            'slow_movers' => [$this->writer->slowMovers($this->facts->slowMovers($now)), 'products'],
            'top_earners', 'top_categories' => [$this->topEarnersMessage($period, $now, $topic === 'top_categories'), 'sales'],
            'units_sold' => [$this->writer->unitsSold($period ?? 'this_month', $this->facts->window($period ?? 'this_month', $now), $this->facts->unitsSold($this->facts->window($period ?? 'this_month', $now))), 'sales'],
            'price_extremes' => [$this->byPriceMessage($parsed['text']), 'products'],
            'staff_sales' => [$this->writer->staffSales(), null],
            'slow_advice', 'discount_ideas' => [$this->writer->slowAdvice($this->facts->slowMovers($now)), 'products'],
            'low_stock' => [$this->writer->lowStock($this->facts->lowStock($now, $intent['products'] ?? null), $intent['name'] ?? null), 'products'],
            'inventory' => [$this->writer->inventory($this->facts->inventory(), count($this->facts->lowStock($now))), 'products'],
            'unpaid' => [$this->writer->unpaid($this->facts->unpaid()), 'unpaid'],
            'product' => [$this->writer->products($intent['products'], $parsed['wants_price']), 'products'],
            'product_sales' => [$this->writer->productSales($intent['products'], $intent['name'] ?? null, $period, $this->facts->window($period, $now), $this->facts->productSales($intent['products'], $this->facts->window($period, $now))), 'sales'],
            'overview' => [$this->overviewMessage($now), 'overview'],
            'advice' => [$this->writer->advice($this->facts->lowStock($now), $this->facts->slowMovers($now), $this->facts->bestSellers($this->facts->window('last_30_days', $now), 1), $this->facts->unpaid()), 'overview'],
            'sales_reasons' => [$this->writer->salesReasons(
                $this->facts->window('this_month', $now), $this->facts->sales($this->facts->window('this_month', $now)),
                $this->facts->previousWindow('this_month', $now), $this->facts->sales($this->facts->previousWindow('this_month', $now)),
                $this->facts->lowStock($now), $this->facts->slowMovers($now),
            ), 'overview'],
            'profit' => [$this->writer->profit(), null],
            'combined' => [$this->combinedMessage($intent['topics'], $period, $now), 'overview'],
            default => [null, null],
        };

        if ($message === null) {
            return null;
        }

        return $this->result(
            in_array($topic, ['profit', 'staff_sales'], true) ? 'declined' : 'answered', $message, $language,
            topic: $topic, period: $period, source: $source, asOf: $now->toDateString(),
            products: $intent['products'] ?? null,
            suggestions: $this->writer->suggestions($topic === 'discount_ideas' ? 'slow_advice' : $topic, $period),
            link: $topic === 'staff_sales' ? ['label' => 'Open Cashiers', 'url' => route('cashiers.index', absolute: false)] : null,
        );
    }

    /**
     * Things to tap when a reply did not settle the question. All of them are answered here at once.
     *
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>|null  $context
     * @return list<string>
     */
    public function nextQuestions(string $turn, array $result, ?array $context = null): array
    {
        $pending = $result['visit_context']['pending'] ?? null;
        $this->writer->speak($this->parser->language($turn, $context), CarbonImmutable::now('Asia/Manila'));

        return match (true) {
            in_array($pending, ['offered_tool', 'latest_pending_sale_confirmation'], true),
            ($result['status'] ?? null) === 'general_chat' && $this->offeredTopic($result['message'] ?? '') !== null => $this->writer->confirmation(),
            in_array($pending, ['sales_goal', 'sales_period'], true) => $this->writer->suggestions('sales_choices', null),
            in_array($result['status'] ?? null, ['unavailable', 'clarification', 'declined', 'refused', 'invalid'], true) => $this->writer->suggestions('fallback', null),
            default => [],
        };
    }

    /**
     * What Maanyag offered to check at the end of a casual reply, so "yes, please" can be answered.
     *
     * @return array{topic: string, period: ?string}|null
     */
    public function offeredTopic(string $reply): ?array
    {
        $question = preg_match('/([^.!?\n]+)\?\s*$/u', trim($reply), $match) === 1 ? $match[1] : '';

        if (preg_match('/(?<!\pL)(?:check|look|see|show|pull|find|i-?check|tan-?aw|tan-?awon|susihon|tingnan|ipakita)/iu', $question) !== 1) {
            return null;
        }

        $parsed = $this->parser->parse($question);
        $topic = array_values(array_intersect($parsed['topics'], self::OFFERABLE))[0] ?? null;
        $period = count($parsed['periods']) === 1 ? $parsed['periods'][0] : null;

        if ($topic === null || (in_array($topic, self::CURRENT_ONLY, true) && ! in_array($period, [null, 'today'], true))) {
            return $topic === null ? null : ['topic' => $topic, 'period' => null];
        }

        return ['topic' => $topic, 'period' => $period === 'all_time' && ! in_array($topic, self::RANKINGS, true) ? null : $period];
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return array{topic: string, period: ?string}|null
     */
    private function trustedChatOffer(?array $context): ?array
    {
        $offer = $context['chat_offer'] ?? null;

        return is_array($offer) && in_array($offer['topic'] ?? null, self::OFFERABLE, true)
            ? ['topic' => $offer['topic'], 'period' => is_string($offer['period'] ?? null) ? $offer['period'] : null] : null;
    }

    /** @param array<string, mixed>|null $context */
    private function followsUpWithWhy(string $text, ?array $context): bool
    {
        $previous = $this->previous($context);

        return in_array($previous['topic'], [...self::SALES_TOPICS, 'sales_reasons'], true) && in_array($previous['period'], [null, 'this_month'], true)
            && preg_match('/^(?:(?:but|and|so|ok|okay) )*(?:why|ngano|nganong|bakit)(?: (?:is|are|was|were|did|it|that|this|they|so|man|kaya|ba|nga|ang|na|much|higher|lower|up|down|low|high|less|more|better|worse|bigger|smaller|mitaas|misaka|mikunhod|taas|ubos|mataas|mababa|bumaba|tumaas|go|went|drop|dropped))*$/u', $text) === 1;
    }

    private function asksForTotals(string $text): bool
    {
        return preg_match('/ (?:totals?|kabuuan|kinatibuk an) /u', ' '.$text.' ') === 1;
    }

    private function salesMessage(?string $period, ?string $otherPeriod, CarbonImmutable $now): string
    {
        if ($otherPeriod !== null) {
            return $this->compareMessage($period, $otherPeriod, $now);
        }

        if ($period === null) {
            return $this->writer->salesAtAGlance(
                $this->facts->sales($this->facts->window('today', $now), $this->channel),
                $this->facts->sales($this->facts->window('this_month', $now), $this->channel), $this->facts->window('this_month', $now),
            );
        }

        $window = $this->facts->window($period, $now);
        $previousWindow = $this->facts->previousWindow($period, $now);

        return $this->writer->sales($period, $window, $this->facts->sales($window, $this->channel), $previousWindow, $this->facts->sales($previousWindow, $this->channel));
    }

    private function compareMessage(?string $period, ?string $otherPeriod, CarbonImmutable $now): string
    {
        $period ??= 'this_month';

        // The newer period comes first. A running period is compared with the same number of earlier days.
        $window = $this->facts->window($period, $now);
        $isNaturalPair = $otherPeriod === null || in_array([$period, $otherPeriod], [['today', 'yesterday'], ['this_week', 'last_week'], ['this_month', 'last_month'], ['this_year', 'last_year']], true);
        $otherWindow = $isNaturalPair ? $this->facts->previousWindow($period, $now) : $this->facts->window($otherPeriod, $now);

        return $this->writer->comparison($period, $window, $this->facts->sales($window, $this->channel), $otherWindow, $this->facts->sales($otherWindow, $this->channel));
    }

    private function bestSellersMessage(?string $period, CarbonImmutable $now, int $limit = 5): string
    {
        $window = $period === null || $period === 'all_time' ? null : $this->facts->window($period, $now);

        return $this->writer->bestSellers($period, $window, $this->facts->bestSellers($window, $limit));
    }

    private function topEarnersMessage(?string $period, CarbonImmutable $now, bool $byCategory): string
    {
        $window = $period === null || $period === 'all_time' ? null : $this->facts->window($period, $now);

        return $this->writer->topEarners($period, $window, $this->facts->topEarners($window, $byCategory), $byCategory);
    }

    private function byPriceMessage(string $text): string
    {
        $highestFirst = preg_match('/ (?:cheapest|least expensive|lowest(?: priced?| prices?)?|pinaka ?(?:barato|mura)) /u', ' '.$text.' ') !== 1;

        return $this->writer->byPrice($this->facts->byPrice($highestFirst), $highestFirst);
    }

    private function overviewMessage(CarbonImmutable $now): string
    {
        $month = $this->facts->window('this_month', $now);
        $previous = $this->facts->previousWindow('this_month', $now);

        return $this->writer->overview(
            $this->facts->sales($this->facts->window('today', $now)),
            $month, $this->facts->sales($month), $previous, $this->facts->sales($previous),
            $this->facts->unpaid(), $this->facts->lowStock($now),
        );
    }

    /** @param list<string> $topics */
    private function combinedMessage(array $topics, ?string $period, CarbonImmutable $now): string
    {
        return implode("\n\n", array_map(fn (string $topic): string => match ($topic) {
            'sales' => $this->salesMessage($period, null, $now),
            'inventory' => $this->writer->inventory($this->facts->inventory(), count($this->facts->lowStock($now))),
            'low_stock' => $this->writer->lowStock($this->facts->lowStock($now)),
            'unpaid' => $this->writer->unpaid($this->facts->unpaid()),
            default => $this->bestSellersMessage($period, $now),
        }, $topics));
    }

    /** @return array<string, mixed>|null */
    private function fromRegistry(string $topic, ?string $period, CarbonImmutable $now, string $language): ?array
    {
        if ($topic !== 'activity' && $period !== null && ! in_array($period, self::REGISTRY_PERIODS, true)) {
            return null;
        }

        $executed = $topic === 'activity'
            ? $this->toolRegistry->execute('recent_activity', ['period' => 'today'], $now)
            : $this->toolRegistry->execute('adjustment_totals', ['kind' => $topic === 'damaged' ? 'damaged' : 'stock', ...($period === null ? [] : ['period' => $period])], $now);
        $answer = $executed['answer'];

        return [...$answer, 'suggestions' => $this->writer->suggestions($topic, $period), 'visit_context' => [
            ...$answer['visit_context'], 'recent_language' => $this->contextLanguage($language),
        ]];
    }

    /**
     * @param  Collection<int, Product>|null  $products
     * @param  list<string>  $suggestions
     * @param  array{label: string, url: string}|null  $link
     * @return array<string, mixed>
     */
    private function result(string $status, string $message, string $language, ?string $topic = null, ?string $period = null, ?string $source = null, ?string $asOf = null, ?Collection $products = null, array $suggestions = [], ?array $link = null): array
    {
        $context = ['recent_language' => $this->contextLanguage($language)];

        if ($status === 'answered' && $topic !== null) {
            $context['intent'] = match ($topic) {
                'sales', 'compare', 'average_sale', 'best_day', 'product_sales' => 'sales_summary',
                'inventory', 'low_stock', 'best_sellers' => $topic === 'inventory' ? 'inventory_summary' : $topic,
                'unpaid' => 'unpaid_summary',
                'sales_reasons' => 'store_signals',
                default => 'quick_'.$topic,
            };

            if (in_array($period, self::REGISTRY_PERIODS, true) && $context['intent'] === 'sales_summary') {
                $context['period'] = $period;
            }

            $context['quick'] = Arr::whereNotNull([
                'topic' => $topic === 'combined' ? 'overview' : $topic,
                'period' => $period,
                'products' => $products?->pluck('id')->take(30)->all(),
            ]);
        }

        return [
            'status' => $status,
            'message' => $message,
            ...($source === null ? [] : ['sources' => [['type' => match ($source) {
                'products' => 'inventory',
                'unpaid' => 'unpaid_summary',
                'overview' => 'store_overview',
                default => $source,
            }, 'label' => $this->writer->sourceLabel($source), 'as_of' => $asOf]], 'answer_type' => 'fact', 'confidence' => 'high']),
            ...($suggestions === [] ? [] : ['suggestions' => $suggestions]),
            ...($link === null ? [] : ['link' => $link]),
            'visit_context' => $context,
        ];
    }

    private function contextLanguage(string $language): string
    {
        return $language === 'tl' ? 'mixed' : $language;
    }

    /**
     * What the previous answer was about, from this service or from the Gemini flow.
     *
     * @param  array<string, mixed>|null  $context
     * @return array{topic: ?string, period: ?string, products: ?Collection<int, Product>}
     */
    private function previous(?array $context): array
    {
        $quick = is_array($context['quick'] ?? null) ? $context['quick'] : [];
        $topic = is_string($quick['topic'] ?? null) ? $quick['topic'] : match ($context['intent'] ?? null) {
            'sales_summary' => 'sales',
            'best_sellers' => 'best_sellers',
            default => null,
        };

        if ($topic === null && in_array($context['pending'] ?? null, ['sales_goal', 'sales_period', 'store_goal'], true)) {
            $topic = $context['pending'] === 'store_goal' ? 'store' : 'sales';
        }

        $ids = array_values(array_filter(is_array($quick['products'] ?? null) ? $quick['products'] : [], is_int(...)));
        $products = $ids === [] ? null : Product::query()->with('category')->where('status', 'active')->whereIn('id', $ids)->orderBy('product_name')->get();

        return [
            'topic' => $topic,
            'period' => is_string($quick['period'] ?? null) ? $quick['period'] : (is_string($context['period'] ?? null) && $context['period'] !== 'specific_date' ? $context['period'] : null),
            'products' => $products === null || $products->isEmpty() ? null : $products,
        ];
    }
}
