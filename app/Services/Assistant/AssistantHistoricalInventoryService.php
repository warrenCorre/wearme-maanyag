<?php

namespace App\Services\Assistant;

use App\Models\ProductInventoryRevision;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class AssistantHistoricalInventoryService
{
    public function firstCompleteDay(): ?CarbonImmutable
    {
        $baseline = ProductInventoryRevision::query()->whereNull('product_id')->value('recorded_at');

        if ($baseline === null) {
            return null;
        }

        $started = CarbonImmutable::parse($baseline, 'UTC')->setTimezone('Asia/Manila');

        return $started->equalTo($started->startOfDay()) ? $started : $started->addDay()->startOfDay();
    }

    public function canReport(CarbonInterface $day): bool
    {
        $firstDay = $this->firstCompleteDay();
        $requestedDay = CarbonImmutable::instance($day)->setTimezone('Asia/Manila')->startOfDay();

        return $firstDay !== null && $requestedDay->greaterThanOrEqualTo($firstDay)
            && $requestedDay->lessThan(CarbonImmutable::now('Asia/Manila')->startOfDay());
    }

    /** @return Collection<int, ProductInventoryRevision> */
    public function snapshot(CarbonInterface $day): Collection
    {
        $end = CarbonImmutable::instance($day)->setTimezone('Asia/Manila')->addDay()->startOfDay()->utc()->format('Y-m-d H:i:s.u');
        $latestIds = DB::table('product_inventory_revisions')
            ->selectRaw('MAX(id)')
            ->whereNotNull('product_id')
            ->where('recorded_at', '<', $end)
            ->groupBy('product_id');

        return ProductInventoryRevision::query()
            ->whereIn('id', $latestIds)
            ->where('available', true)
            ->orderBy('product_name')
            ->get();
    }
}
