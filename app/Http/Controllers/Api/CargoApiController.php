<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Carrier;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\User;
use App\Services\HubWeatherService;
use App\Services\ShipmentWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CargoApiController extends Controller
{
    public function __construct(private readonly ShipmentWorkflowService $workflow,
    private readonly HubWeatherService $weather
    ) {
    }

    private function authorizeRoles(Request $request, array $allowedRoles)
    {
        $user = $request->user() ?? auth()->user();

        if (!$user && $request->hasHeader('X-User-Id')) {
            $user = User::find((int) $request->header('X-User-Id'));
        }

        $role = 'operator';
        if ($user && Schema::hasColumn('users', 'role') && !empty($user->role)) {
            $role = strtolower((string) $user->role);
        } elseif ($request->hasHeader('X-User-Role')) {
            $role = strtolower((string) $request->header('X-User-Role'));
        }

        if ($role === 'logistics_operator' || $role === 'logistics operator') {
            $role = 'operator';
        } elseif ($role === 'administrator') {
            $role = 'admin';
        }

        $normalizedAllowed = array_map(fn ($r) => strtolower($r), $allowedRoles);

        if (!in_array($role, $normalizedAllowed, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden. Your role does not have permission for this resource.',
                'current_role' => $role,
            ], 403);
        }

        return null;
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:150|unique:users,email',
            'password' => 'required|string|min:6',
            'role' => 'nullable|in:admin,operator,customer',
        ]);

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ];

        if (Schema::hasColumn('users', 'role')) {
            $data['role'] = $validated['role'] ?? 'customer';
        }

        $user = User::create($data);

        return response()->json([
            'success' => true,
            'message' => 'User registered successfully.',
            'data' => $user,
        ], 201);
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials.',
            ], 401);
        }

        return response()->json([
            'success' => true,
            'message' => 'Login successful.',
            'data' => [
                'user' => $user,
                'role' => Schema::hasColumn('users', 'role') ? ($user->role ?? 'customer') : 'operator',
            ],
        ], 200);
    }

    public function logout(Request $request)
    {
        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ], 200);
    }

    public function me(Request $request)
    {
        $user = $request->user() ?? User::first();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        return response()->json([
            'success' => true,
            'data' => $user,
        ], 200);
    }

    public function indexShipments(Request $request)
    {
        $statusCol = $this->workflow->statusColumn();
        $query = Shipment::with(['origin', 'destination', 'carrier', 'exceptions']);

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where('shipment_number', 'like', "%{$search}%");
        }

        if ($request->filled('status')) {
            $query->where($statusCol, $request->input('status'));
        }

        if ($request->filled('carrier_id') && Schema::hasColumn('shipments', 'carrier_id')) {
            $query->where('carrier_id', $request->input('carrier_id'));
        }

        if ($request->filled('origin_id')) {
            $query->where('origin_id', $request->input('origin_id'));
        }

        if ($request->filled('destination_id')) {
            $query->where('destination_id', $request->input('destination_id'));
        }

        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
        $shipments = $query->orderByDesc('id')->paginate($perPage);

        $shipments->getCollection()->transform(function ($shipment) use ($statusCol) {
            $shipment->current_status = $shipment->{$statusCol} ?? 'CREATED';
            $shipment->delay_evaluation = $this->workflow->evaluateDelay($shipment);
            return $shipment;
        });

        return response()->json([
            'success' => true,
            'data' => $shipments,
        ], 200);
    }

    public function storeShipment(Request $request)
    {
        if ($denied = $this->authorizeRoles($request, ['admin', 'operator'])) {
            return $denied;
        }

        $validated = $request->validate([
            'shipment_number' => 'required|string|max:50|unique:shipments,shipment_number',
            'cargo_type' => 'required|string|max:100',
            'weight' => 'required|numeric|min:0.01',
            'origin_id' => 'required|exists:locations,id',
            'destination_id' => 'required|exists:locations,id|different:origin_id',
            'carrier_id' => 'nullable|exists:carriers,id',
            'status' => 'required|in:CREATED,PICKED_UP,IN_TRANSIT,DELIVERED',
            'expected_departure' => 'nullable|date',
            'expected_arrival' => 'nullable|date',
            'description' => 'nullable|string|max:255',
        ]);

        $shipment = $this->workflow->createShipment($validated);
        $shipment->load(['origin', 'destination', 'carrier']);

        return response()->json([
            'success' => true,
            'message' => 'Shipment created successfully.',
            'data' => $shipment,
        ], 201);
    }

    public function showShipment($id)
    {
        $shipment = Shipment::with(['origin', 'destination', 'carrier', 'exceptions', 'trackingEvents'])->find($id);

        if (!$shipment) {
            return response()->json([
                'success' => false,
                'message' => 'Shipment not found.',
            ], 404);
        }

        $shipment->delay_evaluation = $this->workflow->evaluateDelay($shipment);

        return response()->json([
            'success' => true,
            'data' => $shipment,
        ], 200);
    }

    public function updateShipment(Request $request, $id)
    {
        if ($denied = $this->authorizeRoles($request, ['admin', 'operator'])) {
            return $denied;
        }

        $shipment = Shipment::find($id);

        if (!$shipment) {
            return response()->json([
                'success' => false,
                'message' => 'Shipment not found.',
            ], 404);
        }

        $validated = $request->validate([
            'status' => 'nullable|in:CREATED,PICKED_UP,IN_TRANSIT,DELIVERED',
            'cargo_type' => 'nullable|string|max:100',
            'weight' => 'nullable|numeric|min:0.01',
            'expected_arrival' => 'nullable|date',
            'description' => 'nullable|string|max:255',
        ]);

        if (!empty($validated['status'])) {
            try {
                $shipment = $this->workflow->transitionStatus((int) $id, $validated['status'], $validated['description'] ?? null);
            } catch (ValidationException $e) {
                return response()->json([
                    'success' => false,
                    'message' => 'Status transition rejected by business rules.',
                    'errors' => $e->errors(),
                ], 422);
            }
        }

        $updates = [];
        if (isset($validated['cargo_type'])) {
            $updates['cargo_type'] = trim($validated['cargo_type']);
        }
        if (isset($validated['weight'])) {
            $updates['weight'] = $validated['weight'];
        }
        if (isset($validated['expected_arrival'])) {
            $updates['expected_arrival'] = $validated['expected_arrival'];
        }
        if (!empty($updates)) {
            $shipment->update($updates);
        }

        return response()->json([
            'success' => true,
            'message' => 'Shipment updated successfully.',
            'data' => $shipment->fresh(['origin', 'destination', 'carrier']),
        ], 200);
    }

    public function destroyShipment(Request $request, $id)
    {
        if ($denied = $this->authorizeRoles($request, ['admin'])) {
            return $denied;
        }

        $shipment = Shipment::find($id);

        if (!$shipment) {
            return response()->json([
                'success' => false,
                'message' => 'Shipment not found.',
            ], 404);
        }

        $shipment->delete();

        return response()->json([
            'success' => true,
            'message' => 'Shipment deleted successfully.',
        ], 200);
    }

    public function getShipmentWeather($id)
    {
        $shipment = Shipment::with(['origin', 'destination'])->find($id);

        if (!$shipment) {
            return response()->json([
                'success' => false,
                'message' => 'Shipment not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'shipment_id' => $shipment->id,
                'shipment_number' => $shipment->shipment_number,
                'origin_weather' => $this->weather->getLocationWeather($shipment->origin),
                'destination_weather' => $this->weather->getLocationWeather($shipment->destination),
            ],
        ], 200);
    }

    public function getTracking($id)
    {
        $shipment = Shipment::with(['origin', 'destination'])->find($id);

        if (!$shipment) {
            return response()->json([
                'success' => false,
                'message' => 'Shipment not found.',
            ], 404);
        }

        $events = TrackingEvent::where('shipment_id', $shipment->id)->orderBy('id')->get();

        return response()->json([
            'success' => true,
            'data' => [
                'shipment_id' => $shipment->id,
                'shipment_number' => $shipment->shipment_number,
                'events' => $events,
            ],
        ], 200);
    }

    public function storeTracking(Request $request, $id)
    {
        if ($denied = $this->authorizeRoles($request, ['admin', 'operator'])) {
            return $denied;
        }

        $shipment = Shipment::find($id);

        if (!$shipment) {
            return response()->json([
                'success' => false,
                'message' => 'Shipment not found.',
            ], 404);
        }

        $validated = $request->validate([
            'status' => 'required|in:CREATED,PICKED_UP,IN_TRANSIT,DELIVERED',
            'description' => 'required|string|max:255',
        ]);

        try {
            $this->workflow->transitionStatus((int) $id, $validated['status'], $validated['description']);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid tracking status transition.',
                'errors' => $e->errors(),
            ], 422);
        }

        $latestEvent = TrackingEvent::where('shipment_id', $shipment->id)->orderByDesc('id')->first();

        return response()->json([
            'success' => true,
            'message' => 'Tracking event recorded.',
            'data' => $latestEvent,
        ], 201);
    }

    public function indexCarriers()
    {
        return response()->json([
            'success' => true,
            'data' => Carrier::orderBy('id')->get(),
        ], 200);
    }

    public function storeCarrier(Request $request)
    {
        if ($denied = $this->authorizeRoles($request, ['admin'])) {
            return $denied;
        }

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'code' => 'nullable|string|max:40',
            'contact_email' => 'nullable|email|max:150',
        ]);

        $payload = ['name' => trim($validated['name'])];
        if (!empty($validated['code']) && Schema::hasColumn('carriers', 'code')) {
            $payload['code'] = strtoupper(trim($validated['code']));
        }
        if (!empty($validated['contact_email']) && Schema::hasColumn('carriers', 'contact_email')) {
            $payload['contact_email'] = trim($validated['contact_email']);
        }

        $carrier = Carrier::create($payload);

        return response()->json([
            'success' => true,
            'message' => 'Carrier created successfully.',
            'data' => $carrier,
        ], 201);
    }

    public function indexLocations()
    {
        return response()->json([
            'success' => true,
            'data' => Location::orderBy('id')->get(),
        ], 200);
    }

    public function storeLocation(Request $request)
    {
        if ($denied = $this->authorizeRoles($request, ['admin'])) {
            return $denied;
        }

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'city' => 'required|string|max:100',
            'country' => 'nullable|string|max:100',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        $payload = [
            'name' => trim($validated['name']),
            'city' => trim($validated['city']),
        ];
        if (!empty($validated['country']) && Schema::hasColumn('locations', 'country')) {
            $payload['country'] = trim($validated['country']);
        }
        if (isset($validated['latitude']) && Schema::hasColumn('locations', 'latitude')) {
            $payload['latitude'] = $validated['latitude'];
        }
        if (isset($validated['longitude']) && Schema::hasColumn('locations', 'longitude')) {
            $payload['longitude'] = $validated['longitude'];
        }

        $location = Location::create($payload);

        return response()->json([
            'success' => true,
            'message' => 'Location created successfully.',
            'data' => $location,
        ], 201);
    }

    public function indexExceptions($id)
    {
        $shipment = Shipment::find($id);
        if (!$shipment) {
            return response()->json([
                'success' => false,
                'message' => 'Shipment not found.',
            ], 404);
        }

        $exceptions = DB::table('shipment_exceptions')
            ->where('shipment_id', $shipment->id)
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $exceptions,
        ], 200);
    }

    public function storeException(Request $request, $id)
    {
        if ($denied = $this->authorizeRoles($request, ['admin', 'operator'])) {
            return $denied;
        }

        $shipment = Shipment::find($id);
        if (!$shipment) {
            return response()->json([
                'success' => false,
                'message' => 'Shipment not found.',
            ], 404);
        }

        $validated = $request->validate([
            'exception_type' => 'required|in:CUSTOMS_HOLD,WEATHER_DELAY,PORT_CONGESTION,DAMAGED,MISROUTED,DOCUMENTATION_ISSUE',
            'severity' => 'nullable|in:LOW,MEDIUM,HIGH',
            'estimated_arrival' => 'nullable|date',
            'description' => 'required|string|max:255',
        ]);

        $this->workflow->createException((int) $id, $validated);

        $latest = DB::table('shipment_exceptions')
            ->where('shipment_id', $shipment->id)
            ->orderByDesc('id')
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Exception logged successfully.',
            'data' => $latest,
        ], 201);
    }

    public function updateException(Request $request, $id)
    {
        if ($denied = $this->authorizeRoles($request, ['admin', 'operator'])) {
            return $denied;
        }

        $exists = DB::table('shipment_exceptions')->where('id', $id)->exists();
        if (!$exists) {
            return response()->json([
                'success' => false,
                'message' => 'Exception not found.',
            ], 404);
        }

        $validated = $request->validate([
            'status' => 'required|in:OPEN,INVESTIGATING,RESOLVED',
        ]);

        $this->workflow->updateExceptionStatus((int) $id, $validated['status']);

        $updated = DB::table('shipment_exceptions')->where('id', $id)->first();

        return response()->json([
            'success' => true,
            'message' => 'Exception updated successfully.',
            'data' => $updated,
        ], 200);
    }
}