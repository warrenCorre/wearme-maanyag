<?php

namespace App\Services\Assistant;

use DateTimeImmutable;

class AssistantVerifiedFallback
{
    /**
     * @param  array<string, mixed>  $decision
     * @param  array<string, mixed>  $context  The fresh, intent-scoped data used for the provider request.
     * @param  array<int, array{type: string, label: string, as_of: string}>  $allowedSources
     * @return array{status: 'answered', message: string, sources: array<int, array{type: string, label: string, as_of: string}>, answer_type: 'fact', confidence: 'high', visit_context: array{intent: string}}|null
     */
    public function answer(array $decision, array $context, array $allowedSources): ?array
    {
        if (count($allowedSources) !== 1) {
            return null;
        }

        $intent = $decision['intent'] ?? '';
        $bestSellerPeriod = $decision['best_sellers_period'] ?? null;
        $bestSellerPeriodLabel = $intent === 'best_sellers' && $bestSellerPeriod !== null
            ? $this->periodLabel($decision['period'] ?? null, $decision['date'] ?? null) : null;
        if ($intent === 'best_sellers' && $bestSellerPeriod !== null
            && (! in_array($bestSellerPeriod, ['today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month', 'this_year', 'last_year'], true)
                || $bestSellerPeriodLabel === null)) {
            return null;
        }

        $message = match ($intent) {
            'sales_summary' => $this->salesMessage($decision, $context['sales'] ?? []),
            'inventory_summary' => $this->inventoryMessage($context['inventory']['stats'] ?? null),
            'unpaid_summary' => $this->unpaidMessage($context['unpaid_summary'] ?? null),
            'low_stock' => $this->listMessage($intent, $context['inventory']['low_stock_products'] ?? null),
            'best_sellers' => $this->listMessage($intent, $context[$intent] ?? null, $bestSellerPeriodLabel),
            'collection_dates' => $this->listMessage($intent, $context[$intent] ?? null),
            default => null,
        };

        if ($message === null) {
            return null;
        }

        return [
            'status' => 'answered', 'message' => $message, 'sources' => $allowedSources,
            'answer_type' => 'fact', 'confidence' => 'high', 'visit_context' => ['intent' => $intent],
        ];
    }

    /** @param array<string, mixed> $decision */
    private function salesMessage(array $decision, mixed $sales): ?string
    {
        $summary = $sales['summary'] ?? null;
        $period = $decision['period'] ?? null;
        $date = $decision['date'] ?? null;
        $count = $summary['transaction_count'] ?? null;
        $total = $summary['total_sales'] ?? null;

        if (! in_array($period, ['daily', 'weekly', 'monthly', 'yearly'], true)
            || ($sales['period'] ?? null) !== $period || ($sales['date'] ?? null) !== $date
            || ! is_string($date) || ! $this->isCount($count) || ! $this->isMoney($total)) {
            return null;
        }

        $periodLabel = $this->periodLabel($period, $date);
        if ($periodLabel === null) {
            return null;
        }

        $lead = match ($period) {
            'daily' => 'On '.$periodLabel,
            'weekly' => 'For '.$periodLabel,
            default => 'In '.$periodLabel,
        };

        return $lead.', you recorded **'.$count.' '.($count === 1 ? 'sale' : 'sales').'** worth **'.$this->money($total).'**.';
    }

    private function periodLabel(mixed $period, mixed $date): ?string
    {
        if (! in_array($period, ['daily', 'weekly', 'monthly', 'yearly'], true) || ! is_string($date)) {
            return null;
        }

        $dateValue = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($dateValue === false || $dateValue->format('Y-m-d') !== $date) {
            return null;
        }

        return match ($period) {
            'daily' => $dateValue->format('F j, Y'),
            'weekly' => 'the week starting '.$dateValue->modify('-'.($dateValue->format('N') - 1).' days')->format('F j, Y'),
            'monthly' => $dateValue->format('F Y'),
            'yearly' => $dateValue->format('Y'),
        };
    }

