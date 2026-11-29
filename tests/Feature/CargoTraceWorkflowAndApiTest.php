<?php

namespace Tests\Feature;

use App\Models\Carrier;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\User;
use App\Services\ShipmentWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CargoTraceWorkflowAndApiTest extends TestCase
{
    use RefreshDatabase;

    private function createTestUser(string $role = 'operator'): User
    {
        $data = [
            'name' => ucfirst($role) . ' Tester',
            'email' => $role . '_' . uniqid() . '@cargotrace.test',
            'password' => bcrypt('password123'),
        ];

        if (Schema::hasColumn('users', 'role')) {
            $data['role'] = $role;
        }

        return User::create($data);
    }

    private function createRouteSeed(): array
    {
        $originData = ['name' => 'Jakarta Hub', 'city' => 'Jakarta'];
        if (Schema::hasColumn('locations', 'country')) {
            $originData['country'] = 'Indonesia';
        }
        if (Schema::hasColumn('locations', 'latitude')) {
            $originData['latitude'] = -6.2088;
        }
        if (Schema::hasColumn('locations', 'longitude')) {
            $originData['longitude'] = 106.8456;
        }

        $destData = ['name' => 'Surabaya Hub', 'city' => 'Surabaya'];
        if (Schema::hasColumn('locations', 'country')) {
            $destData['country'] = 'Indonesia';
        }
        if (Schema::hasColumn('locations', 'latitude')) {
            $destData['latitude'] = -7.2575;
        }
        if (Schema::hasColumn('locations', 'longitude')) {
            $destData['longitude'] = 112.7521;
        }

        $origin = Location::create($originData);
        $destination = Location::create($destData);

        $carrierData = ['name' => 'CargoTrace Express'];
        if (Schema::hasColumn('carriers', 'code')) {
            $carrierData['code'] = 'CTE';
        }
        $carrier = Carrier::create($carrierData);

        return [$origin, $destination, $carrier];
    }

    public function test_valid_status_transition_records_historical_tracking_event(): void
    {
        $this->createTestUser('operator');
        [$origin, $destination, $carrier] = $this->createRouteSeed();

        $service = app(ShipmentWorkflowService::class);
        $statusCol = $service->statusColumn();

        $shipment = $service->createShipment([
            'shipment_number' => 'TRC-TEST-101',
            'cargo_type' => 'Electronics',
            'weight' => 12.5,
            'origin_id' => $origin->id,
            'destination_id' => $destination->id,
            'carrier_id' => $carrier->id,
            'status' => 'CREATED',
            'expected_departure' => now()->toDateTimeString(),
            'expected_arrival' => now()->addDays(2)->toDateTimeString(),
            'description' => 'Created for test',
        ]);

        $updated = $service->transitionStatus($shipment->id, 'PICKED_UP', 'Picked up by driver');

        $this->assertEquals('PICKED_UP', $updated->{$statusCol});
        $this->assertEquals(2, TrackingEvent::where('shipment_id', $shipment->id)->count());
    }

    public function test_delivered_shipment_cannot_transition_back_to_earlier_status(): void
    {
        $this->createTestUser('operator');
        [$origin, $destination, $carrier] = $this->createRouteSeed();

        $service = app(ShipmentWorkflowService::class);

        $shipment = $service->createShipment([
            'shipment_number' => 'TRC-TEST-102',
            'cargo_type' => 'Standard',
            'weight' => 5.0,
            'origin_id' => $origin->id,
            'destination_id' => $destination->id,
            'carrier_id' => $carrier->id,
            'status' => 'CREATED',
            'expected_departure' => now()->toDateTimeString(),
            'expected_arrival' => now()->addDays(1)->toDateTimeString(),
        ]);

        $service->transitionStatus($shipment->id, 'IN_TRANSIT');
        $service->transitionStatus($shipment->id, 'DELIVERED');

        $this->expectException(ValidationException::class);
        $service->transitionStatus($shipment->id, 'IN_TRANSIT');
    }

    public function test_delay_evaluation_computes_severity_correctly(): void
    {
        $user = $this->createTestUser('operator');
        [$origin, $destination, $carrier] = $this->createRouteSeed();
        $service = app(ShipmentWorkflowService::class);
        $statusCol = $service->statusColumn();

        $shipmentData = [
            'shipment_number' => 'TRC-TEST-103',
            'cargo_type' => 'Medical',
            'weight' => 8.0,
            'origin_id' => $origin->id,
            'destination_id' => $destination->id,
            'carrier_id' => $carrier->id,
            $statusCol => 'IN_TRANSIT',
            'expected_departure' => now()->subDays(2),
            'expected_arrival' => now()->subHours(30),
        ];

        if (Schema::hasColumn('shipments', 'user_id')) {
            $shipmentData['user_id'] = $user->id;
        }

        $shipment = Shipment::create($shipmentData);

        $result = $service->evaluateDelay($shipment, null, 12);

        $this->assertTrue($result['is_delayed']);
        $this->assertEquals('HIGH', $result['severity']);
        $this->assertTrue($result['exceeds_threshold']);
    }

    public function test_api_creates_shipment_and_enforces_role_authorization(): void
    {
        $this->createTestUser('operator');
        [$origin, $destination, $carrier] = $this->createRouteSeed();

        $createResponse = $this->withHeaders([
            'X-User-Role' => 'operator',
            'Accept' => 'application/json',
        ])->postJson('/api/shipments', [
            'shipment_number' => 'TRC-API-201',
            'cargo_type' => 'Apparel',
            'weight' => 20.0,
            'origin_id' => $origin->id,
            'destination_id' => $destination->id,
            'carrier_id' => $carrier->id,
            'status' => 'CREATED',
        ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.shipment_number', 'TRC-API-201');

        $forbiddenResponse = $this->withHeaders([
            'X-User-Role' => 'customer',
            'Accept' => 'application/json',
        ])->postJson('/api/shipments', [
            'shipment_number' => 'TRC-API-202',
            'cargo_type' => 'Apparel',
            'weight' => 10.0,
            'origin_id' => $origin->id,
            'destination_id' => $destination->id,
            'carrier_id' => $carrier->id,
            'status' => 'CREATED',
        ]);

        $forbiddenResponse->assertStatus(403)
            ->assertJsonPath('success', false);
    }

    public function test_shipment_weather_endpoint_returns_weather_data_when_external_api_succeeds(): void
    {
        $this->createTestUser('operator');
        [$origin, $destination, $carrier] = $this->createRouteSeed();

        $service = app(ShipmentWorkflowService::class);
        $shipment = $service->createShipment([
            'shipment_number' => 'TRC-WTH-301',
            'cargo_type' => 'Cold Chain',
            'weight' => 15.0,
            'origin_id' => $origin->id,
            'destination_id' => $destination->id,
            'carrier_id' => $carrier->id,
            'status' => 'IN_TRANSIT',
            'expected_departure' => now()->toDateTimeString(),
            'expected_arrival' => now()->addDay()->toDateTimeString(),
        ]);

        Http::fake([
            '*' => Http::response([
                'current' => [
                    'temperature_2m' => 29.5,
                    'wind_speed_10m' => 14.2,
                    'weather_code' => 1,
                ],
            ], 200),
        ]);

        $response = $this->withHeaders([
            'X-User-Role' => 'operator',
            'Accept' => 'application/json',
        ])->getJson("/api/shipments/{$shipment->id}/weather");

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.origin_weather.available', true)
            ->assertJsonPath('data.origin_weather.temperature_c', 29.5);
    }

    public function test_shipment_weather_endpoint_falls_back_when_external_api_fails(): void
    {
        $this->createTestUser('operator');
        [$origin, $destination, $carrier] = $this->createRouteSeed();

        $service = app(ShipmentWorkflowService::class);
        $shipment = $service->createShipment([
            'shipment_number' => 'TRC-WTH-302',
            'cargo_type' => 'Cold Chain',
            'weight' => 15.0,
            'origin_id' => $origin->id,
            'destination_id' => $destination->id,
            'carrier_id' => $carrier->id,
            'status' => 'IN_TRANSIT',
            'expected_departure' => now()->toDateTimeString(),
            'expected_arrival' => now()->addDay()->toDateTimeString(),
        ]);

        Http::fake([
            '*' => Http::response(['error' => 'Service unavailable'], 500),
        ]);

        $response = $this->withHeaders([
            'X-User-Role' => 'operator',
            'Accept' => 'application/json',
        ])->getJson("/api/shipments/{$shipment->id}/weather");

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.origin_weather.available', false)
            ->assertJsonPath('data.origin_weather.source', 'fallback');
    }
}