<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Carrier;
use App\Models\Location;

class ShipmentSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::first() ?? User::create([
            'name' => 'Rayyan Customer',
            'email' => 'rayyan@cargo.test',
            'password' => bcrypt('password')
        ]);

        $carrier = Carrier::first() ?? Carrier::create([]);

        $origin = Location::first() ?? Location::create([
            'city' => 'Jakarta', 
            'address' => 'Gudang Jakarta'
        ]);

        $destination = Location::skip(1)->first() ?? Location::create([
            'city' => 'Surabaya', 
            'address' => 'Alamat Penerima Surabaya'
        ]);

        Shipment::create([
            'shipment_number' => 'TRC-2026-001',
            'user_id' => $user->id,
            'carrier_id' => $carrier->id,
            'origin_id' => $origin->id,
            'destination_id' => $destination->id,
            'cargo_type' => 'Standard',
            'weight' => 2.50,
            'status' => 'CREATED',
        ]);
    }
}