<?php

namespace App\Console\Commands;

use App\Models\AssistantDailySnapshot;
use App\Services\Assistant\AssistantDailySnapshotService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

#[Signature('assistant:snapshot-daily {--date= : One completed Philippine day in YYYY-MM-DD format.} {--backfill : Create or repair a missing/stale past snapshot; requires --date.} {--revalidate : Revalidate existing snapshots without creating rows or overwriting values.}')]
#[Description('Capture a verified daily store aggregate snapshot for historical Assistant answers')]
class AssistantSnapshotDaily extends Command
{
    public function handle(AssistantDailySnapshotService $snapshotService): int
    {
        $date = $this->option('date');
        $date = is_string($date) && $date !== '' ? $date : null;
        $backfill = (bool) $this->option('backfill');
        $revalidate = (bool) $this->option('revalidate');

        if ($backfill && $revalidate) {
            $this->error('Use either --backfill or --revalidate, not both.');

            return self::FAILURE;
        }

        if ($backfill && $date === null) {
            $this->error('--backfill requires --date=YYYY-MM-DD so the operation stays bounded.');

            return self::FAILURE;
        }

        try {
            if ($revalidate && $date === null) {
                return $this->revalidateAll($snapshotService);
            }

            if ($revalidate) {
                $result = $snapshotService->revalidateDay($date);
                $this->line(sprintf('%s: %s', $result['date'], $result['message']));

                if ($result['snapshot'] instanceof AssistantDailySnapshot) {
                    $this->line('  '.$this->describe($result['snapshot']));
                }

                return $result['action'] === 'failed' ? self::FAILURE : self::SUCCESS;
            }

            $origin = $backfill ? 'backfill' : ($date === null ? 'scheduled' : 'manual');
            $date ??= CarbonImmutable::now('Asia/Manila')->subDay()->toDateString();
            $result = $snapshotService->captureDay($date, $origin, $backfill);
            $this->line(sprintf('%s: %s', $result['date'], $result['message']));
            $this->line('  '.$this->describe($result['snapshot']));

            return self::SUCCESS;
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (Throwable $exception) {
            Log::error('Assistant daily snapshot command failed', [
                'date' => $date,
                'exception' => $exception::class,
            ]);
            $this->error('Snapshot capture failed. No partial snapshot was kept.');

            return self::FAILURE;
        }
    }

    private function revalidateAll(AssistantDailySnapshotService $snapshotService): int
    {
        $report = $snapshotService->revalidateAll();
        $counts = $report['counts'];

        $this->line(sprintf(
            'Revalidated: %d; stale: %d; missing: %d; failed: %d.',
            $counts['revalidated'] ?? 0,
            $counts['stale'] ?? 0,
            $counts['missing'] ?? 0,
            $counts['failed'] ?? 0,
        ));

        foreach ($report['results'] as $result) {
            if (in_array($result['action'], ['stale', 'failed'], true)) {
                $this->warn(sprintf('%s: %s', $result['date'], $result['message'] ?? $result['action']));
            }
        }

        return ($counts['failed'] ?? 0) > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function describe(AssistantDailySnapshot $snapshot): string
    {
        $parts = [];

        if ($snapshot->sales_accuracy === 'exact') {
            $parts[] = sprintf(
                'sales %d transactions / PHP %s',
                $snapshot->sales_transaction_count,
                number_format((float) $snapshot->sales_total, 2, '.', ','),
            );
        } else {
            $parts[] = 'sales unavailable';
        }

        if ($snapshot->inventory_accuracy === 'reconstructed') {
            $parts[] = sprintf(
                'inventory %d products / %d units / PHP %s',
                $snapshot->inventory_product_count,
                $snapshot->inventory_total_units,
                number_format((float) $snapshot->inventory_stock_value, 2, '.', ','),
            );
        } else {
            $parts[] = 'inventory unavailable';
        }

        if ($snapshot->unpaid_accuracy === 'exact') {
            $parts[] = sprintf(
                'unpaid exact %d pending / PHP %s',
                $snapshot->unpaid_pending_count,
                number_format((float) $snapshot->unpaid_outstanding_balance, 2, '.', ','),
            );
        } elseif ($snapshot->unpaid_accuracy === 'observed') {
            $observedAt = $snapshot->unpaid_observed_at?->setTimezone('Asia/Manila')->format('Y-m-d H:i');
            $parts[] = sprintf(
                'unpaid observed %d pending / PHP %s at %s Manila (not exact end-of-day)',
                $snapshot->unpaid_pending_count,
                number_format((float) $snapshot->unpaid_outstanding_balance, 2, '.', ','),
                $observedAt,
            );
        } else {
            $parts[] = 'unpaid exact end-of-day unavailable';
        }

        return implode('; ', $parts).'.';
    }
}
