<?php

namespace App\Console\Commands;

use App\Services\Billing\StripeCatalog;
use Illuminate\Console\Command;

class SyncStripePrices extends Command
{
    protected $signature = 'billing:sync-prices';

    protected $description = 'Create the Stripe product, prices and customer portal configuration from config/billing.php';

    public function handle(StripeCatalog $catalog): int
    {
        $created = $catalog->sync();
        $this->info($created ? "Created:\n- ".implode("\n- ", $created) : 'Stripe is already up to date.');

        return self::SUCCESS;
    }
}
