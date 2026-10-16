<?php

namespace Database\Seeders;

use App\Models\Region;
use Illuminate\Database\Seeder;

class RegionSeeder extends Seeder
{
    private const array REGIONS = [
        'Morytania',
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (self::REGIONS as $region) {
            new Region(['name' => $region])->save();
        }
    }
}
