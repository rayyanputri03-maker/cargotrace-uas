<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CargoNotification;
use App\Models\Carrier;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\User;
use App\Services\ShipmentWorkflowService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CargoTraceWorkflowAndApiTest extends TestCase
{
    use RefreshDatabase;

    private function createTestUser(string $role = 'operator', ?string $email = null): User
    {
        return User::create([
            'name' => ucfirst($role) . ' Tester',
            'email' => $email ?? ($role . '_' . uniqid() . '@cargotrace.test'),
            'password' => Hash::make('password123'),
            'role' => $role,
        ]);
    }

    private function createRouteSeed(): array
    {
        $origin = Location::create([
            'name' => 'Port of Tanjung Priok',
            'city' => 'Jakarta',
            'country' => 'Indonesia',
            'latitude' => -6.1045,
            'longitude' => 106.8805,
        ]);

        $destination = Location::create([
            'name' => 'Port of Singapore',
            'city' => 'Singapore',
            'country' => 'Singapore',
            'latitude' => 1.2644,
            'longitude' => 103.8223,
        ]);

        $carrier = Carrier::create([
            'name' => 'MV Samudera Nusantara',
            'code' => 'ID-' . uniqid(),
            'mode' => 'SEA',
            'status' => 'ACTIVE',
        ]);

        return [$origin, $destination, $carrier];
    }

    public function test_api_authentication_login_invalid_login_and_unauthenticated_rejection(): void
    {
        $user = $this->createTestUser('operator', 'op@cargotrace.test');

        $this->getJson('/api/user')->assertStatus(401);
        $this->getJson('/api/shipments')->assertStatus(401);

        $this->postJson('/api/login', [
            'email' => 'op@cargotrace.test',
            'password' => 'wrong-password',
        ])->assertStatus(401)->assertJsonPath('success', false);

        $login = $this->postJson('/api/login', [
            'email' => 'op@cargotrace.test',
            'password' => 'password123',
        ]);

        $login->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.role', 'operator');

        $token = $login->json('data.token');
        $this->assertNotEmpty($token);

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertStatus(200)
            ->assertJsonPath('data.user.email', $user->email);
    }

    public function test_web_routes_require_login_and_enforce_roles(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');

        $customer = $this->createTestUser('customer');
        [$origin, $destination, $carrier] = $this->createRouteSeed();

        $this->actingAs($customer)
            ->post('/dashboard/shipments', [
                'shipment_number' => 'WEB-DENY-01',
                'cargo_type' => '20ft Dry',
                'weight' => 100,
                'origin_id' => $origin->id,
                'destination_id' => $destination->id,
                'carrier_id' => $carrier->id,
            ])
            ->assertStatus(403);
    }

    public function test_valid_status_transition_records_historical_tracking_event(): void
    {
        $operator = $this->createTestUser('operator');
        [$origin, $destination, $carrier] = $this->createRouteSeed();

        $service = app(ShipmentWorkflowService::class);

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
        ], $operator->id);

        $service->transitionStatus($shipment->id, 'BOOKED', 'Slot booked', $origin->id, null, null, null, $operator->id);
        $updated = $service->transitionStatus($shipment->id, 'PICKED_UP', 'Picked up at port', $origin->id, null, null, null, $operator->id);

        $this->assertEquals('PICKED_UP', $updated->status);
        $this->assertEquals(3, TrackingEvent::where('shipment_id', $shipment->id)->count());
    }

    public function test_delivered_shipment_cannot_transition_back_to_earlier_status(): void
    {
        $operator = $this->createTestUser('operator');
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
        ], $operator->id);

        $service->transitionStatus($shipment->id, 'IN_TRANSIT', null, null, null, null, null, $operator->id);
        $service->transitionStatus($shipment->id, 'DELIVERED', null, null, null, null, null, $operator->id);

        $this->expectException(ValidationException::class);
        $service->transitionStatus($shipment->id, 'IN_TRANSIT', null, null, null, null, null, $operator->id);
    }

    public function test_delay_evaluation_computes_severity_correctly(): void
    {
        $user = $this->createTestUser('operator');
        [$origin, $destination, $carrier] = $this->createRouteSeed();
        $service = app(ShipmentWorkflowService::class);

        $shipment = Shipment::create([
            'shipment_number' => 'TRC-TEST-103',
            'user_id' => $user->id,
            'cargo_type' => 'Medical',
            'weight' => 8.0,
            'origin_id' => $origin->id,
            'destination_id' => $destination->id,
            'carrier_id' => $carrier->id,
            'status' => 'IN_TRANSIT',
            'expected_departure' => now()->subDays(2),
            'expected_arrival' => now()->subHours(30),
        ]);

        $highResult = $service->evaluateDelay($shipment, null, 12);
        $this->assertTrue($highResult['is_delayed']);
        $this->assertEquals('HIGH', $highResult['severity']);
        $this->assertTrue($highResult['exceeds_threshold']);

        $lowShipment = Shipment::create([
            'shipment_number' => 'TRC-TEST-104',
            'user_id' => $user->id,
            'cargo_type' => 'Food',
            'weight' => 4.0,
            'origin_id' => $origin->id,
            'destination_id' => $destination->id,
            'carrier_id' => $carrier->id,
            'status' => 'IN_TRANSIT',
            'expected_departure' => now()->subDay(),
            'expected_arrival' => now()->subHours(4),
        ]);

        $lowResult = $service->evaluateDelay($lowShipment, null, 12);
        $this->assertTrue($lowResult['is_delayed']);
        $this->assertEquals('LOW', $lowResult['severity']);
        $this->assertFalse($lowResult['exceeds_threshold']);
    }

    public function test_api_creates_shipment_enforces_roles_and_isolates_customers(): void
    {
        $operator = $this->createTestUser('operator');
        $customerA = $this->createTestUser('customer');
        $customerB = $this->createTestUser('customer');
        [$origin, $destination, $carrier] = $this->createRouteSeed();

        Sanctum::actingAs($operator);
        $createResponse = $this->postJson('/api/shipments', [
            'shipment_number' => 'TRC-API-201',
            'user_id' => $customerA->id,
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

        $shipmentId = $createResponse->json('data.id');

        // Customer cannot create shipments
        Sanctum::actingAs($customerA);
        $this->postJson('/api/shipments', [
            'shipment_number' => 'TRC-API-202',
            'cargo_type' => 'Apparel',
            'weight' => 10.0,
            'origin_id' => $origin->id,
            'destination_id' => $destination->id,
            'carrier_id' => $carrier->id,
        ])->assertStatus(403);

        // Customer A can view their own shipment
        $this->getJson("/api/shipments/{$shipmentId}")->assertStatus(200);

        // Customer B is forbidden from viewing Customer A's shipment
        Sanctum::actingAs($customerB);
        $this->getJson("/api/shipments/{$shipmentId}")->assertStatus(403);
        $this->getJson("/api/shipments/{$shipmentId}/tracking")->assertStatus(403);
        $this->getJson('/api/shipments')->assertStatus(200)->assertJsonCount(0, 'data.data');
    }

    public function test_exception_lifecycle_creates_audit_log_and_notification(): void
    {
        $operator = $this->createTestUser('operator');
        $customer = $this->createTestUser('customer');
        [$origin, $destination, $carrier] = $this->createRouteSeed();

        Sanctum::actingAs($operator);
        $shipment = app(ShipmentWorkflowService::class)->createShipment([
            'shipment_number' => 'TRC-EXC-401',
            'user_id' => $customer->id,
            'cargo_type' => 'Machinery',
            'weight' => 500,
            'origin_id' => $origin->id,
            'destination_id' => $destination->id,
            'carrier_id' => $carrier->id,
            'status' => 'CREATED',
            'expected_arrival' => now()->subHours(15)->toDateTimeString(),
        ], $operator->id);

        $excResponse = $this->postJson("/api/shipments/{$shipment->id}/exceptions", [
            'exception_type' => 'CUSTOMS_HOLD',
            'description' => 'Awaiting customs clearance.',
        ]);

        $excResponse->assertStatus(201)
            ->assertJsonPath('data.exception_type', 'CUSTOMS_HOLD')
            ->assertJsonPath('data.status', 'OPEN')
            ->assertJsonPath('data.severity', 'MEDIUM');

        $excId = $excResponse->json('data.id');

        $this->patchJson("/api/exceptions/{$excId}", [
            'status' => 'RESOLVED',
        ])->assertStatus(200)->assertJsonPath('data.status', 'RESOLVED');

        $this->assertGreaterThan(0, AuditLog::count());
        $this->assertGreaterThan(0, CargoNotification::where('user_id', $customer->id)->count());
    }

    public function test_shipment_weather_endpoint_returns_weather_data_when_external_api_succeeds(): void
    {
        $operator = $this->createTestUser('operator');
        [$origin, $destination, $carrier] = $this->createRouteSeed();

        $shipment = app(ShipmentWorkflowService::class)->createShipment([
            'shipment_number' => 'TRC-WTH-301',
            'cargo_type' => 'Cold Chain',
            'weight' => 15.0,
            'origin_id' => $origin->id,
            'destination_id' => $destination->id,
            'carrier_id' => $carrier->id,
            'status' => 'CREATED',
            'expected_departure' => now()->toDateTimeString(),
            'expected_arrival' => now()->addDay()->toDateTimeString(),
        ], $operator->id);

        Http::fake([
            '*' => Http::response([
                'current' => [
                    'temperature_2m' => 29.5,
                    'wind_speed_10m' => 14.2,
                    'weather_code' => 1,
                ],
            ], 200),
        ]);

        Sanctum::actingAs($operator);
        $response = $this->getJson("/api/shipments/{$shipment->id}/weather");

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.origin_weather.available', true)
            ->assertJsonPath('data.origin_weather.temperature_c', 29.5);
    }

    public function test_shipment_weather_endpoint_falls_back_when_external_api_fails(): void
    {
        $operator = $this->createTestUser('operator');
        [$origin, $destination, $carrier] = $this->createRouteSeed();

        $shipment = app(ShipmentWorkflowService::class)->createShipment([
            'shipment_number' => 'TRC-WTH-302',
            'cargo_type' => 'Cold Chain',
            'weight' => 15.0,
            'origin_id' => $origin->id,
            'destination_id' => $destination->id,
            'carrier_id' => $carrier->id,
            'status' => 'CREATED',
            'expected_departure' => now()->toDateTimeString(),
            'expected_arrival' => now()->addDay()->toDateTimeString(),
        ], $operator->id);

        Http::fake([
            '*' => Http::response(['error' => 'Service unavailable'], 500),
        ]);

        Sanctum::actingAs($operator);
        $response = $this->getJson("/api/shipments/{$shipment->id}/weather");

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.origin_weather.available', false)
            ->assertJsonPath('data.origin_weather.source', 'fallback');
    }

    public function test_database_seeder_populates_roles_carriers_locations_and_shipments(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('users', ['email' => 'admin@cargotrace.test', 'role' => 'admin']);
        $this->assertDatabaseHas('users', ['email' => 'operator@cargotrace.test', 'role' => 'operator']);
        $this->assertDatabaseHas('users', ['email' => 'rayyan@cargo.test', 'role' => 'customer']);
        $this->assertGreaterThanOrEqual(5, Carrier::count());
        $this->assertGreaterThanOrEqual(10, Location::count());
        $this->assertDatabaseHas('shipments', ['shipment_number' => 'SEA-2026-001']);
    }

    public function test_dashboard_and_tracking_views_render_for_all_roles(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@cargotrace.test')->firstOrFail();
        $operator = User::where('email', 'operator@cargotrace.test')->firstOrFail();
        $customer = User::where('email', 'rayyan@cargo.test')->firstOrFail();

        $this->get('/login')->assertStatus(200);
        $this->actingAs($admin)->get('/dashboard')->assertStatus(200)->assertSee('Audit Log');
        $this->actingAs($operator)->get('/dashboard')->assertStatus(200)->assertSee('SEA-2026-001');
        $this->actingAs($customer)->get('/dashboard')->assertStatus(200)
            ->assertSee('SEA-2026-001')
            ->assertDontSee('SEA-2026-003');

        $this->actingAs($customer)->get('/tracking-view/SEA-2026-001')->assertStatus(200);
        $this->actingAs($customer)->get('/tracking-view/SEA-2026-003')->assertStatus(403);
    }
}
