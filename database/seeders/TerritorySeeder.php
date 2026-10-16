<?php

namespace Database\Seeders;

use App\Models\Territory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class TerritorySeeder extends Seeder
{
    private const array TERRITORIES = [
        'Vampyrium & Darkmeyer',
        'Gravewater',
        'Ver Sinhaza',
        'Barrows',
        'Paddewwa',
        'Lassar',
        'Asgarnia Major',
        'The Abyss',
        'Jaltevas Pyramid',
        'Kharidian Desert',
        'Kharyrll',
        'Fremennik Region',
        'Ghorrock Dungeon',
        'Dareeyak',
        'Old Ghorrock',
        'Annakarl',
        'Bleakwater',
        'Carrallanger',
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (self::TERRITORIES as $territory) {
            new Territory([
                'name' => $territory,
                'region_id' => 1,
            ])->save();
        }
    }
}
