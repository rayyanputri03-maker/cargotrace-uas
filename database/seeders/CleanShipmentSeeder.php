<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\CargoNotification;
use App\Models\Carrier;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Models\ShipmentItem;
use App\Models\TrackingEvent;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class CleanShipmentSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Seed Demo Accounts for all 3 roles (password: password)
        $admin = User::updateOrCreate(
            ['email' => 'admin@cargotrace.test'],
            [
                'name' => 'CargoTrace Administrator',
                'password' => Hash::make('password'),
                'role' => 'admin',
            ]
        );

        $operator = User::updateOrCreate(
            ['email' => 'operator@cargotrace.test'],
            [
                'name' => 'Maritime Logistics Operator',
                'password' => Hash::make('password'),
                'role' => 'operator',
            ]
        );

        $customer = User::updateOrCreate(
            ['email' => 'rayyan@cargo.test'],
            [
                'name' => 'Rayyan Customer',
                'password' => Hash::make('password'),
                'role' => 'customer',
            ]
        );

        $customer2 = User::updateOrCreate(
            ['email' => 'customer2@cargotrace.test'],
            [
                'name' => 'Nusantara Importers',
                'password' => Hash::make('password'),
                'role' => 'customer',
            ]
        );

        // 2. Ensure Locations exist (if run standalone without LocationSeeder)
        if (Location::count() === 0) {
            $this->call(LocationSeeder::class);
        }

        $belawan = Location::where('city', 'Medan')->first() ?? Location::first();
        $priok = Location::where('city', 'Jakarta')->first() ?? Location::first();
        $perak = Location::where('city', 'Surabaya')->first() ?? Location::skip(1)->first() ?? $priok;
        $singapore = Location::where('city', 'Singapore')->first() ?? $perak;
        $rotterdam = Location::where('city', 'Rotterdam')->first() ?? $singapore;
        $shanghai = Location::where('city', 'Shanghai')->first() ?? $singapore;
        $sydney = Location::where('city', 'Sydney')->first() ?? $singapore;

        // 3. Seed Carriers / Vessels
        $carriersData = [
            ['code' => 'ID-01', 'name' => 'MV Samudera Nusantara', 'contact_email' => 'ops@samudera.test', 'phone' => '+62-21-5550101', 'mode' => 'SEA', 'status' => 'ACTIVE'],
            ['code' => 'SG-02', 'name' => 'MSC Global Voyager', 'contact_email' => 'dispatch@msc-voyager.test', 'phone' => '+65-65550202', 'mode' => 'SEA', 'status' => 'ACTIVE'],
            ['code' => 'CN-03', 'name' => 'COSCO Pacific Horizon', 'contact_email' => 'ops@cosco-horizon.test', 'phone' => '+86-21-5550303', 'mode' => 'SEA', 'status' => 'IN VOYAGE'],
            ['code' => 'DK-04', 'name' => 'Maersk Malacca Star', 'contact_email' => 'fleet@maersk-malacca.test', 'phone' => '+45-33633363', 'mode' => 'SEA', 'status' => 'ACTIVE'],
            ['code' => 'JP-05', 'name' => 'NYK Sakura Maritime', 'contact_email' => 'support@nyk-sakura.test', 'phone' => '+81-3-5550505', 'mode' => 'SEA', 'status' => 'STANDBY'],
        ];

        $carriers = [];
        foreach ($carriersData as $cData) {
            $carriers[$cData['code']] = Carrier::updateOrCreate(
                ['code' => $cData['code']],
                $cData
            );
        }

        // 4. Seed Shipments
        // Shipment 1: Delayed in transit with open customs hold exception (owned by Rayyan Customer)
        $s1 = Shipment::updateOrCreate(
            ['shipment_number' => 'SEA-2026-001'],
            [
                'user_id' => $customer->id,
                'carrier_id' => $carriers['SG-02']->id,
                'origin_id' => $priok->id,
                'destination_id' => $rotterdam->id,
                'cargo_type' => '40ft High Cube',
                'weight' => 18500.00,
                'volume' => 67.50,
                'status' => 'IN_TRANSIT',
                'expected_departure' => now()->subDays(5),
                'expected_arrival' => now()->subHours(28),
                'estimated_arrival' => now()->addHours(10),
            ]
        );

        if ($s1->trackingEvents()->count() === 0) {
            TrackingEvent::create([
                'shipment_id' => $s1->id,
                'location_id' => $priok->id,
                'user_id' => $operator->id,
                'status' => 'CREATED',
                'description' => 'Bill of Lading registered at Tanjung Priok terminal.',
                'latitude' => $priok->latitude,
                'longitude' => $priok->longitude,
                'event_time' => now()->subDays(5),
            ]);
            TrackingEvent::create([
                'shipment_id' => $s1->id,
                'location_id' => $priok->id,
                'user_id' => $operator->id,
                'status' => 'BOOKED',
                'description' => 'Container slot confirmed on MSC Global Voyager.',
                'latitude' => $priok->latitude,
                'longitude' => $priok->longitude,
                'event_time' => now()->subDays(4)->subHours(12),
            ]);
            TrackingEvent::create([
                'shipment_id' => $s1->id,
                'location_id' => $priok->id,
                'user_id' => $operator->id,
                'status' => 'PICKED_UP',
                'description' => 'Container loaded onto vessel at JICT.',
                'latitude' => $priok->latitude,
                'longitude' => $priok->longitude,
                'event_time' => now()->subDays(4),
            ]);
            TrackingEvent::create([
                'shipment_id' => $s1->id,
                'location_id' => $singapore->id,
                'user_id' => $operator->id,
                'status' => 'IN_TRANSIT',
                'description' => 'Vessel berthed at PSA Singapore transshipment hub.',
                'latitude' => $singapore->latitude,
                'longitude' => $singapore->longitude,
                'event_time' => now()->subDays(2),
            ]);
        }

        if ($s1->items()->count() === 0) {
            ShipmentItem::create([
                'shipment_id' => $s1->id,
                'item_name' => 'Industrial Coffee Roasters',
                'sku' => 'ICR-400',
                'quantity' => 12,
                'weight' => 12000,
                'volume' => 42.0,
                'description' => 'Crated machinery units',
            ]);
            ShipmentItem::create([
                'shipment_id' => $s1->id,
                'item_name' => 'Arabica Green Beans (Palletized)',
                'sku' => 'AGB-880',
                'quantity' => 130,
                'weight' => 6500,
                'volume' => 25.5,
                'description' => 'Moisture-controlled sacks',
            ]);
        }

        if ($s1->exceptions()->count() === 0) {
            ShipmentException::create([
                'shipment_id' => $s1->id,
                'reported_by' => $operator->id,
                'exception_type' => 'CUSTOMS_HOLD',
                'severity' => 'HIGH',
                'status' => 'OPEN',
                'description' => 'Transshipment customs manifest inspection at Singapore PSA.',
                'reported_at' => now()->subHours(18),
                'detected_at' => now()->subHours(18),
            ]);
        }

        // Shipment 2: Delivered on schedule (owned by Rayyan Customer)
        $s2 = Shipment::updateOrCreate(
            ['shipment_number' => 'TRC-2026-001'],
            [
                'user_id' => $customer->id,
                'carrier_id' => $carriers['ID-01']->id,
                'origin_id' => $belawan->id,
                'destination_id' => $singapore->id,
                'cargo_type' => '20ft Dry Container',
                'weight' => 9200.00,
                'volume' => 33.10,
                'status' => 'IN_TRANSIT',
                'expected_departure' => now()->subDays(2),
                'expected_arrival' => now()->addDays(2),
                'estimated_arrival' => now()->addDays(2),
            ]
        );

        if ($s2->trackingEvents()->count() === 0) {
            TrackingEvent::create([
                'shipment_id' => $s2->id,
                'location_id' => $belawan->id,
                'user_id' => $operator->id,
                'status' => 'CREATED',
                'description' => 'Shipment order created by exporter.',
                'latitude' => $belawan->latitude,
                'longitude' => $belawan->longitude,
                'event_time' => now()->subDays(2),
            ]);
            TrackingEvent::create([
                'shipment_id' => $s2->id,
                'location_id' => $belawan->id,
                'user_id' => $operator->id,
                'status' => 'PICKED_UP',
                'description' => 'Cargo cleared gate and loaded at Belawan International Terminal.',
                'latitude' => $belawan->latitude,
                'longitude' => $belawan->longitude,
                'event_time' => now()->subDay()->subHours(6),
            ]);
            TrackingEvent::create([
                'shipment_id' => $s2->id,
                'location_id' => $belawan->id,
                'user_id' => $operator->id,
                'status' => 'IN_TRANSIT',
                'description' => 'MV Samudera Nusantara sailing through Malacca Strait.',
                'latitude' => 2.5000,
                'longitude' => 101.2000,
                'event_time' => now()->subHours(8),
            ]);
        }

        // Shipment 3: Delivered (owned by Rayyan Customer)
        $s3 = Shipment::updateOrCreate(
            ['shipment_number' => 'SEA-2026-002'],
            [
                'user_id' => $customer->id,
                'carrier_id' => $carriers['CN-03']->id,
                'origin_id' => $perak->id,
                'destination_id' => $shanghai->id,
                'cargo_type' => 'Reefer (Cold Chain)',
                'weight' => 14200.00,
                'volume' => 54.00,
                'status' => 'DELIVERED',
                'expected_departure' => now()->subDays(9),
                'expected_arrival' => now()->subDays(1),
                'estimated_arrival' => now()->subDays(1)->subHours(3),
            ]
        );

        if ($s3->trackingEvents()->count() === 0) {
            TrackingEvent::create([
                'shipment_id' => $s3->id,
                'location_id' => $perak->id,
                'user_id' => $operator->id,
                'status' => 'CREATED',
                'description' => 'Reefer booking registered at Tanjung Perak.',
                'latitude' => $perak->latitude,
                'longitude' => $perak->longitude,
                'event_time' => now()->subDays(9),
            ]);
            TrackingEvent::create([
                'shipment_id' => $s3->id,
                'location_id' => $singapore->id,
                'user_id' => $operator->id,
                'status' => 'IN_TRANSIT',
                'description' => 'Transshipment completed at Singapore hub.',
                'latitude' => $singapore->latitude,
                'longitude' => $singapore->longitude,
                'event_time' => now()->subDays(5),
            ]);
            TrackingEvent::create([
                'shipment_id' => $s3->id,
                'location_id' => $shanghai->id,
                'user_id' => $operator->id,
                'status' => 'DELIVERED',
                'description' => 'Discharged and released at Yangshan Port, Shanghai.',
                'latitude' => $shanghai->latitude,
                'longitude' => $shanghai->longitude,
                'event_time' => now()->subDays(1)->subHours(3),
            ]);
        }

        // Shipment 4: Belongs to customer2 (for testing customer ownership isolation)
        $s4 = Shipment::updateOrCreate(
            ['shipment_number' => 'SEA-2026-003'],
            [
                'user_id' => $customer2->id,
                'carrier_id' => $carriers['DK-04']->id,
                'origin_id' => $priok->id,
                'destination_id' => $sydney->id,
                'cargo_type' => 'Bulk Cargo',
                'weight' => 22400.00,
                'volume' => 70.00,
                'status' => 'PICKED_UP',
                'expected_departure' => now()->subDay(),
                'expected_arrival' => now()->addDays(4),
                'estimated_arrival' => now()->addDays(4)->addHours(14),
            ]
        );

        if ($s4->trackingEvents()->count() === 0) {
            TrackingEvent::create([
                'shipment_id' => $s4->id,
                'location_id' => $priok->id,
                'user_id' => $operator->id,
                'status' => 'CREATED',
                'description' => 'Shipment created for Nusantara Importers.',
                'latitude' => $priok->latitude,
                'longitude' => $priok->longitude,
                'event_time' => now()->subDay(),
            ]);
            TrackingEvent::create([
                'shipment_id' => $s4->id,
                'location_id' => $priok->id,
                'user_id' => $operator->id,
                'status' => 'PICKED_UP',
                'description' => 'Container gated in at origin terminal.',
                'latitude' => $priok->latitude,
                'longitude' => $priok->longitude,
                'event_time' => now()->subHours(10),
            ]);
        }

        if ($s4->exceptions()->count() === 0) {
            ShipmentException::create([
                'shipment_id' => $s4->id,
                'reported_by' => $operator->id,
                'exception_type' => 'WEATHER_DELAY',
                'severity' => 'MEDIUM',
                'status' => 'INVESTIGATING',
                'description' => 'High swell advisory along Timor Sea route.',
                'reported_at' => now()->subHours(4),
                'detected_at' => now()->subHours(4),
            ]);
        }

        // 5. Seed Notifications & Audit Logs
        if (CargoNotification::count() === 0) {
            CargoNotification::create([
                'user_id' => $customer->id,
                'shipment_id' => $s1->id,
                'type' => 'EXCEPTION_ALERT',
                'title' => 'Customs Hold on SEA-2026-001',
                'message' => 'Your shipment SEA-2026-001 has a HIGH severity CUSTOMS_HOLD exception at Singapore.',
                'is_read' => false,
            ]);
            CargoNotification::create([
                'user_id' => $customer->id,
                'shipment_id' => $s3->id,
                'type' => 'DELIVERED',
                'title' => 'SEA-2026-002 Delivered',
                'message' => 'Your shipment SEA-2026-002 has been delivered at Port of Shanghai.',
                'is_read' => true,
                'read_at' => now()->subDays(1),
            ]);
        }

        if (AuditLog::count() === 0) {
            AuditLog::create([
                'user_id' => $admin->id,
                'action' => 'SEED_SYSTEM',
                'entity_type' => 'System',
                'entity_id' => 1,
                'details' => json_encode(['note' => 'Initial CargoTrace maritime dataset seeded.']),
            ]);
            AuditLog::create([
                'user_id' => $operator->id,
                'action' => 'CREATE_EXCEPTION',
                'entity_type' => 'Shipment',
                'entity_id' => $s1->id,
                'details' => json_encode(['shipment_number' => $s1->shipment_number, 'exception_type' => 'CUSTOMS_HOLD']),
            ]);
        }
    }
}
