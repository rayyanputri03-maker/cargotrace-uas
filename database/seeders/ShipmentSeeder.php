<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class ShipmentSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CleanShipmentSeeder::class,
        ]);
    }
}
