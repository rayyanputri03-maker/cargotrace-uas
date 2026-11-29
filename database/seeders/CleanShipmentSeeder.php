<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Shipment;
use App\Models\User;

class CleanShipmentSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Buat atau ambil User
        $user = User::first() ?? User::create([
            'name' => 'Rayyan Customer',
            'email' => 'rayyan@cargo.test',
            'password' => bcrypt('password')
        ]);

        // 2. Carrier
        $carrierId = DB::table('carriers')->insertGetId([]);

        // 3. Location Origin
        $originId = DB::table('locations')->insertGetId([
            'name' => 'Gudang Jakarta',
            'city' => 'Jakarta',
            'country' => 'Indonesia',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 4. Location Destination
        $destinationId = DB::table('locations')->insertGetId([
            'name' => 'Gudang Surabaya',
            'city' => 'Surabaya',
            'country' => 'Indonesia',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 5. Buat Shipment
        $shipmentId = Shipment::insertGetId([
            'shipment_number' => 'TRC-2026-001',
            'user_id' => $user->id,
            'carrier_id' => $carrierId,
            'origin_id' => $originId,
            'destination_id' => $destinationId,
            'cargo_type' => 'Standard',
            'weight' => 2.50,
            'status' => 'IN_TRANSIT',
            'expected_departure' => now(),
            'expected_arrival' => now()->addDays(3),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 6. Tambahkan Tracking Events
        DB::table('tracking_events')->insert([
            [
                'shipment_id' => $shipmentId,
                'status' => 'CREATED',
                'description' => 'Shipment created and registered in system.',
                'location_id' => $originId,
                'event_time' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'shipment_id' => $shipmentId,
                'status' => 'PICKED_UP',
                'description' => 'Package picked up by carrier at origin warehouse.',
                'location_id' => $originId,
                'event_time' => now()->addHours(2),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'shipment_id' => $shipmentId,
                'status' => 'IN_TRANSIT',
                'description' => 'Package in transit towards destination city.',
                'location_id' => $originId,
                'event_time' => now()->addHours(5),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // 7. Tambahkan Shipment Exceptions dengan reported_at
        DB::table('shipment_exceptions')->insert([
            'shipment_id' => $shipmentId,
            'exception_type' => 'CUSTOMS_HOLD',
            'status' => 'OPEN',
            'description' => 'Package held at customs for routine inspection and document verification.',
            'reported_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}