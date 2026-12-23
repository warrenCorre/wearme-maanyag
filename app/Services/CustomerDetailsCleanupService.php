<?php

namespace App\Services;

use App\Models\SalesTransaction;
use App\Models\StoreSetting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Erases the name, contact number and address on finished sales after the time the Owner chose.
 * The sale, its items, its payments and its totals always stay, and an open balance is never touched.
 */
class CustomerDetailsCleanupService
{
    public function __construct(private StoreSettingsService $settings, private StoreActivityRecorder $activities) {}

    /** How many sales would lose their customer details now. Zero while the setting is off. */
    public function count(): int
    {
        return $this->finishedSales()?->count() ?? 0;
    }

    public function clear(): int
    {
        return DB::transaction(function (): int {
            $cleared = $this->finishedSales()?->update(['customer_name' => null, 'customer_contact' => null, 'delivery_address' => null]) ?? 0;
            $setting = StoreSetting::query()->where('setting_key', StoreSettingsService::CLEAR_CUSTOMER_DETAILS)->first();

            if ($cleared > 0 && $setting?->updated_by !== null) {
                $this->activities->record('customer_details_cleared', 'store_setting', $setting->id, $setting->updated_by);
            }

            return $cleared;
        });
    }

    /** @return Builder<SalesTransaction>|null Null while the setting is off. */
    private function finishedSales(): ?Builder
    {
        $months = $this->settings->clearCustomerDetailsAfterMonths();

        if ($months === null) {
            return null;
        }

        $cutoff = CarbonImmutable::now('Asia/Manila')->subMonthsNoOverflow($months)->utc();
        $closedBefore = fn (string $status, string $column): \Closure => fn (Builder $payment) => $payment->where('status', $status)->where($column, '<', $cutoff);

        return SalesTransaction::query()
            ->withoutGlobalScope(SalesTransaction::NOT_CANCELLED_SCOPE)
            ->where(fn (Builder $sale) => $sale->whereNotNull('customer_name')->orWhereNotNull('customer_contact')->orWhereNotNull('delivery_address'))
            ->where(fn (Builder $sale) => $sale
                ->where(fn (Builder $refunded) => $refunded->where('payment_status', SalesTransaction::REFUNDED)->whereDoesntHave('refunds', fn (Builder $refund) => $refund->where('created_at', '>=', $cutoff)))
                ->orWhere(fn (Builder $paid) => $paid->where('payment_status', 'paid')->where('transaction_date', '<', $cutoff)->whereDoesntHave('unpaidPayment'))
                ->orWhere(fn (Builder $settled) => $settled->where('payment_status', 'paid')->whereHas('unpaidPayment', $closedBefore('settled', 'payment_date')))
                ->orWhere(fn (Builder $cancelled) => $cancelled->where('payment_status', SalesTransaction::CANCELLED)->whereHas('unpaidPayment', $closedBefore(SalesTransaction::CANCELLED, 'cancelled_at'))));
    }
}
