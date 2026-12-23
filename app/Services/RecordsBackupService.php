<?php

namespace App\Services;

use App\Models\SaleRefund;
use App\Models\SaleRefundItem;
use App\Models\SalesTransaction;
use App\Models\SalesTransactionItem;
use App\Models\StoreActivity;
use App\Models\UnpaidPayment;
use App\Models\UnpaidPaymentEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * One month of store records as a file the Owner keeps. It is made fresh from the records each time,
 * so nothing private is stored on the server, and making it never changes or deletes a record.
 */
class RecordsBackupService
{
    public const DOWNLOADED = 'records_backup_downloaded';

    private const PAYMENT_KINDS = ['initial' => 'First payment', 'payment' => 'Payment', 'legacy' => 'Earlier payments'];

    public function __construct(private StoreActivityRecorder $activities) {}

    /**
     * Every month from the first recorded sale until now, newest first.
     *
     * @return array<string, string> Month (YYYY-MM) and its name.
     */
    public function months(): array
    {
        $current = CarbonImmutable::now('Asia/Manila')->startOfMonth();
        $firstSale = $this->sales()->min('transaction_date');
        $first = $firstSale === null ? $current : CarbonImmutable::parse($firstSale, 'UTC')->setTimezone('Asia/Manila')->startOfMonth();
        $months = [];

        for ($month = $current; $month->greaterThanOrEqualTo($first); $month = $month->subMonthNoOverflow()) {
            $months[$month->format('Y-m')] = $month->format('F Y');
        }

        return $months;
    }

    /** The name of last month when it has sales but no backup made after it ended, or null when nothing is missing. */
    public function missingMonth(): ?string
    {
        $month = CarbonImmutable::now('Asia/Manila')->startOfMonth()->subMonthNoOverflow();
        [$start, $end] = $this->window($month);

        if (! $this->sales()->where('transaction_date', '>=', $start)->where('transaction_date', '<', $end)->exists()) {
            return null;
        }

        $saved = StoreActivity::query()
            ->where('event_type', self::DOWNLOADED)
            ->where('subject_id', (int) $month->format('Ym'))
            ->where('created_at', '>=', $end)
            ->exists();

        return $saved ? null : $month->format('F Y');
    }

    public function recordDownload(CarbonImmutable $month, User $owner): void
    {
        $this->activities->record(self::DOWNLOADED, 'record_backup', (int) $month->format('Ym'), $owner->id);
    }

    /**
     * The records in the same shape as the other report files, so both formats share their look.
     *
     * @return array{title: string, period: string, compared_with: null, filter: null, points: list<string>, sections: list<array<string, mixed>>}
     */
    public function report(CarbonImmutable $month): array
    {
        [$start, $end] = $this->window($month);
        $name = $month->format('F Y');
        $sales = $this->sales()
            ->with(['items' => fn ($query) => $query->orderBy('id'), 'items.product' => fn ($query) => $query->withTrashed(), 'unpaidPayment', 'user', 'refunds'])
            ->where('transaction_date', '>=', $start)
            ->where('transaction_date', '<', $end)
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();
        $entries = UnpaidPaymentEntry::query()
            ->with(['unpaidPayment.salesTransaction' => fn ($query) => $query->withoutGlobalScope(SalesTransaction::NOT_CANCELLED_SCOPE), 'recordedBy' => fn ($query) => $query->withTrashed()])
            ->where('amount', '>', 0)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
        $refunds = SaleRefund::query()->with(['items.product', 'salesTransaction', 'refundedBy'])
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)->orderBy('created_at')->orderBy('id')->get();
        $customers = $sales->filter(fn (SalesTransaction $sale): bool => filled($sale->customer_name) || filled($sale->customer_contact) || filled($sale->delivery_address));

