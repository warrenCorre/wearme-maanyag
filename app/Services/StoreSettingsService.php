<?php

namespace App\Services;

use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Settings that apply to the whole store. Only the Store Owner's routes may change them.
 */
class StoreSettingsService
{
    public const LOW_STOCK_THRESHOLD = 'default_low_stock_threshold';

    public const RECEIPT_MESSAGE = 'receipt_message';

    public const CLEAR_CUSTOMER_DETAILS = 'clear_customer_details';

    /** How long customer details stay on a finished sale: the number of months, or off to keep them. */
    public const CUSTOMER_DETAILS_PERIODS = ['off' => 'Off', '6' => '6 months', '12' => '1 year', '24' => '2 years'];

    /** What the store uses until the Owner chooses something else. */
    public const DEFAULTS = [
        self::LOW_STOCK_THRESHOLD => null,
        self::RECEIPT_MESSAGE => 'Thank you for shopping with us!',
        self::CLEAR_CUSTOMER_DETAILS => 'off',
    ];

    public function __construct(private StoreActivityRecorder $activities) {}

    /** The alert number filled in on a new product, or null to leave it blank. */
    public function defaultLowStockThreshold(): ?int
    {
        $value = $this->value(self::LOW_STOCK_THRESHOLD);

        return $value === null ? null : (int) $value;
    }

    public function receiptMessage(): string
    {
        return (string) $this->value(self::RECEIPT_MESSAGE);
    }

    public function clearCustomerDetails(): string
    {
        return (string) $this->value(self::CLEAR_CUSTOMER_DETAILS);
    }

    /** Null while customer details are kept, and for any value that is not one of the choices. */
    public function clearCustomerDetailsAfterMonths(): ?int
    {
        $period = $this->clearCustomerDetails();

        return $period !== 'off' && isset(self::CUSTOMER_DETAILS_PERIODS[$period]) ? (int) $period : null;
    }

    /**
     * Save the given settings and record each one that really changed. A null value goes back to the default.
     *
     * @param  array<string, int|string|null>  $settings
     */
    public function update(array $settings, User $owner): void
    {
        DB::transaction(function () use ($settings, $owner): void {
            foreach (array_intersect_key($settings, self::DEFAULTS) as $key => $value) {
                $newValue = $value === null ? self::DEFAULTS[$key] : (string) $value;

                if ($newValue === $this->value($key)) {
                    continue;
                }

                $setting = StoreSetting::query()->updateOrCreate(
                    ['setting_key' => $key],
                    ['setting_value' => $newValue, 'updated_by' => $owner->id],
                );
                $this->activities->record('store_setting_changed', 'store_setting', $setting->id, $owner->id);
            }
        });
    }

    private function value(string $key): ?string
    {
        return StoreSetting::query()->where('setting_key', $key)->value('setting_value') ?? self::DEFAULTS[$key];
    }
}
