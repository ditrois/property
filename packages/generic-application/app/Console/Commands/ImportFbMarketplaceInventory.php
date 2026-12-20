<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ImportFbMarketplaceInventory extends Command
{
    protected $signature = 'fb-marketplace:import-legacy';

    protected $description = 'Copy verified exact property mappings from the private legacy web ledger, preserving all history';

    public function handle(\App\PrivateAdapters\Adapter0063 $workflow): int
    {
        $this->info($workflow->importLegacy().' listing historis diimpor; arsip lama dan Facebook tidak diubah.');

        return self::SUCCESS;
    }
}
