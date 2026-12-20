<?php

namespace App\Console\Commands;

use App\Models\Rumah123Area;
use Illuminate\Console\Command;
use OpenSpout\Reader\XLSX\Reader;

   
                                                                       
                                                      
  
                                                                      
                                                                    
                                        
   
class ImportRumah123Areas extends Command
{
    protected $signature = 'rumah123:import-areas
                            {--path= : Path to data_area xlsx (defaults to database/data/rumah123_data_area.xlsx)}';

    protected $description = 'Import the rumah123.com area lookup table from data_area.xlsx';

    public function handle(): int
    {
        $path = $this->option('path') ?: database_path('data/rumah123_data_area.xlsx');

        if (! is_file($path)) {
            $this->error("Source file not found: {$path}");
            return self::FAILURE;
        }

        $reader = new Reader();
        $reader->open($path);

        $inserted = 0;
        $updated = 0;
        $skipped = 0;
        $now = now();

        foreach ($reader->getSheetIterator() as $sheet) {
            $first = true;
            $batch = [];

            foreach ($sheet->getRowIterator() as $row) {
                $cells = $row->toArray();

                if ($first) {
                    $first = false;
                    continue;               
                }

                [$province, $city, $idRaw, $area] = $cells + [null, null, null, null];
                $id = is_numeric($idRaw) ? (int) $idRaw : null;

                if ($id === null || $id <= 0 || ! is_string($area) || $area === '') {
                    $skipped++;
                    continue;
                }

                $batch[] = [
                    'id' => $id,
                    'province_name' => (string) $province,
                    'city_name' => (string) $city,
                    'area_name' => $area,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($batch) >= 500) {
                    [$ins, $upd] = $this->upsertBatch($batch);
                    $inserted += $ins;
                    $updated += $upd;
                    $batch = [];
                }
            }

            if (! empty($batch)) {
                [$ins, $upd] = $this->upsertBatch($batch);
                $inserted += $ins;
                $updated += $upd;
            }
        }

        $reader->close();

        $this->info("rumah123 areas imported: inserted={$inserted} updated={$updated} skipped={$skipped}");
        $this->info('Total rows in table: ' . Rumah123Area::query()->count());

        return self::SUCCESS;
    }

       
                                                                  
      
                                                       
                                 
       
    protected function upsertBatch(array $batch): array
    {
        $ids = array_column($batch, 'id');
        $existing = Rumah123Area::query()->whereIn('id', $ids)->pluck('id')->all();
        $existingSet = array_flip($existing);

        Rumah123Area::query()->upsert(
            $batch,
            uniqueBy: ['id'],
            update: ['province_name', 'city_name', 'area_name', 'updated_at'],
        );

        $updated = count(array_intersect_key(array_flip($ids), $existingSet));
        $inserted = count($ids) - $updated;

        return [$inserted, $updated];
    }
}
