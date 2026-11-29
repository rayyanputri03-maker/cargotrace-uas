namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Carrier;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\ShipmentException;
use Carbon\Carbon;

class CargoTraceSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Buat User Dummy
        $user = User::create([
            'name' => 'Rayyan Customer',
            'email' => 'rayyan@cargo.test',
            'password' => bcrypt('password')
        ]);

        // 2. Buat Carrier / Kurir Dummy
        $carrier = Carrier::create([
            'name' => 'Swift Logistics Express',
            'code' => 'SWIFT-01',
            'phone' => '081234567890',
            'email' => 'support@swiftlogistics.test'
        ]);

        // 3. Buat Lokasi Asal & Tujuan
        $origin = Location::create([
            'name' => 'Jakarta Hub',
            'city' => 'Jakarta',
            'address' => 'Jl. Cargo Raya No. 10'
        ]);

        $destination = Location::create([
            'name' => 'Surabaya Branch',
            'city' => 'Surabaya',
            'address' => 'Jl. Logistik Indah No. 88'
        ]);

        // 4. Buat Pengiriman (Shipment) dengan Resi unik: TRC-2026-001
        $shipment = Shipment::create([
            'shipment_number' => 'TRC-2026-001',
            'user_id' => $user->id,
            'carrier_id' => $carrier->id,
            'origin_id' => $origin->id,
            'destination_id' => $destination->id,
            'cargo_type' => 'Elektronik & Gadget',
            'weight' => 12.50,
            'expected_departure' => Carbon::now()->subDays(2),
            'expected_arrival' => Carbon::now()->addDays(2),
            'status' => 'IN_TRANSIT'
        ]);

        // 5. Buat Riwayat Tracking (Tracking Events)
        TrackingEvent::create([
            'shipment_id' => $shipment->id,
            'location_id' => $origin->id,
            'status' => 'CREATED',
            'description' => 'Resi pengiriman dibuat oleh customer.',
            'event_time' => Carbon::now()->subDays(2)
        ]);

        TrackingEvent::create([
            'shipment_id' => $shipment->id,
            'location_id' => $origin->id,
            'status' => 'PICKED_UP',
            'description' => 'Paket telah dijemput oleh kurir Swift Logistics.',
            'event_time' => Carbon::now()->subDays(1)
        ]);

        // 6. Buat Catatan Kendala (Opsional)
        ShipmentException::create([
            'shipment_id' => $shipment->id,
            'exception_type' => 'DELAYED',
            'description' => 'Kendala cuaca buruk di jalan tol, estimasi tiba sedikit bergeser.',
            'reported_at' => Carbon::now()->subHours(5),
            'status' => 'RESOLVED'
        ]);
    }
}