        return [
            'title' => 'Records backup, '.$name,
            'period' => $name,
            'compared_with' => null,
            'filter' => null,
            'points' => $this->points($sales, (float) $refunds->sum('amount'), $customers->isNotEmpty(), CarbonImmutable::now('UTC')->lessThan($end)),
            'sections' => [
                $this->salesSection($sales, $name),
                $this->itemsSection($sales, $name),
                $this->paymentsSection($entries, $name),
                $this->refundsSection($refunds, $name),
                [
                    'name' => 'backup_customers', 'title' => 'Customers',
                    'scope' => 'Details given for the sales of '.$name.'. Keep this part private',
                    'columns' => ['Sale no.', 'Name', 'Contact number', 'Address'], 'widths' => [18, 28, 20, 56],
                    'rows' => $customers->map(fn (SalesTransaction $sale): array => [
                        [$sale->transaction_no, 'text'], [$sale->customer_name ?? '-', 'text'], [$sale->customer_contact ?? '-', 'text'], [$sale->delivery_address ?? '-', 'text'],
                    ])->values()->all(),
                    'empty' => 'No customer details are kept for these sales.',
                ],
            ],
        ];
    }

    /** @return list<string> */
    private function points(Collection $sales, float $refunded, bool $hasCustomers, bool $isUnfinished): array
    {
        $counted = $sales->reject(fn (SalesTransaction $sale): bool => in_array($sale->payment_status, SalesTransaction::NOT_COUNTED, true));
        $cancelled = $sales->filter(fn (SalesTransaction $sale): bool => $this->isCancelled($sale))->count();
        $unpaid = $counted->sum(fn (SalesTransaction $sale): float => $sale->unpaidPayment?->status === 'pending' ? (float) $sale->unpaidPayment->balance : 0);

        return array_values(array_filter([
            sprintf('%s %s worth ₱%s', number_format($counted->count()), $counted->count() === 1 ? 'sale' : 'sales', number_format((float) $counted->sum('total_amount'), 2))
                .($cancelled > 0 ? sprintf(', not counting %d cancelled.', $cancelled) : '.'),
            $refunded > 0 ? sprintf('₱%s was refunded in this month.', number_format($refunded, 2)) : null,
            $unpaid > 0 ? sprintf('₱%s of it was still unpaid when this file was made.', number_format($unpaid, 2)) : null,
            $isUnfinished ? 'The month was not over yet when this file was made. Download it again after the month ends.' : null,
            $hasCustomers ? 'This file has customer names, contact numbers and addresses. Keep it private.' : null,
        ]));
    }

    /** @return array<string, mixed> */
    private function salesSection(Collection $sales, string $month): array
    {
        $counted = $sales->reject(fn (SalesTransaction $sale): bool => in_array($sale->payment_status, SalesTransaction::NOT_COUNTED, true));

        return [
            'name' => 'backup_sales', 'title' => 'Sales',
            'scope' => 'Every sale recorded in '.$month.'. Refunded items are already taken off, and cancelled sales are not counted',
            'columns' => ['Sale no.', 'Date', 'Sold through', 'Status', 'Recorded by', 'Total'], 'widths' => [18, 24, 16, 26, 24, 16],
            'rows' => $sales->map(fn (SalesTransaction $sale): array => [
                [$sale->transaction_no, 'text'],
                [$this->time($sale->transaction_date), 'datetime'],
                [$sale->sale_type === 'online' ? ($sale->online_platform ?: 'Online') : 'Walk-in', 'text'],
                [$this->status($sale), 'text'],
                [$sale->user?->name ?? '-', 'text'],
                [(float) $sale->total_amount, 'money'],
            ])->all(),
            'total' => [['Total', 'text'], ['', 'text'], ['', 'text'], ['', 'text'], ['', 'text'], [(float) $counted->sum('total_amount'), 'money']],
            'empty' => 'No sales were recorded in this month.',
        ];
    }

    /** @return array<string, mixed> */
    private function itemsSection(Collection $sales, string $month): array
    {
        $rows = [];
        $quantity = 0;
        $amount = 0.0;

        foreach ($sales as $sale) {
            $isCancelled = $this->isCancelled($sale);

            /** @var SalesTransactionItem $item */
            foreach ($sale->items as $item) {
                $rows[] = [
                    [$sale->transaction_no, 'text'], [($item->product?->product_name ?? 'Removed product').($isCancelled ? ' (cancelled sale)' : ''), 'text'],
                    [(int) $item->quantity, 'count'], [(float) $item->unit_price, 'money'], [(float) $item->subtotal, 'money'],
                ];
                $quantity += $isCancelled ? 0 : (int) $item->quantity;
                $amount += $isCancelled ? 0 : (float) $item->subtotal;
            }
        }

        return [
            'name' => 'backup_items', 'title' => 'Items sold',
            'scope' => 'The items in each sale of '.$month.'. The total does not count cancelled sales',
            'columns' => ['Sale no.', 'Product', 'Quantity', 'Unit price', 'Subtotal'], 'widths' => [18, 44, 12, 16, 16],
            'rows' => $rows,
            'total' => [['Total', 'text'], ['', 'text'], [$quantity, 'count'], ['', 'text'], [round($amount, 2), 'money']],
            'empty' => 'No items were sold in this month.',
        ];
    }

    /** @return array<string, mixed> */
    private function paymentsSection(Collection $entries, string $month): array
    {
        return [
            'name' => 'backup_payments', 'title' => 'Unpaid sale payments',
            'scope' => 'Money received in '.$month.' for sales that were first recorded as unpaid, in any month',
            'columns' => ['Sale no.', 'Received', 'Kind', 'Recorded by', 'Amount', 'Balance left'], 'widths' => [18, 24, 18, 24, 16, 16],
            'rows' => $entries->map(fn (UnpaidPaymentEntry $entry): array => [
                [$entry->unpaidPayment->salesTransaction->transaction_no, 'text'],
                [$this->time($entry->created_at), 'datetime'],
                [self::PAYMENT_KINDS[$entry->entry_type] ?? 'Payment', 'text'],
                [$entry->recordedBy?->name ?? '-', 'text'],
                [(float) $entry->amount, 'money'],
                [(float) $entry->balance_after, 'money'],
            ])->all(),
            'total' => [['Total', 'text'], ['', 'text'], ['', 'text'], ['', 'text'], [(float) $entries->sum('amount'), 'money'], ['', 'text']],
            'empty' => 'No payments for unpaid sales were received in this month.',
        ];
    }

    /** @return array<string, mixed> */
    private function refundsSection(Collection $refunds, string $month): array
    {
        return [
            'name' => 'backup_refunds', 'title' => 'Refunds',
            'scope' => 'Items that came back in '.$month.', from sales of any month',
            'columns' => ['Sale no.', 'Refunded', 'Product', 'Quantity', 'Reason', 'Back in stock', 'Refunded by', 'Amount'], 'widths' => [18, 22, 30, 11, 20, 13, 20, 14],
            'rows' => $refunds->flatMap(fn (SaleRefund $refund): array => $refund->items->map(fn (SaleRefundItem $item): array => [
                [$refund->salesTransaction->transaction_no, 'text'],
                [$this->time($refund->created_at), 'datetime'],
                [$item->product?->product_name ?? 'Removed product', 'text'],
                [$item->quantity, 'count'],
                [SaleRefund::REASONS[$refund->reason] ?? 'Other', 'text'],
                [$refund->restocked ? 'Yes' : 'No', 'text'],
                [$refund->refundedBy?->name ?? '-', 'text'],
                [(float) $item->subtotal, 'money'],
            ])->all())->all(),
            'total' => [['Total', 'text'], ['', 'text'], ['', 'text'], [(int) $refunds->sum(fn (SaleRefund $refund): int => (int) $refund->items->sum('quantity')), 'count'], ['', 'text'], ['', 'text'], ['', 'text'], [(float) $refunds->sum('amount'), 'money']],
            'empty' => 'Nothing was refunded in this month.',
        ];
    }

    private function status(SalesTransaction $sale): string
    {
        return match ($sale->payment_status) {
            'paid' => ($sale->unpaidPayment instanceof UnpaidPayment ? 'Paid later' : 'Paid').($sale->refunds->isNotEmpty() ? ', partly refunded' : ''),
            SalesTransaction::REFUNDED => 'Refunded',
            'partially_paid' => 'Partly paid',
            SalesTransaction::CANCELLED => 'Cancelled'.(isset(SalesTransaction::CANCEL_REASONS[$sale->unpaidPayment?->cancel_reason]) ? ': '.lcfirst(SalesTransaction::CANCEL_REASONS[$sale->unpaidPayment->cancel_reason]) : ''),
            default => 'Unpaid',
        };
    }

    private function isCancelled(SalesTransaction $sale): bool
    {
        return $sale->payment_status === SalesTransaction::CANCELLED;
    }

    private function time(\DateTimeInterface $time): string
    {
        return CarbonImmutable::instance($time)->setTimezone('Asia/Manila')->format('M j, Y g:i A');
    }

    /** @return Builder<SalesTransaction> Cancelled sales are part of the records too. */
    private function sales(): Builder
    {
        return SalesTransaction::query()->withoutGlobalScope(SalesTransaction::NOT_CANCELLED_SCOPE);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} The Philippine month in the stored time zone. */
    private function window(CarbonImmutable $month): array
    {
        $start = $month->shiftTimezone('Asia/Manila')->startOfMonth();

        return [$start->utc(), $start->addMonthNoOverflow()->utc()];
    }
}
