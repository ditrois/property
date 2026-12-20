<?php

namespace App\Services\Rumahpost;

   
                                                                       
              
  
                                                                          
                                                                             
                                                                            
                          
  
                                                                             
                                                        
  
                                                                           
                                                                            
                                                                            
                                                                           
   
class RumahpostVocabulary
{
    private const PURPOSES = [
        'Dijual' => 'JUAL',
        'Disewakan' => 'SEWA',
    ];

    private const PRICE_UNITS = [
        'global' => 'GLOBAL',
        'are' => 'PER_ARE',
    ];

    private const ROAD_ACCESS = [
        'Mobil' => 'MOBIL',
        'Motor' => 'MOTOR',
        'Jalan setapak' => 'JALAN_SETAPAK',
    ];

    private const WATER_SOURCES = [
        'PDAM' => 'PDAM',
        'Air Sumur' => 'SUMUR',
    ];

    private const LAND_ZONES = [
        'Kuning' => 'KUNING',
        'Hijau' => 'HIJAU',
        'Pink' => 'PINK',
        'Merah' => 'MERAH',
        'Ungu' => 'UNGU',
        'Biru' => 'BIRU',
    ];

    private const FACING_DIRECTIONS = [
        'Utara' => 'UTARA',
        'Timur Laut' => 'TIMUR_LAUT',
        'Timur' => 'TIMUR',
        'Tenggara' => 'TENGGARA',
        'Selatan' => 'SELATAN',
        'Barat Daya' => 'BARAT_DAYA',
        'Barat' => 'BARAT',
        'Barat Laut' => 'BARAT_LAUT',
    ];

    public static function purpose(?string $type): ?string
    {
        return self::PURPOSES[$type ?? ''] ?? null;
    }

       
                                                                             
                                                                              
                             
       
    public static function priceUnit(?string $hargaPer): string
    {
        return self::PRICE_UNITS[$hargaPer ?? ''] ?? 'GLOBAL';
    }

    public static function roadAccess(?string $aksesJalan): ?string
    {
        return self::ROAD_ACCESS[$aksesJalan ?? ''] ?? null;
    }

    public static function waterSource(?string $air): ?string
    {
        return self::WATER_SOURCES[$air ?? ''] ?? null;
    }

    public static function landZone(?string $zona): ?string
    {
        return self::LAND_ZONES[$zona ?? ''] ?? null;
    }

       
                                                
                                 
       
    public static function facingDirections(?array $hadapKe): array
    {
        $mapped = [];

        foreach ($hadapKe ?? [] as $direction) {
            $translated = self::FACING_DIRECTIONS[$direction] ?? null;
            if ($translated !== null) {
                $mapped[] = $translated;
            }
        }

                                                                               
                                                             
        return $mapped;
    }

       
                                                                              
                                                                        
                                                                        
                          
       
    public static function certificate(?bool $shmNotProvided): ?string
    {
        return $shmNotProvided ? null : 'SHM';
    }

       
                                                              
      
                                                                           
                                                                            
                     
      
                                                                                         
       
    public static function propertyType(?string $slug, ?string $rootSlug, array $overrides): ?string
    {
        foreach ([$slug, $rootSlug] as $candidate) {
            if ($candidate !== null && isset($overrides[$candidate])) {
                return $overrides[$candidate];
            }
        }

        return null;
    }
}
