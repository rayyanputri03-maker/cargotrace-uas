<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CargoNotification;
use App\Models\Carrier;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Models\TrackingEvent;
use App\Models\User;
use App\Services\HubWeatherService;
use App\Services\ShipmentWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CargoApiController extends Controller
{
    public function __construct(
        private readonly ShipmentWorkflowService $workflow,
        private readonly HubWeatherService $weather
    ) {
    }

    private function canAccessShipment(User $user, Shipment $shipment): bool
    {
        if ($user->hasRole('admin', 'operator')) {
            return true;
        }

        return (int) $shipment->user_id === (int) $user->id;
    }

    private function findAuthorizedShipment(Request $request, $id, array $with = []): array
    {
        $shipment = Shipment::with($with)->find($id);
        if (!$shipment) {
            return [null, response()->json([
                'success' => false,
                'message' => 'Shipment not found.',
            ], 404)];
        }

        $user = $request->user();
        if (!$user || !$this->canAccessShipment($user, $shipment)) {
            return [null, response()->json([
                'success' => false,
                'message' => 'Forbidden. You do not have access to this shipment.',
            ], 403)];
        }

        return [$shipment, null];
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:150|unique:users,email',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $user = User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'role' => 'customer',
        ]);

        $token = $user->createToken('cargotrace-api')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'User registered successfully.',
            'data' => [
                'user' => $user,
                'role' => $user->normalizedRole(),
                'token' => $token,
                'token_type' => 'Bearer',
            ],
        ], 201);
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', strtolower(trim($validated['email'])))->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials.',
            ], 401);
        }

        $token = $user->createToken('cargotrace-api')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login successful.',
            'data' => [
                'user' => $user,
                'role' => $user->normalizedRole(),
                'token' => $token,
                'token_type' => 'Bearer',
            ],
        ], 200);
    }

    public function logout(Request $request)
    {
        $token = $request->user()?->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ], 200);
    }

    public function me(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'user' => $user,
                'role' => $user->normalizedRole(),
                'unread_notifications' => Schema::hasTable('notifications')
                    ? CargoNotification::where('user_id', $user->id)->where('is_read', false)->count()
                    : 0,
            ],
        ], 200);
    }

    public function indexShipments(Request $request)
    {
        $user = $request->user();
        $statusCol = $this->workflow->statusColumn();

        $query = Shipment::with(['origin', 'destination', 'carrier', 'exceptions', 'user:id,name,email,role']);

        if ($user->isCustomer()) {
            $query->where('user_id', $user->id);
        }

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('shipment_number', 'like', "%{$search}%")
                    ->orWhere('cargo_type', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where($statusCol, strtoupper(trim($request->input('status'))));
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

        if ($request->filled('date_from')) {
            $query->whereDate('expected_arrival', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('expected_arrival', '<=', $request->input('date_to'));
        }

        if ($request->filled('delayed')) {
            $delayedFlag = filter_var($request->input('delayed'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($delayedFlag === true) {
                $query->where($statusCol, '!=', 'DELIVERED')
                    ->where(function ($q) {
                        $q->whereColumn('estimated_arrival', '>', 'expected_arrival')
                            ->orWhere(function ($sub) {
                                $sub->whereNull('estimated_arrival')
                                    ->where('expected_arrival', '<', now());
                            });
                    });
            } elseif ($delayedFlag === false) {
                $query->where(function ($q) use ($statusCol) {
                    $q->where($statusCol, 'DELIVERED')
                        ->orWhere(function ($sub) {
                            $sub->whereNotNull('estimated_arrival')
                                ->whereColumn('estimated_arrival', '<=', 'expected_arrival');
                        })
                        ->orWhere(function ($sub) {
                            $sub->whereNull('estimated_arrival')
                                ->where('expected_arrival', '>=', now());
                        });
                });
            }
        }

        $allowedSorts = ['id', 'shipment_number', 'expected_arrival', 'expected_departure', 'created_at', 'weight'];
        $sortBy = in_array($request->input('sort_by'), $allowedSorts, true) ? $request->input('sort_by') : 'id';
        $sortDir = strtolower((string) $request->input('sort_dir')) === 'asc' ? 'asc' : 'desc';

        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
        $shipments = $query->orderBy($sortBy, $sortDir)->paginate($perPage);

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
        $validated = $request->validate([
            'shipment_number' => 'required|string|max:50|unique:shipments,shipment_number',
            'user_id' => 'nullable|exists:users,id',
            'cargo_type' => 'required|string|max:100',
            'weight' => 'required|numeric|min:0.01',
            'volume' => 'nullable|numeric|min:0.01',
            'origin_id' => 'required|exists:locations,id',
            'destination_id' => 'required|exists:locations,id|different:origin_id',
            'carrier_id' => 'nullable|exists:carriers,id',
            'status' => 'nullable|in:CREATED,BOOKED',
            'expected_departure' => 'nullable|date',
            'expected_arrival' => 'nullable|date',
            'estimated_arrival' => 'nullable|date',
            'description' => 'nullable|string|max:255',
            'items' => 'nullable|array',
            'items.*.item_name' => 'required_with:items|string|max:150',
            'items.*.sku' => 'nullable|string|max:60',
            'items.*.quantity' => 'nullable|integer|min:1',
            'items.*.weight' => 'nullable|numeric|min:0.01',
        ]);

        $validated['status'] = $validated['status'] ?? 'CREATED';

        $shipment = $this->workflow->createShipment($validated, $request->user()->id);
        $shipment->load(['origin', 'destination', 'carrier', 'items']);

        return response()->json([
            'success' => true,
            'message' => 'Shipment created successfully.',
            'data' => $shipment,
        ], 201);
    }

    public function showShipment(Request $request, $id)
    {
        [$shipment, $error] = $this->findAuthorizedShipment(
            $request,
            $id,
            ['origin', 'destination', 'carrier', 'exceptions', 'trackingEvents.location', 'trackingEvents.user:id,name,role', 'items']
        );

        if ($error) {
            return $error;
        }

        $shipment->delay_evaluation = $this->workflow->evaluateDelay($shipment);
        $latestEvent = $shipment->trackingEvents->last();
        $shipment->current_location = $latestEvent?->location ?? $shipment->origin;

        return response()->json([
            'success' => true,
            'data' => $shipment,
        ], 200);
    }

    public function updateShipment(Request $request, $id)
    {
        $shipment = Shipment::find($id);

        if (!$shipment) {
            return response()->json([
                'success' => false,
                'message' => 'Shipment not found.',
            ], 404);
        }

        $validated = $request->validate([
            'status' => 'nullable|in:CREATED,BOOKED,PICKED_UP,IN_TRANSIT,DELIVERED',
            'cargo_type' => 'nullable|string|max:100',
            'weight' => 'nullable|numeric|min:0.01',
            'volume' => 'nullable|numeric|min:0.01',
            'expected_arrival' => 'nullable|date',
            'estimated_arrival' => 'nullable|date',
            'location_id' => 'nullable|exists:locations,id',
            'description' => 'nullable|string|max:255',
        ]);

        if (!empty($validated['status'])) {
            try {
                $shipment = $this->workflow->transitionStatus(
                    (int) $id,
                    $validated['status'],
                    $validated['description'] ?? null,
                    isset($validated['location_id']) ? (int) $validated['location_id'] : null,
                    null,
                    null,
                    null,
                    $request->user()->id
                );
            } catch (ValidationException $e) {
                return response()->json([
                    'success' => false,
                    'message' => 'Status transition rejected by business rules.',
                    'errors' => $e->errors(),
                ], 422);
            }
        }

        $updates = [];
        foreach (['cargo_type', 'weight', 'volume', 'expected_arrival', 'estimated_arrival'] as $field) {
            if (array_key_exists($field, $validated) && $validated[$field] !== null) {
                $updates[$field] = is_string($validated[$field]) && $field === 'cargo_type'
                    ? trim($validated[$field])
                    : $validated[$field];
            }
        }
        if (!empty($updates)) {
            $shipment->update($updates);
        }

        $fresh = $shipment->fresh(['origin', 'destination', 'carrier']);
        $fresh->delay_evaluation = $this->workflow->evaluateDelay($fresh);

        return response()->json([
            'success' => true,
            'message' => 'Shipment updated successfully.',
            'data' => $fresh,
        ], 200);
    }

    public function destroyShipment(Request $request, $id)
    {
        $shipment = Shipment::find($id);

        if (!$shipment) {
            return response()->json([
                'success' => false,
                'message' => 'Shipment not found.',
            ], 404);
        }

        $shipmentNumber = $shipment->shipment_number;
        $shipmentId = $shipment->id;
        $shipment->delete();

        if (Schema::hasTable('audit_logs')) {
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'DELETE_SHIPMENT',
                'entity_type' => 'Shipment',
                'entity_id' => $shipmentId,
                'details' => json_encode(['shipment_number' => $shipmentNumber]),
                'ip_address' => $request->ip(),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Shipment deleted successfully.',
        ], 200);
    }

    public function getShipmentWeather(Request $request, $id)
    {
        [$shipment, $error] = $this->findAuthorizedShipment($request, $id, ['origin', 'destination']);
        if ($error) {
            return $error;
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

    public function getTracking(Request $request, $id)
    {
        [$shipment, $error] = $this->findAuthorizedShipment($request, $id, ['origin', 'destination']);
        if ($error) {
            return $error;
        }

        $events = TrackingEvent::with(['location', 'user:id,name,role'])
            ->where('shipment_id', $shipment->id)
            ->orderBy('event_time')
            ->orderBy('id')
            ->get();

        $latestEvent = $events->last();

        return response()->json([
            'success' => true,
            'data' => [
                'shipment_id' => $shipment->id,
                'shipment_number' => $shipment->shipment_number,
                'current_status' => $shipment->status,
                'current_location' => $latestEvent?->location ?? $shipment->origin,
                'events' => $events,
            ],
        ], 200);
    }

    public function storeTracking(Request $request, $id)
    {
        $shipment = Shipment::find($id);

        if (!$shipment) {
            return response()->json([
                'success' => false,
                'message' => 'Shipment not found.',
            ], 404);
        }

        $validated = $request->validate([
            'status' => 'required|in:CREATED,BOOKED,PICKED_UP,IN_TRANSIT,DELIVERED',
            'description' => 'required|string|max:255',
            'location_id' => 'nullable|exists:locations,id',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'event_time' => 'nullable|date',
            'estimated_arrival' => 'nullable|date',
        ]);

        try {
            $event = $this->workflow->addTrackingEvent((int) $id, $validated, $request->user()->id);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid tracking event or status transition.',
                'errors' => $e->errors(),
            ], 422);
        }

        $event->load(['location', 'user:id,name,role']);

        return response()->json([
            'success' => true,
            'message' => 'Tracking event recorded.',
            'data' => $event,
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
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'code' => 'nullable|string|max:40|unique:carriers,code',
            'contact_email' => 'nullable|email|max:150',
            'phone' => 'nullable|string|max:40',
            'mode' => 'nullable|in:SEA,AIR,LAND',
            'status' => 'nullable|in:ACTIVE,IN VOYAGE,STANDBY,MAINTENANCE',
        ]);

        $carrier = Carrier::create([
            'name' => trim($validated['name']),
            'code' => !empty($validated['code']) ? strtoupper(trim($validated['code'])) : null,
            'contact_email' => $validated['contact_email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'mode' => $validated['mode'] ?? 'SEA',
            'status' => $validated['status'] ?? 'ACTIVE',
        ]);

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
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'city' => 'required|string|max:100',
            'country' => 'required|string|max:100',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        $location = Location::create([
            'name' => trim($validated['name']),
            'city' => trim($validated['city']),
            'country' => trim($validated['country']),
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Location created successfully.',
            'data' => $location,
        ], 201);
    }

    public function indexExceptions(Request $request, $id)
    {
        [$shipment, $error] = $this->findAuthorizedShipment($request, $id);
        if ($error) {
            return $error;
        }

        $exceptions = ShipmentException::with('reporter:id,name,role')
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

        $exception = $this->workflow->createException((int) $id, $validated, $request->user()->id);

        return response()->json([
            'success' => true,
            'message' => 'Exception logged successfully.',
            'data' => $exception,
        ], 201);
    }

    public function updateException(Request $request, $id)
    {
        $exists = ShipmentException::where('id', $id)->exists();
        if (!$exists) {
            return response()->json([
                'success' => false,
                'message' => 'Exception not found.',
            ], 404);
        }

        $validated = $request->validate([
            'status' => 'required|in:OPEN,INVESTIGATING,RESOLVED',
        ]);

        $updated = $this->workflow->updateExceptionStatus((int) $id, $validated['status'], $request->user()->id);

        return response()->json([
            'success' => true,
            'message' => 'Exception updated successfully.',
            'data' => $updated,
        ], 200);
    }

    public function indexNotifications(Request $request)
    {
        $notifications = CargoNotification::with('shipment:id,shipment_number,status')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $notifications,
        ], 200);
    }

    public function markNotificationRead(Request $request, $id)
    {
        $notification = CargoNotification::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->first();

        if (!$notification) {
            return response()->json([
                'success' => false,
                'message' => 'Notification not found.',
            ], 404);
        }

        $notification->update([
            'is_read' => true,
            'read_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'data' => $notification,
        ], 200);
    }

    public function indexAuditLogs(Request $request)
    {
        $logs = AuditLog::with('user:id,name,email,role')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $logs,
        ], 200);
    }
}
