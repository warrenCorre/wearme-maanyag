<?php

namespace App\Console\Commands;

use App\Services\CustomerDetailsCleanupService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('customers:clear-details {--dry-run : Only count the sales that would be cleared.}')]
#[Description('Erase customer details on old finished sales, when the Owner has turned this on in Settings')]
class ClearCustomerDetails extends Command
{
    public function handle(CustomerDetailsCleanupService $cleanup): int
    {
        if ($this->option('dry-run')) {
            $this->line(sprintf('Sales that would be cleared: %d. Nothing was changed.', $cleanup->count()));

            return self::SUCCESS;
        }

        $this->line(sprintf('Sales cleared of customer details: %d.', $cleanup->clear()));

        return self::SUCCESS;
    }
}
