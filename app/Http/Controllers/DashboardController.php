<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CargoNotification;
use App\Models\Carrier;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Models\User;
use App\Services\ShipmentWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    public function __construct(private readonly ShipmentWorkflowService $workflow)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $statusCol = $this->workflow->statusColumn();

        $baseQuery = Shipment::query();
        if ($user->isCustomer()) {
            $baseQuery->where('user_id', $user->id);
        }

        // Real DB KPI metrics (across ALL accessible shipments, not just current page)
        $allAccessible = (clone $baseQuery)->with(['exceptions', 'trackingEvents'])->get();
        $totalShipments = $allAccessible->count();
        $createdCount = $allAccessible->whereIn($statusCol, ['CREATED', 'BOOKED'])->count();
        $pickedUpCount = $allAccessible->where($statusCol, 'PICKED_UP')->count();
        $inTransitCount = $allAccessible->where($statusCol, 'IN_TRANSIT')->count();
        $deliveredCount = $allAccessible->where($statusCol, 'DELIVERED')->count();

        $delayedCount = $allAccessible->filter(function ($s) {
            return $this->workflow->evaluateDelay($s)['is_delayed'];
        })->count();

        $delayRate = $totalShipments > 0 ? round(($delayedCount / $totalShipments) * 100, 1) : 0;

        $openExceptionsCount = $allAccessible->sum(function ($s) {
            return $s->exceptions ? $s->exceptions->whereIn('status', ['OPEN', 'INVESTIGATING'])->count() : 0;
        });

        // Carrier breakdown from DB
        $carriers = Carrier::withCount(['shipments' => function ($q) use ($user) {
            if ($user->isCustomer()) {
                $q->where('user_id', $user->id);
            }
        }])->orderBy('id')->get();

        // Filtered & paginated table query (server-side search, filter, sort, pagination)
        $query = (clone $baseQuery)->with(['origin', 'destination', 'carrier', 'exceptions', 'user:id,name,email']);

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('shipment_number', 'like', "%{$search}%")
                    ->orWhere('cargo_type', 'like', "%{$search}%")
                    ->orWhereHas('origin', fn ($oq) => $oq->where('name', 'like', "%{$search}%")->orWhere('city', 'like', "%{$search}%")->orWhere('country', 'like', "%{$search}%"))
                    ->orWhereHas('destination', fn ($dq) => $dq->where('name', 'like', "%{$search}%")->orWhere('city', 'like', "%{$search}%")->orWhere('country', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('status')) {
            $query->where($statusCol, $request->input('status'));
        }

        if ($request->filled('carrier_id')) {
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

        if ($request->input('delay_status') === 'delayed') {
            $query->where($statusCol, '!=', 'DELIVERED')
                ->where(function ($q) {
                    $q->whereColumn('estimated_arrival', '>', 'expected_arrival')
                        ->orWhere(function ($sub) {
                            $sub->whereNull('estimated_arrival')->where('expected_arrival', '<', now());
                        });
                });
        } elseif ($request->input('delay_status') === 'on_time') {
            $query->where(function ($q) use ($statusCol) {
                $q->where($statusCol, 'DELIVERED')
                    ->orWhere(function ($sub) {
                        $sub->whereNotNull('estimated_arrival')->whereColumn('estimated_arrival', '<=', 'expected_arrival');
                    })
                    ->orWhere(function ($sub) {
                        $sub->whereNull('estimated_arrival')->where('expected_arrival', '>=', now());
                    });
            });
        }

        $sortBy = in_array($request->input('sort_by'), ['id', 'shipment_number', 'expected_arrival', 'status'], true)
            ? $request->input('sort_by')
            : 'id';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';

        $shipments = $query->orderBy($sortBy, $sortDir)->paginate(10)->withQueryString();

        $shipments->getCollection()->transform(function ($shipment) use ($statusCol) {
            $shipment->display_status = $shipment->{$statusCol} ?? 'CREATED';
            $shipment->delay_info = $this->workflow->evaluateDelay($shipment);
            return $shipment;
        });

        $allDropdownShipments = (clone $baseQuery)
            ->with(['origin:id,city', 'destination:id,city'])
            ->orderByDesc('id')
            ->get(['id', 'shipment_number', 'origin_id', 'destination_id', $statusCol]);

        $locations = Location::orderBy('id')->get();
        $customers = $user->hasRole('admin', 'operator')
            ? User::where('role', 'customer')->orderBy('name')->get(['id', 'name', 'email'])
            : collect();

        $recentExceptionsQuery = ShipmentException::with(['shipment:id,shipment_number,user_id', 'reporter:id,name'])
            ->orderByDesc('id');
        if ($user->isCustomer()) {
            $recentExceptionsQuery->whereHas('shipment', fn ($q) => $q->where('user_id', $user->id));
        }
        $recentExceptions = $recentExceptionsQuery->limit(15)->get();

        $notifications = Schema::hasTable('notifications')
            ? CargoNotification::with('shipment:id,shipment_number')
                ->where('user_id', $user->id)
                ->orderByDesc('id')
                ->limit(15)
                ->get()
            : collect();
        $unreadNotificationsCount = $notifications->where('is_read', false)->count();

        $auditLogs = ($user->isAdmin() && Schema::hasTable('audit_logs'))
            ? AuditLog::with('user:id,name,role')->orderByDesc('id')->limit(30)->get()
            : collect();

        $usersList = $user->isAdmin()
            ? User::orderBy('id')->get(['id', 'name', 'email', 'role', 'created_at'])
            : collect();

        $delayThresholdHours = (int) config('cargotrace.delay_threshold_hours', 12);

        return view('dashboard', compact(
            'shipments',
            'allDropdownShipments',
            'locations',
            'carriers',
            'customers',
            'totalShipments',
            'createdCount',
            'pickedUpCount',
            'inTransitCount',
            'deliveredCount',
            'delayedCount',
            'delayRate',
            'openExceptionsCount',
            'recentExceptions',
            'notifications',
            'unreadNotificationsCount',
            'auditLogs',
            'usersList',
            'delayThresholdHours'
        ));
    }

    public function store(Request $request)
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
        ]);

        $validated['status'] = $validated['status'] ?? 'CREATED';

        $this->workflow->createShipment($validated, $request->user()->id);

        return redirect('/dashboard')->with('success', 'New shipment created successfully.');
    }

    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => 'required|in:CREATED,BOOKED,PICKED_UP,IN_TRANSIT,DELIVERED',
            'location_id' => 'nullable|exists:locations,id',
            'event_time' => 'nullable|date',
            'estimated_arrival' => 'nullable|date',
            'description' => 'nullable|string|max:255',
        ]);

        $shipment = Shipment::findOrFail($id);
        $currentStatus = strtoupper((string) $shipment->status);
        $targetStatus = strtoupper((string) $validated['status']);

        if ($currentStatus === $targetStatus) {
            $this->workflow->addTrackingEvent((int) $id, [
                'status' => $targetStatus,
                'location_id' => $validated['location_id'] ?? null,
                'event_time' => $validated['event_time'] ?? null,
                'estimated_arrival' => $validated['estimated_arrival'] ?? null,
                'description' => $validated['description'] ?? "Transit checkpoint logged at status {$targetStatus}.",
            ], $request->user()->id);

            return redirect('/dashboard')->with('success', 'Tracking checkpoint recorded successfully.');
        }

        $this->workflow->transitionStatus(
            (int) $id,
            $targetStatus,
            $validated['description'] ?? null,
            isset($validated['location_id']) ? (int) $validated['location_id'] : null,
            null,
            null,
            $validated['event_time'] ?? null,
            $request->user()->id
        );

        return redirect('/dashboard')->with('success', 'Shipment status updated successfully.');
    }

    public function storeException(Request $request)
    {
        $validated = $request->validate([
            'shipment_id' => 'required|exists:shipments,id',
            'exception_type' => 'required|in:CUSTOMS_HOLD,WEATHER_DELAY,PORT_CONGESTION,DAMAGED,MISROUTED,DOCUMENTATION_ISSUE',
            'severity' => 'nullable|in:LOW,MEDIUM,HIGH',
            'estimated_arrival' => 'nullable|date',
            'description' => 'required|string|max:255',
        ]);

        $this->workflow->createException((int) $validated['shipment_id'], $validated, $request->user()->id);

        return redirect('/dashboard')->with('success', 'Shipment exception recorded successfully.');
    }

    public function updateException(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => 'required|in:OPEN,INVESTIGATING,RESOLVED',
        ]);

        $this->workflow->updateExceptionStatus((int) $id, $validated['status'], $request->user()->id);

        return redirect('/dashboard')->with('success', 'Exception status updated successfully.');
    }

    public function storeCarrier(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:40|unique:carriers,code',
            'name' => 'required|string|max:120',
            'contact_email' => 'nullable|email|max:150',
            'phone' => 'nullable|string|max:40',
            'mode' => 'required|in:SEA,AIR,LAND',
            'status' => 'required|in:ACTIVE,IN VOYAGE,STANDBY,MAINTENANCE',
        ]);

        $carrier = Carrier::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'contact_email' => $validated['contact_email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'mode' => $validated['mode'],
            'status' => $validated['status'],
        ]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'CREATE_CARRIER',
            'entity_type' => 'Carrier',
            'entity_id' => $carrier->id,
            'details' => json_encode(['code' => $carrier->code, 'name' => $carrier->name]),
            'ip_address' => $request->ip(),
        ]);

        return redirect('/dashboard')->with('success', 'Carrier / vessel added successfully.');
    }

    public function storeLocation(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'city' => 'required|string|max:100',
            'country' => 'required|string|max:100',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);

        $location = Location::create([
            'name' => trim($validated['name']),
            'city' => trim($validated['city']),
            'country' => trim($validated['country']),
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
        ]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'CREATE_LOCATION',
            'entity_type' => 'Location',
            'entity_id' => $location->id,
            'details' => json_encode(['name' => $location->name, 'city' => $location->city]),
            'ip_address' => $request->ip(),
        ]);

        return redirect('/dashboard')->with('success', 'Port / location added successfully.');
    }

    public function storeUser(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:150|unique:users,email',
            'password' => 'required|string|min:6',
            'role' => 'required|in:admin,operator,customer',
        ]);

        $newUser = User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
        ]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'CREATE_USER',
            'entity_type' => 'User',
            'entity_id' => $newUser->id,
            'details' => json_encode(['email' => $newUser->email, 'role' => $newUser->role]),
            'ip_address' => $request->ip(),
        ]);

        return redirect('/dashboard')->with('success', 'User account created successfully.');
    }

    public function markNotificationRead(Request $request, $id)
    {
        CargoNotification::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->update(['is_read' => true, 'read_at' => now()]);

        return redirect('/dashboard')->with('success', 'Notification marked as read.');
    }

    public function markAllNotificationsRead(Request $request)
    {
        CargoNotification::where('user_id', $request->user()->id)
            ->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);

        return redirect('/dashboard')->with('success', 'All notifications marked as read.');
    }
}
