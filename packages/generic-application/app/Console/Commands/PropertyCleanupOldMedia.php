<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

   
                                                                   
                                                                            
   
class PropertyCleanupOldMedia extends Command
{
    protected $signature = 'property:cleanup-old-media
                            {--retention-days=365 : Legacy option; media is retained indefinitely}
                            {--dry-run : Legacy option; cleanup is always disabled}';

    protected $description = 'Retired cleanup command; property media is retained indefinitely.';

    public function handle(): int
    {
        $this->info('Property media cleanup is disabled; all files and references are retained indefinitely.');

        return self::SUCCESS;
    }
}