    private function inventoryMessage(mixed $stats): ?string
    {
        $products = $stats['product_count'] ?? null;
        $units = $stats['total_units'] ?? null;
        $value = $stats['stock_value'] ?? null;

        if (! $this->isCount($products) || ! $this->isCount($units) || ! $this->isMoney($value)) {
            return null;
        }

        return sprintf(
            'You have **%d active %s** with **%d %s** in stock, worth **%s**.',
            $products, $products === 1 ? 'product' : 'products', $units, $units === 1 ? 'item' : 'items', $this->money($value),
        );
    }

    private function unpaidMessage(mixed $summary): ?string
    {
        $count = $summary['pending_transaction_count'] ?? null;
        $balance = $summary['outstanding_balance'] ?? null;

        if (! $this->isCount($count) || ! $this->isMoney($balance)) {
            return null;
        }

        if ($count === 0) {
            return 'Good news: you have **no unpaid balances** right now.';
        }

        return 'You have **'.$count.' '.($count === 1 ? 'sale' : 'sales').' with an unpaid balance**, adding up to **'.$this->money($balance).'** still to be collected.';
    }

    private function listMessage(string $intent, mixed $rows, ?string $bestSellerPeriodLabel = null): ?string
    {
        if (! is_array($rows) || ! array_is_list($rows) || count($rows) > ($intent === 'best_sellers' ? 5 : 10)) {
            return null;
        }

        if ($rows === []) {
            return match ($intent) {
                'low_stock' => 'Good news: no products are running low right now.',
                'best_sellers' => $bestSellerPeriodLabel === null
                    ? 'There are no paid sales yet, so I can\'t rank your best sellers.'
                    : 'There are no paid sales for '.$bestSellerPeriodLabel.', so I can\'t rank your best sellers.',
                'collection_dates' => 'No products have a collection date recorded yet.',
            };
        }

        $entries = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                return null;
            }

            $name = $row['product_name'] ?? null;
            if (! is_string($name) || trim($name) === '' || preg_match('/\p{C}/u', $name) !== 0) {
                return null;
            }

            $detail = match ($intent) {
                'low_stock' => $this->lowStockDetail($row),
                'best_sellers' => $this->bestSellerDetail($row),
                'collection_dates' => $this->collectionDateDetail($row['collection_date'] ?? null),
            };
            if ($detail === null) {
                return null;
            }

            $entries[] = '- **'.str_replace('*', '', trim($name)).'**: '.$detail;
        }

        $heading = match ($intent) {
            'low_stock' => 'These products are running low:',
            'best_sellers' => $bestSellerPeriodLabel === null
                ? 'Here are your best sellers (paid sales only):'
                : 'Here are your best sellers for '.$bestSellerPeriodLabel.' (paid sales only):',
            'collection_dates' => 'Here are the products with the most recent collection dates:',
        };

        return $heading."\n".implode("\n", $entries);
    }

    /** @param array<string, mixed> $row */
    private function lowStockDetail(array $row): ?string
    {
        $quantity = $row['quantity'] ?? null;
        $threshold = $row['low_stock_threshold'] ?? null;

        return $this->isCount($quantity) && $this->isCount($threshold) && $quantity <= $threshold
            ? $quantity.' left' : null;
    }

    /** @param array<string, mixed> $row */
    private function bestSellerDetail(array $row): ?string
    {
        $units = $row['units_sold'] ?? null;

        return is_int($units) && $units > 0 ? $units.' sold' : null;
    }

    private function collectionDateDetail(mixed $date): ?string
    {
        if (! is_string($date) || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date) !== 1) {
            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date ? $date : null;
    }

    private function isCount(mixed $value): bool
    {
        return is_int($value) && $value >= 0;
    }

    private function isMoney(mixed $value): bool
    {
        return is_float($value) && is_finite($value) && $value >= 0;
    }

    private function money(float $value): string
    {
        return '₱'.number_format($value, 2, '.', ',');
    }
}
