<?php

namespace App\Console\Commands;

use App\Models\Location;
use App\Models\Rumah123Area;
use Illuminate\Console\Command;

   
                                                                        
                                           
  
                                             
                                                                             
                                                                        
                                                                        
                                                                 
                                                                             
                                                                              
                                                                            
                                                 
  
                                                                           
                                                                 
  
                                                                           
                                                               
   
class MapLocationRumah123Codes extends Command
{
    protected $signature = 'rumah123:map-location-codes
                            {--apply : Write rumah123_code (default is a dry run)}
                            {--with-fuzzy : Also apply conservative spelling-variant matches}
                            {--overwrite : Replace existing non-null rumah123_code values too}';

    protected $description = 'Map Location.rumah123_code from the rumah123_areas lookup (Bali)';

       
                                                                               
                                                                              
       
    private const CITY_TO_REGENCY = [
        'semarapura' => 'klungkung',
        'nusalembongan' => 'klungkung',
        'nusapenida' => 'klungkung',
        'klungkungkota' => 'klungkung',
        'banjarankan' => 'klungkung',
        'dawan' => 'klungkung',
    ];

       
                                                                                
                                                                            
       
    private const FUZZY_DENYLIST = [
        'bangli|apuan',                                                
        'tabanan|padangan',                                         
    ];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $withFuzzy = (bool) $this->option('with-fuzzy');
        $overwrite = (bool) $this->option('overwrite');

        $areas = Rumah123Area::query()
            ->where('province_name', 'Bali')
            ->get(['id', 'city_name', 'area_name']);

        if ($areas->isEmpty()) {
            $this->error('No Bali rows in rumah123_areas — run rumah123:import-areas first.');

            return self::FAILURE;
        }

                                                         
        $byName = [];
        $byRegency = [];
        foreach ($areas as $a) {
            $byName[$this->norm($a->area_name)][] = $a;
            $byRegency[$this->regencyOfCity($a->city_name)][] = $a;
        }

        $locs = Location::query()->get(['id', 'name', 'parent_id', 'rumah123_code']);
        $byId = $locs->keyBy('id');

        $exact = 0;
        $fuzzy = 0;
        $ambiguous = [];
        $skippedExisting = 0;
        $assign = [];                                 

        foreach ($locs as $l) {
            if (! $overwrite && $l->rumah123_code !== null && $l->rumah123_code !== '') {
                $skippedExisting++;

                continue;
            }

            $reg = $this->regencyOfLocation($l, $byId);
            $n = $this->norm($l->name);

            $cands = array_values(array_filter(
                $byName[$n] ?? [],
                fn ($c) => $this->regencyOfCity($c->city_name) === $reg
            ));

            if (count($cands) === 1) {
                $assign[$l->id] = [$cands[0]->id, 'exact', $l->name];
                $exact++;

                continue;
            }

            if (count($cands) > 1) {
                $opts = implode(', ', array_map(fn ($c) => $c->id . ':' . $c->area_name, $cands));
                $ambiguous[] = "#{$l->id} {$l->name} [{$reg}] -> {$opts}";

                continue;
            }

            if ($withFuzzy && ! in_array("{$reg}|{$n}", self::FUZZY_DENYLIST, true)) {
                $best = $this->fuzzyBest($n, $byRegency[$reg] ?? []);
                if ($best !== null) {
                    $assign[$l->id] = [$best->id, 'fuzzy', "{$l->name} ~= {$best->area_name}"];
                    $fuzzy++;
                }
            }
        }

        $this->info('Bali areas: ' . $areas->count() . ' | locations: ' . $locs->count());
        $this->line("  exact+regency : {$exact}");
        $this->line('  fuzzy         : ' . ($withFuzzy ? $fuzzy : 'skipped (pass --with-fuzzy)'));
        $this->line('  ambiguous     : ' . count($ambiguous));
        $this->line("  skipped (set) : {$skippedExisting}");
        $this->line('  total to write: ' . count($assign));

        if (! empty($ambiguous)) {
            $this->newLine();
            $this->warn('Ambiguous (left untouched — set manually):');
            foreach ($ambiguous as $a) {
                $this->line('  ' . $a);
            }
        }

        if ($withFuzzy && $fuzzy > 0) {
            $this->newLine();
            $this->comment('Fuzzy matches' . ($apply ? ' (applied)' : ''));
            foreach ($assign as $row) {
                if ($row[1] === 'fuzzy') {
                    $this->line("  {$row[0]} <- {$row[2]}");
                }
            }
        }

        if (! $apply) {
            $this->newLine();
            $this->info('Dry run — nothing written. Re-run with --apply to persist.');

            return self::SUCCESS;
        }

        $written = 0;
        foreach ($assign as $locId => $row) {
            $written += Location::query()->where('id', $locId)->update(['rumah123_code' => (string) $row[0]]);
        }

        $this->newLine();
        $this->info("Wrote rumah123_code on {$written} locations.");

        return self::SUCCESS;
    }

                                                                                   
    private function norm(?string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim((string) $s)));
    }

                                                                         
    private function regencyOfCity(?string $city): string
    {
        $c = $this->norm($city);

        return self::CITY_TO_REGENCY[$c] ?? $c;
    }

       
                                                                        
                                                        
       
    private function regencyOfLocation(Location $loc, $byId): string
    {
        $chain = [];
        $cur = $loc;
        $guard = 0;
        while ($cur && $guard++ < 8) {
            $chain[] = $this->norm(preg_replace('/^(kabupaten|kota)\s+/i', '', $cur->name));
            $cur = $cur->parent_id ? ($byId[$cur->parent_id] ?? null) : null;
        }
        foreach ($chain as $i => $c) {
            if ($c === 'bali' && $i > 0) {
                return $chain[$i - 1];
            }
        }

        return $chain[count($chain) - 1] ?? '';
    }

       
                                                                            
                                                                            
       
    private function fuzzyBest(string $n, array $pool): ?Rumah123Area
    {
        $best = null;
        $bestD = 99;
        $tied = false;
        foreach ($pool as $c) {
            $d = levenshtein($n, $this->norm($c->area_name));
            if ($d < $bestD) {
                $bestD = $d;
                $best = $c;
                $tied = false;
            } elseif ($d === $bestD) {
                $tied = true;
            }
        }

        return ($best && $bestD <= 1 && ! $tied) ? $best : null;
    }
}
