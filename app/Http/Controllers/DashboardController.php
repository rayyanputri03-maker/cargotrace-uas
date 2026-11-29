<?php

namespace App\Http\Controllers;

use App\Models\Carrier;
use App\Models\Location;
use App\Models\Shipment;
use App\Services\ShipmentWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __construct(private readonly ShipmentWorkflowService $workflow)
    {
    }

    public function index(Request $request)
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

        $shipments = $query->orderByDesc('id')->paginate(10)->withQueryString();

        $shipments->getCollection()->transform(function ($shipment) use ($statusCol) {
            $shipment->display_status = $shipment->{$statusCol} ?? 'CREATED';
            $shipment->delay_info = $this->workflow->evaluateDelay($shipment);
            return $shipment;
        });

        $locations = Location::orderBy('id')->get();
        $carriers = Carrier::orderBy('id')->get();

        $totalShipments = Shipment::count();
        $inTransitCount = Shipment::where($statusCol, 'IN_TRANSIT')->count();
        $deliveredCount = Shipment::where($statusCol, 'DELIVERED')->count();
        $openExceptionsCount = DB::table('shipment_exceptions')->where('status', 'OPEN')->count();

        $recentExceptions = DB::table('shipment_exceptions')
            ->join('shipments', 'shipment_exceptions.shipment_id', '=', 'shipments.id')
            ->select(
                'shipment_exceptions.*',
                'shipments.shipment_number'
            )
            ->orderByDesc('shipment_exceptions.id')
            ->limit(10)
            ->get();

        return view('dashboard', compact(
            'shipments',
            'locations',
            'carriers',
            'totalShipments',
            'inTransitCount',
            'deliveredCount',
            'openExceptionsCount',
            'recentExceptions'
        ));
    }

    public function store(Request $request)
    {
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

        $this->workflow->createShipment($validated);

        return redirect('/dashboard')->with('success', 'New shipment created successfully.');
    }

    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => 'required|in:CREATED,PICKED_UP,IN_TRANSIT,DELIVERED',
            'description' => 'nullable|string|max:255',
        ]);

        $this->workflow->transitionStatus((int) $id, $validated['status'], $validated['description'] ?? null);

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

        $this->workflow->createException((int) $validated['shipment_id'], $validated);

        return redirect('/dashboard')->with('success', 'Shipment exception recorded successfully.');
    }

    public function updateException(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => 'required|in:OPEN,INVESTIGATING,RESOLVED',
        ]);

        $this->workflow->updateExceptionStatus((int) $id, $validated['status']);

        return redirect('/dashboard')->with('success', 'Exception status updated successfully.');
    }
}