<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class CargoTraceSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            LocationSeeder::class,
            CleanShipmentSeeder::class,
        ]);
    }
}
