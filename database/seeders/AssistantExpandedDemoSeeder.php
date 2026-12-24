<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\User;
use App\Services\InventoryAdjustmentService;
use App\Services\SalesTransactionService;
use App\Services\StoreActivityRecorder;
use App\Services\UnpaidPaymentService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class AssistantExpandedDemoSeeder extends Seeder
{
    private const IMAGE_PATH = 'products/demo-browser-fixture.png';

    private const CATEGORY_NAMES = ['DEMO Dresses', 'DEMO Bags', 'DEMO Knitwear'];

    private const PRODUCT_CODES = ['DEMO2-DRESS', 'DEMO2-SKIRT', 'DEMO2-TOTE', 'DEMO2-BACKPACK', 'DEMO2-CARDIGAN', 'DEMO2-BEANIE'];

    private const TRANSACTION_NUMBERS = [
        'WM-DEMO2-01', 'WM-DEMO2-02', 'WM-DEMO2-03', 'WM-DEMO2-04', 'WM-DEMO2-05',
        'WM-DEMO2-06', 'WM-DEMO2-07', 'WM-DEMO2-08', 'WM-DEMO2-09', 'WM-DEMO2-10',
        'WM-DEMO2-UNPAID', 'WM-DEMO2-PARTIAL', 'WM-DEMO2-SETTLED',
    ];

    public function run(SalesTransactionService $sales, UnpaidPaymentService $unpaid, InventoryAdjustmentService $adjustments, StoreActivityRecorder $activities): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Expanded DEMO records may only be seeded in local or testing environments.');
        }

        DB::transaction(function () use ($sales, $unpaid, $adjustments, $activities): void {
            $owner = User::query()->where('role', 'store_owner')->where('status', 'active')->lockForUpdate()->sole();

            if (Category::query()->whereIn('category_name', self::CATEGORY_NAMES)->exists()
                || Product::withTrashed()->whereIn('product_code', self::PRODUCT_CODES)->exists()
                || SalesTransaction::query()->whereIn('transaction_no', self::TRANSACTION_NUMBERS)->exists()) {
                throw new RuntimeException('Expanded DEMO records already exist or are incomplete; nothing was changed.');
            }
            if (! Storage::disk('public')->exists(self::IMAGE_PATH)) {
                throw new RuntimeException('The original DEMO image is missing; nothing was changed.');
            }

            $categories = [];
            foreach (self::CATEGORY_NAMES as $name) {
                $category = Category::query()->create(['category_name' => $name, 'status' => 'active']);
                $categories[$name] = $category;
                $activities->record('category_created', 'category', $category->id, $owner->id);
            }

            $products = [];
            foreach ([
                ['DEMO2-DRESS', 'DEMO Floral Dress', 'DEMO Dresses', '650.00', 12, 4, 21],
                ['DEMO2-SKIRT', 'DEMO Pleated Skirt', 'DEMO Dresses', '320.00', 10, 3, 17],
                ['DEMO2-TOTE', 'DEMO Canvas Tote', 'DEMO Bags', '280.00', 15, 6, 14],
                ['DEMO2-BACKPACK', 'DEMO Mini Backpack', 'DEMO Bags', '450.00', 8, 3, 10],
                ['DEMO2-CARDIGAN', 'DEMO Wool Cardigan', 'DEMO Knitwear', '520.00', 9, 4, 7],
                ['DEMO2-BEANIE', 'DEMO Knit Beanie', 'DEMO Knitwear', '190.00', 12, 4, 5],
            ] as [$code, $name, $categoryName, $price, $quantity, $threshold, $daysAgo]) {
                $product = Product::query()->create([
                    'product_code' => $code,
                    'product_name' => $name,
                    'category_id' => $categories[$categoryName]->id,
                    'description' => 'Fictional product for local assistant testing only.',
                    'collection_date' => CarbonImmutable::now('Asia/Manila')->subDays($daysAgo)->toDateString(),
                    'price' => $price,
                    'quantity' => $quantity,
                    'low_stock_threshold' => $threshold,
                    'image' => self::IMAGE_PATH,
                    'status' => 'active',
                    'created_by' => $owner->id,
                    'updated_by' => $owner->id,
                ]);
                $products[$code] = $product;
                $activities->record('product_created', 'product', $product->id, $owner->id);
            }

            $paidSales = [
                [21, 'walk_in', [['DEMO2-DRESS', 1], ['DEMO2-TOTE', 1]]],
                [17, 'walk_in', [['DEMO2-SKIRT', 2]]],
                [14, 'online', [['DEMO2-CARDIGAN', 1], ['DEMO2-BEANIE', 2]]],
                [10, 'walk_in', [['DEMO2-DRESS', 2]]],
                [7, 'online', [['DEMO2-TOTE', 3]]],
                [5, 'walk_in', [['DEMO2-BACKPACK', 1], ['DEMO2-BEANIE', 1]]],
                [3, 'online', [['DEMO2-SKIRT', 1], ['DEMO2-CARDIGAN', 2]]],
                [2, 'walk_in', [['DEMO2-DRESS', 1], ['DEMO2-BACKPACK', 1]]],
                [1, 'online', [['DEMO2-TOTE', 2]]],
                [0, 'walk_in', [['DEMO2-DRESS', 1], ['DEMO2-SKIRT', 1]]],
            ];
            foreach ($paidSales as $index => [$daysAgo, $saleType, $items]) {
                $sale = $sales->createPaidSale($this->paidSale($saleType, $items, $products), $owner);
                $this->labelSale($sale, self::TRANSACTION_NUMBERS[$index], $daysAgo);
            }

            foreach ([
                ['WM-DEMO2-UNPAID', 2, 'walk_in', [['DEMO2-TOTE', 1]], '0.00'],
                ['WM-DEMO2-PARTIAL', 1, 'online', [['DEMO2-BACKPACK', 1]], '100.00'],
                ['WM-DEMO2-SETTLED', 0, 'walk_in', [['DEMO2-BEANIE', 1]], '0.00'],
            ] as [$number, $daysAgo, $saleType, $items, $amountPaid]) {
                $sale = $unpaid->recordPendingItems($this->pendingSale($saleType, $items, $products, $number, $amountPaid), $owner);
                $this->labelSale($sale, $number, $daysAgo);
                if ($number === 'WM-DEMO2-SETTLED') {
                    $unpaid->updateTransaction($sale, [
                        ...$sale->only(['customer_name', 'customer_contact', 'delivery_address']),
                        'payment_amount' => '190.00', 'expected_amount_paid' => '0.00',
                    ], $owner);
                }
            }

            foreach ([
                ['DEMO2-TOTE', 'decrease', 3, 'other', 'DEMO stock count correction.'],
                ['DEMO2-CARDIGAN', 'decrease', 2, 'damaged', 'DEMO fabric damage.'],
                ['DEMO2-BACKPACK', 'decrease', 1, 'other', 'DEMO stock count correction.'],
            ] as [$code, $direction, $quantity, $reasonKind, $reason]) {
                $adjustments->adjust($products[$code], $owner, [
                    'direction' => $direction, 'quantity' => $quantity,
                    'reason_kind' => $reasonKind, 'reason' => $reason,
                ]);
            }
        });
    }

    /**
     * @param  array<int, array{0: string, 1: int}>  $items
     * @param  array<string, Product>  $products
     * @return array{sale_type: string, online_platform: string, payment_status: string, items: array<int, array{product_id: int, quantity: int}>}
     */
    private function paidSale(string $saleType, array $items, array $products): array
    {
        return [
            'sale_type' => $saleType,
            'online_platform' => $saleType === 'online' ? 'Facebook' : '',
            'payment_status' => 'paid',
            'items' => array_map(fn (array $item): array => ['product_id' => $products[$item[0]]->id, 'quantity' => $item[1]], $items),
        ];
    }

    /**
     * @param  array<int, array{0: string, 1: int}>  $items
     * @param  array<string, Product>  $products
     * @return array{sale_type: string, online_platform: string, products: array<int, array{product_id: int, quantity: int}>, customer_name: string, customer_contact: string, delivery_address: string, amount_paid: string}
     */
    private function pendingSale(string $saleType, array $items, array $products, string $number, string $amountPaid): array
    {
        return [
            'sale_type' => $saleType,
            'online_platform' => $saleType === 'online' ? 'Facebook' : '',
            'products' => array_map(fn (array $item): array => ['product_id' => $products[$item[0]]->id, 'quantity' => $item[1]], $items),
            'customer_name' => 'DEMO Fictional '.$number,
            'customer_contact' => '0000000000',
            'delivery_address' => 'DEMO fictional address',
            'amount_paid' => $amountPaid,
        ];
    }

    private function labelSale(SalesTransaction $sale, string $number, int $daysAgo): void
    {
        $date = CarbonImmutable::now('Asia/Manila')->subDays($daysAgo)->setTime(14, 0)->utc();
        $sale->update(['transaction_no' => $number, 'transaction_date' => $date]);
    }
}
