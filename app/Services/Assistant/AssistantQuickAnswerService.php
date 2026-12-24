<?php

namespace App\Services\Assistant;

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
    private const SALES_TOPICS = ['sales', 'average_sale', 'best_day', 'worst_day', 'compare'];

    /** Topics that read a pattern from many sales, so they need weeks of records. */
    private const PATTERNS = ['busy_days', 'busy_hours'];

    /** A short "yes" with nothing else in it. */
    private const ACCEPTS = '/^(?:(?:yes|yeah|yep|yup|sure|ok|okay|please|go ahead|go|do it|do|check it|check|show me|show it|that|it|would help|great|good idea|thanks?|oo|opo|sige|cge|palihug|palihog|paki|nga|lang|na|po|ana|tan awa|tingnan mo) ?)+$/u';

    /** Topics that only exist as "right now", so a past period cannot be answered from them. */
    private const CURRENT_ONLY = ['price_extremes', 'out_of_stock', 'discount_ideas', 'inventory', 'low_stock', 'unpaid', 'unpaid_items', 'slow_movers', 'overview', 'activity'];

    /** Rankings can also cover everything recorded so far. */
    private const RANKINGS = ['best_sellers', 'top_earners', 'top_categories'];

    /** What a casual reply may offer to look up. */
    private const OFFERABLE = ['best_sellers', 'top_earners', 'top_categories', 'slow_movers', 'low_stock', 'unpaid_items', 'unpaid', 'compare', 'sales', 'inventory'];

    private const COMBINABLE = ['sales', 'inventory', 'low_stock', 'unpaid', 'best_sellers'];

    private const REGISTRY_PERIODS = ['today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month', 'this_year', 'last_year'];

    /** Words that ask for more detail about the unpaid sales without naming a customer, date or other filter. */
    private const DETAIL_WORDS = ['list', 'specific', 'specifically', 'exact', 'exactly', 'detail', 'details', 'detailed', 'breakdown', 'not', 'u', 'said', 'saying', 'told'];

    /** "Be specific" or "what items in 600?" right after an unpaid answer. */
    private const ASKS_FOR_ITEMS = '/^(?:(?:you|u|just|say|said|so|and|but|ok|okay|please|pls|can|could|be|more|show|tell|give|me|the|a|bit|\d+|pesos?) )*(?:specific|specifically|details?|detailed|breakdown|(?:what|which|unsa|unsang|unsay|ano|anong|alin|aling) (?:(?:are|is|the|mga|nga|na|ang|ba) )*(?:items?|products?|produkto|butang|paninda))(?: (?:please|pls|are|is|they|those|that|it|them|in|of|for|on|the|there|\d+|pesos?|man|ba|ana|iyon|yan|total))*$/u';

    /** "Low sales this week" asks how the period compares with the one before it. */
    private const WEAK_SALES = ['low', 'slow', 'weak', 'bad', 'poor', 'hinay', 'gamay', 'mahina', 'matumal', 'mababa'];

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

            if (preg_match(self::ACCEPTS, $fullText) === 1) {
                return $this->compose([...$offer, 'other_period' => null], $parsed, $now, $language);
            }
        }

        // The online chat ends an unpaid total by offering its items; "yes" accepts that.
        if (! isset($context['quick']) && ($context['intent'] ?? null) === 'unpaid_summary' && preg_match(self::ACCEPTS, $fullText) === 1
            && preg_match('/(?:^| )(?:yes|yeah|yep|yup|sure|go ahead|show|oo|opo|sige|cge)(?: |$)/u', $fullText) === 1) {
            return $this->compose(['topic' => 'unpaid_items', 'period' => null, 'other_period' => null], $parsed, $now, $language);
        }

        // "Sure, check it" with nothing said before has nothing to refer to.
        if (array_filter(array_intersect_key($context ?? [], array_flip(['chat_history', 'pending', 'intent', 'quick', 'offer', 'chat_topic']))) === []
            && preg_match('/ (?:check|show|tan awa|tingnan) /u', ' '.$fullText.' ') === 1 && preg_match(self::ACCEPTS, $fullText) === 1) {
            return $this->result('social', $this->writer->askWhatToCheck(), $language, suggestions: $this->writer->suggestions('social', null));
        }

        $intent = $this->followsUpWithWhy($fullText, $context)
            ? ['topic' => 'sales_reasons', 'period' => null, 'other_period' => null] : $this->resolve($parsed, $turn, $context);

        // A sales channel can narrow sales figures only; nothing else is recorded per channel.
        $this->channel = $parsed['channel'];
        if ($intent === null || ($this->channel !== null && ($this->channel === 'several' || ! in_array($intent['topic'], [...self::SALES_TOPICS, ...self::PATTERNS], true)))) {
            return null;
        }

        $this->writer->onlyChannel($this->channel);

        return $this->compose($intent, $parsed, $now, $language);
    }

    /**
     * In a chat that is already going, only Gemini knows what "how many are left?" refers to, so a quick
     * answer is kept just for a suggested question, app steps, and records that never leave this server.
     *
     * @param  array<string, mixed>  $answer
     * @param  array<string, mixed>|null  $context
     */
    public function leavesToChat(string $turn, array $answer, ?array $context): bool
    {
        $isGuide = isset($answer['link']) && $answer['status'] !== 'answered';
        $staysLocal = in_array($answer['visit_context']['intent'] ?? null, ['current_activity', 'stock_adjustments', 'damaged_adjustments'], true);

        return ($context['transcript'] ?? []) !== [] && ! $isGuide && ! $staysLocal && ! $this->writer->isSuggestion($turn);
    }

    /**
     * Turn the recognized words, plus the previous topic for short follow-ups, into one request.
     *
     * @param  array{topics: list<string>, periods: list<string>, language: string, residue: list<string>, text: string, advice: bool, wants_price: bool, channel: ?string, price: array{min: ?int, max: ?int}|null}  $parsed
     * @param  array<string, mixed>|null  $context
     * @return array{topic: string, period: ?string, other_period: ?string, topics?: list<string>, products?: Collection<int, Product>, name?: string, price?: array{min: ?int, max: ?int}}|null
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

        if (in_array('not_recorded', $topics, true)) {
            return ['topic' => 'not_recorded', 'period' => null, 'other_period' => null];
        }

        if (in_array('forecast', $topics, true)) {
            return ['topic' => 'forecast', 'period' => null, 'other_period' => null];
        }

        if ($parsed['price'] !== null) {
            return $this->resolvePriceRange($parsed, $previous);
        }

        // "Compare with last month" names only the older period; the current one is the other side.
        if (in_array('compare', $topics, true) && $otherPeriod === null) {
            $otherPeriod = ['yesterday' => 'today', 'last_week' => 'this_week', 'last_month' => 'this_month', 'last_year' => 'this_year'][$period ?? ''] ?? null;

            if ($otherPeriod === null && str_starts_with($period ?? '', 'month:') && ! $this->facts->window($period, $this->now)['running']) {
                $otherPeriod = 'this_month';
            }
        }

        if ($otherPeriod !== null && $period !== 'all_time' && $otherPeriod !== 'all_time'
            && $this->facts->window($otherPeriod, $this->now)['start']->greaterThan($this->facts->window($period, $this->now)['start'])) {
            [$period, $otherPeriod] = [$otherPeriod, $period];
        }

        if ($topics === ['unpaid'] && $parsed['periods'] === [] && $parsed['residue'] !== [] && array_diff($parsed['residue'], ['since', 'when', 'long', 'oldest', 'overdue', 'late', 'old', 'kanus', 'kailan']) === []) {
            return ['topic' => 'unpaid_dates', 'period' => null, 'other_period' => null];
        }

        if ($this->asksForUnpaidItems($parsed, $previous)) {
            return ['topic' => 'unpaid_items', 'period' => null, 'other_period' => null];
        }

        if ($topics === ['sales'] && $parsed['residue'] !== [] && array_diff($parsed['residue'], self::WEAK_SALES) === [] && ! $parsed['advice'] && $otherPeriod === null && $period !== 'all_time') {
            return ['topic' => 'compare', 'period' => $period ?? 'this_month', 'other_period' => null];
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

            if (count($specific) === 1 && in_array($specific[0], ['average_sale', 'best_day', 'worst_day', 'busy_days', 'busy_hours', 'sold_list', 'compare', 'sales_reasons', 'profit', 'activity', 'overview'], true)) {
                $topics = $specific;
            } elseif ($specific === ['overview', 'compare'] && $period !== null) {
                // "How's business compared to October?" compares the sales.
                $topics = ['compare'];
            } elseif ($specific === ['low_stock', 'inventory'] || $specific === ['slow_movers', 'inventory'] || $specific === ['adjustments', 'inventory']
                || $specific === ['damaged', 'adjustments'] || $specific === ['damaged', 'inventory'] || $specific === ['best_sellers', 'inventory']
                || $specific === ['out_of_stock', 'inventory'] || $specific === ['new_products', 'inventory'] || $specific === ['sold_list', 'inventory']) {
                $topics = [$specific[0]];
            } elseif (count($topics) <= 3 && array_diff($topics, self::COMBINABLE) === [] && $otherPeriod === null
                && (in_array($period, [null, 'today'], true) || array_diff($topics, ['sales', 'best_sellers']) === [])) {
                return ['topic' => 'combined', 'topics' => $topics, 'period' => $period, 'other_period' => null];
            } else {
                return null;
            }
        }

        $topic = $topics[0];

        // One short period cannot show a weekly pattern, so its strongest day is the closest answer.
        if ($topic === 'busy_days' && $period !== null && $period !== 'all_time' && $otherPeriod === null) {
            $window = $this->facts->window($period, $this->now);
            $topic = $window['start']->diffInDays($window['end']) < 14 ? 'best_day' : $topic;
        }

        // "How many sold last month?" right after a product answer is still about that product.
        if (in_array($topic, ['sales', 'units_sold'], true) && $previous['products'] !== null && $otherPeriod === null && $period !== 'all_time'
            && preg_match('/ (?:how many|pila|pilay|ilan|ilang)(?: \pL+){0,3} (?:sold|nahalin|halin|nabenta) /u', ' '.$parsed['text'].' ') === 1) {
            return ['topic' => 'product_sales', 'period' => $period ?? 'last_30_days', 'other_period' => null, 'products' => $previous['products']];
        }

        // "Total sales" in reply to "what would you like to know for this week?" is about this week.
        if ($previous['topic'] === 'store' && $period === null && $previous['period'] !== null && in_array($topic, ['sales', 'units_sold', 'sold_list', 'best_day', 'worst_day', 'average_sale', ...self::RANKINGS], true)) {
            $period = $previous['period'];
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
     * The products in unpaid sales, asked for directly or as "be specific" after an unpaid answer.
     *
     * @param  array{topics: list<string>, periods: list<string>, residue: list<string>, text: string, channel: ?string}  $parsed
     * @param  array{topic: ?string, period: ?string, products: ?Collection<int, Product>}  $previous
     */
    private function asksForUnpaidItems(array $parsed, array $previous): bool
    {
        if (array_diff($parsed['periods'], ['today']) !== [] || $parsed['channel'] !== null) {
            return false;
        }

        $isDetail = array_diff($parsed['residue'], self::DETAIL_WORDS) === [];

        return match (true) {
            in_array('unpaid_items', $parsed['topics'], true) => $isDetail && array_diff($parsed['topics'], ['unpaid_items', 'unpaid']) === [],
            $parsed['topics'] === ['unpaid'] => $isDetail && $parsed['residue'] !== [],
            default => in_array($previous['topic'], ['unpaid', 'unpaid_items', 'unpaid_dates'], true) && preg_match(self::ASKS_FOR_ITEMS, $parsed['text']) === 1,
        };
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
            in_array($previous['topic'], ['sales', 'average_sale', 'best_day', 'worst_day', 'units_sold', 'sold_list', 'new_products', ...self::PATTERNS, ...self::RANKINGS], true) => $otherPeriod === null
                ? ['topic' => $previous['topic'], 'period' => $period, 'other_period' => null] : null,
            in_array($previous['topic'], ['compare', 'overview', 'store'], true) => ['topic' => 'sales', 'period' => $period, 'other_period' => $otherPeriod],
            default => null,
        };
    }

    /**
     * "Dresses under 300": a price limit, with or without a product or category name.
     *
     * @param  array{topics: list<string>, periods: list<string>, residue: list<string>, advice: bool, channel: ?string, price: array{min: ?int, max: ?int}|null}  $parsed
     * @param  array{topic: ?string, period: ?string, products: ?Collection<int, Product>}  $previous
     * @return array{topic: string, period: ?string, other_period: ?string, price: array{min: ?int, max: ?int}, products?: Collection<int, Product>, name?: string}|null
     */
    private function resolvePriceRange(array $parsed, array $previous): ?array
    {
        if (array_diff($parsed['topics'], ['inventory']) !== [] || $parsed['advice'] || array_diff($parsed['periods'], ['today']) !== []) {
            return null;
        }

        $words = array_values(array_diff($parsed['residue'], ['category', 'available', 'remaining', 'price', 'prices', 'presyo', 'priced', 'carry', 'natira', 'natitira']));
        $intent = ['topic' => 'price_range', 'period' => null, 'other_period' => null, 'price' => $parsed['price']];

        if ($words === []) {
            // "How about under 500?" is still about the dresses in the previous question.
            $continues = $previous['products'] !== null && $parsed['topics'] === [] && preg_match('/^(?:and|how about|what about|then|eh|unsa man|paano kung) /u', $parsed['text']) === 1;

            return $continues ? [...$intent, 'products' => $previous['products']] : $intent;
        }

        $products = $this->facts->findProducts($this->parser->inRecordWords($words));

        return $products->isEmpty() ? null : [...$intent, 'products' => $products, 'name' => implode(' ', $words)];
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

        $products = $this->facts->findProducts($this->parser->inRecordWords($words));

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
     * @param  array{topic: string, period: ?string, other_period: ?string, topics?: list<string>, products?: Collection<int, Product>, name?: string, price?: array{min: ?int, max: ?int}}  $intent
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

        $month = $this->facts->window($period === null || $period === 'all_time' ? 'this_month' : $period, $now);
        $recent = $this->facts->window($period === null || $period === 'all_time' ? 'last_90_days' : $period, $now);

        [$message, $source] = match ($topic) {
            'sales' => [$this->salesMessage($period, $intent['other_period'], $now), 'sales'],
            'compare' => [$this->compareMessage($period, $intent['other_period'], $now), 'sales'],
            'average_sale' => [$this->writer->averageSale($period ?? 'this_month', $this->facts->window($period ?? 'this_month', $now), $this->facts->sales($this->facts->window($period ?? 'this_month', $now), $this->channel)), 'sales'],
            'best_day' => [$this->writer->bestDay($period ?? 'this_month', $this->facts->window($period ?? 'this_month', $now), $this->facts->bestDay($this->facts->window($period ?? 'this_month', $now), $this->channel)), 'sales'],
            'worst_day' => [$this->writer->worstDay($period ?? 'this_month', $month, $this->facts->bestDay($month, $this->channel, lowest: true)), 'sales'],
            'busy_days' => [$this->writer->busyDays($this->facts->byWeekday($recent, $this->channel), preg_match('/ (?:weekends?|weekdays?) /u', ' '.$parsed['text'].' ') === 1 && ! str_contains($parsed['text'], 'busiest weekday')), 'sales'],
            'busy_hours' => [$this->writer->busyHours($recent, $this->facts->busyHours($recent, $this->channel)), 'sales'],
            'sold_list' => [$this->writer->soldList($period ?? 'this_month', $month, $this->facts->unitsSold($month), $this->facts->topEarners($month, limit: 200)), 'sales'],
            'forecast' => [$this->writer->forecast($month, $this->facts->sales($month)), 'sales'],
            'new_products' => [$this->writer->newProducts($period, $period === null ? null : $month, $this->facts->newProducts($period === null ? null : $month)), 'products'],
            'out_of_stock' => [$this->writer->outOfStock(array_values(array_filter($this->facts->lowStock($now), fn (array $product): bool => $product['quantity'] <= 0))), 'products'],
            'price_range' => [$this->writer->withinPrice($this->facts->withinPrice($intent['price'], $intent['products'] ?? null), $intent['price'], $intent['name'] ?? null,
                isset($intent['products']) && $intent['price']['max'] !== null ? $this->facts->withinPrice(['min' => $intent['price']['max'], 'max' => null], $intent['products'])->first() : null), 'products'],
            'unpaid_dates' => [$this->writer->unpaid($this->facts->unpaid()).' '.$this->writer->unpaidDates(), 'unpaid'],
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
            'unpaid_items' => [$this->writer->unpaidItems($this->facts->unpaidItems(), $this->facts->unpaid()), 'unpaid'],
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
            'not_recorded' => [$this->writer->notRecorded(), null],
            'combined' => [$this->combinedMessage($intent['topics'], $period, $now), 'overview'],
            default => [null, null],
        };

        if ($message === null) {
            return null;
        }

        return $this->result(
            in_array($topic, ['profit', 'staff_sales', 'not_recorded'], true) ? 'declined' : 'answered', $message, $language,
            topic: $topic, period: $period, source: $source, asOf: $now->toDateString(),
            products: $intent['products'] ?? null,
            suggestions: $this->writer->suggestions(['discount_ideas' => 'slow_advice', 'unpaid_dates' => 'unpaid'][$topic] ?? $topic, $period),
            link: match ($topic) {
                'staff_sales' => ['label' => 'Open Cashiers', 'url' => route('cashiers.index', absolute: false)],
                'unpaid_dates', 'unpaid_items' => ['label' => 'Open Unpaid sales', 'url' => route('unpaid.index', absolute: false)],
                default => null,
            },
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
            ($result['status'] ?? null) === 'unavailable' => $this->writer->relatedQuestions($this->parser->parse($turn, $context)['topics']),
            in_array($result['status'] ?? null, ['clarification', 'declined', 'refused', 'invalid'], true) => $this->writer->suggestions(
                array_intersect($this->parser->parse($turn, $context)['topics'], ['unpaid', 'unpaid_items']) === []
                    && preg_match('/unpaid|utang|bayad|bayr/iu', $result['message'] ?? '') !== 1 ? 'fallback' : 'unpaid_choices', null,
            ),
            default => [],
        };
    }

    /**
     * A follow-up question without the app's own jargon: "Which store measure?" becomes a question a shop owner can answer.
     *
     * @param  array<string, mixed>|null  $context
     */
    public function plainQuestion(string $turn, string $question, ?array $context = null): string
    {
        $jargon = '/\b(?:(?:store|specific|sales) )*(?:areas?|measures?|metrics?|signals?)\b|\belapsed days\b|\baggregate\b/iu';

        // Only a lone question is replaced; a longer reply may also explain what is not possible.
        if (preg_match($jargon, $question) !== 1 || preg_match('/^[^.!?\n]+\?$/u', trim($question)) !== 1) {
            return $question;
        }

        $parsed = $this->parser->parse($turn, $context);
        $this->writer->speak($parsed['language'], CarbonImmutable::now('Asia/Manila'));

        return $this->writer->askWhatTheyMean($parsed['periods'] !== []);
    }

    /**
     * What to say when the online chat did not answer in time, in the language of the question.
     *
     * @param  array<string, mixed>|null  $context
     */
    public function unavailableMessage(string $turn, ?array $context = null): string
    {
        $this->writer->speak($this->parser->language($turn, $context), CarbonImmutable::now('Asia/Manila'));

        return $this->writer->unavailable();
    }

    /**
     * What Maanyag offered to check at the end of a casual reply, so "yes, please" can be answered.
     *
     * @return array{topic: string, period: ?string}|null
     */
    public function offeredTopic(string $reply): ?array
    {
        // Either a closing question or a closing "If you want, I can check your best sellers."
        $question = preg_match('/([^.!?\n]+)\?\s*$/u', trim($reply), $match) === 1
            || preg_match('/(?:^|[.!?\n])\s*((?:if you(?: want|\'d like| like)|kung gusto|i can also)[^.!?\n]+)[.!]\s*$/iu', str_replace('’', "'", trim($reply)), $match) === 1 ? $match[1] : '';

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

        $days = (int) round($window['start']->diffInDays($window['end']));

        // "Compared to October" in the middle of this month means the same first days of October.
        if ($period === 'this_month' && str_starts_with((string) $otherPeriod, 'month:')) {
            $otherWindow['end'] = $otherWindow['end']->min($otherWindow['start']->addDays($days));
        }

        // The first days of a period say little, and a named month was asked about as a whole.
        $whole = null;
        $earlier = $isNaturalPair && $days <= 3
            ? ['this_week' => 'last_week', 'this_month' => 'last_month', 'this_year' => 'last_year'][$period] ?? null
            : ($period === 'this_month' && str_starts_with((string) $otherPeriod, 'month:') ? $otherPeriod : null);
        if ($earlier !== null) {
            $whole = ['window' => $this->facts->window($earlier, $now), 'sales' => $this->facts->sales($this->facts->window($earlier, $now), $this->channel)];
        }

        return $this->writer->comparison($period, $window, $this->facts->sales($window, $this->channel), $otherWindow, $this->facts->sales($otherWindow, $this->channel), $whole);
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
                'sales', 'compare', 'average_sale', 'best_day', 'worst_day', 'busy_days', 'busy_hours', 'sold_list', 'forecast', 'product_sales' => 'sales_summary',
                'out_of_stock' => 'low_stock',
                'inventory', 'low_stock', 'best_sellers' => $topic === 'inventory' ? 'inventory_summary' : $topic,
                'unpaid', 'unpaid_dates', 'unpaid_items' => 'unpaid_summary',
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
            'unpaid_summary' => 'unpaid',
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
