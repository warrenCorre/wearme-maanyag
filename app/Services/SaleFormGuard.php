<?php

namespace App\Services;

use App\Models\SalesTransaction;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Records one sale for each recording form, however many times the form arrives: a second click,
 * a second try after a lost connection, or a reload.
 */
class SaleFormGuard
{
    /**
     * @param  array<string, mixed>  $data  The validated form, with its form_key.
     * @param  array<int, array<string, mixed>>  $rows  The products and quantities on the form.
     * @param  Closure(): SalesTransaction  $record
     * @return array{sale: SalesTransaction, repeated: bool}
     */
    public function record(array $data, array $rows, User $user, Closure $record): array
    {
        $key = $data['form_key'] ?? null;

        if ($key === null) {
            return ['sale' => $record(), 'repeated' => false];
        }

        if (($sale = $this->saleOf($key)) !== null) {
            return $this->repeated($sale, $data, $rows, $user);
        }

        try {
            return ['sale' => $record(), 'repeated' => false];
        } catch (UniqueConstraintViolationException|ValidationException $exception) {
            // The same form may have been saved at this very moment, and may have taken the last item.
            if (($sale = $this->saleOf($key)) === null) {
                throw $exception;
            }

            return $this->repeated($sale, $data, $rows, $user);
        }
    }

    private function saleOf(string $key): ?SalesTransaction
    {
        return SalesTransaction::withoutGlobalScope(SalesTransaction::NOT_CANCELLED_SCOPE)->with(['items', 'unpaidPayment.entries'])->where('form_key', $key)->first();
    }

    /**
     * A used form that now holds something else, for example after pressing Back, may be a new sale or a
     * correction. The person is told which sale exists and decides; nothing is dropped silently.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{sale: SalesTransaction, repeated: bool}
     */
    private function repeated(SalesTransaction $sale, array $data, array $rows, User $user): array
    {
        $sent = collect($rows)->filter(fn (array $row): bool => filled($row['product_id'] ?? null))
            ->mapWithKeys(fn (array $row): array => [(int) $row['product_id'] => (int) $row['quantity']])->sortKeys()->all();
        $saved = $sale->items->mapWithKeys(fn ($item): array => [(int) $item->product_id => (int) $item->quantity])->sortKeys()->all();

        $isSameSale = $sale->recorded_by === $user->id
            && collect(['sale_type', 'online_platform', 'customer_name', 'customer_contact', 'delivery_address'])
                ->every(fn (string $field): bool => (string) $sale->{$field} === (string) ($data[$field] ?? ''))
            && $this->toCents($sale->unpaidPayment?->entries->where('entry_type', 'initial')->sum('amount')) === $this->toCents($data['amount_paid'] ?? 0)
            && $sent === $saved;

        if (! $isSameSale) {
            throw ValidationException::withMessages([
                'form_key' => $sale->recorded_by === $user->id
                    ? "Sale {$sale->transaction_no} was already saved from this form. Save again only if this is another sale."
                    : 'This form was already used. Check the items, then save again.',
            ]);
        }

        return ['sale' => $sale, 'repeated' => true];
    }

    private function toCents(string|int|float|null $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
