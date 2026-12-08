<?php

namespace App\Http\Controllers;

use App\Models\Shipment;
use App\Services\HubWeatherService;
use App\Services\ShipmentWorkflowService;
use Illuminate\Http\Request;

class ShipmentController extends Controller
{
    public function __construct(
        private readonly HubWeatherService $weather,
        private readonly ShipmentWorkflowService $workflow
    ) {
    }

    public function track(Request $request, string $trackingNumber)
    {
        $code = strtoupper(trim($trackingNumber));
        $user = $request->user();

        $shipment = Shipment::with([
            'origin',
            'destination',
            'carrier',
            'items',
            'exceptions',
            'trackingEvents.location',
            'trackingEvents.user:id,name,role',
        ])->where('shipment_number', $code)->first();

        if (!$shipment) {
            return response()->json([
                'success' => false,
                'message' => 'Shipment not found.',
            ], 404);
        }

        if ($user && $user->isCustomer() && (int) $shipment->user_id !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden. You can only view your own shipments.',
            ], 403);
        }

        $shipment->delay_evaluation = $this->workflow->evaluateDelay($shipment);
        $latestEvent = $shipment->trackingEvents->last();
        $shipment->current_location = $latestEvent?->location ?? $shipment->origin;

        return response()->json([
            'success' => true,
            'data' => $shipment,
        ], 200);
    }

    public function trackView(Request $request, ?string $trackingNumber = null)
    {
        $user = $request->user();
        $code = $trackingNumber ?? $request->query('tracking_number');

        $shipmentsQuery = Shipment::with(['origin', 'destination'])->orderByDesc('id');
        if ($user && $user->isCustomer()) {
            $shipmentsQuery->where('user_id', $user->id);
        }
        $shipments = $shipmentsQuery->get();

        $shipment = null;
        if ($code) {
            $candidate = Shipment::with(['origin', 'destination', 'carrier', 'items', 'exceptions', 'trackingEvents.location'])
                ->where('shipment_number', strtoupper(trim($code)))
                ->first();

            if ($candidate && $user && $user->isCustomer() && (int) $candidate->user_id !== (int) $user->id) {
                abort(403, 'Forbidden. You can only view your own shipments.');
            }

            $shipment = $candidate;
        }

        if (!$shipment) {
            $shipment = $shipments->first();
            if ($shipment) {
                $shipment->load(['origin', 'destination', 'carrier', 'items', 'exceptions', 'trackingEvents.location']);
            }
        }

        $allShipments = $shipments;
        $resolvedNumber = $shipment?->shipment_number ?? strtoupper(trim((string) $code));

        $delayEvaluation = $shipment ? $this->workflow->evaluateDelay($shipment) : null;
        $latestEvent = $shipment?->trackingEvents?->last();
        $currentLocation = $latestEvent?->location ?? $shipment?->origin;

        $originWeather = $this->weather->getLocationWeather($shipment?->origin);
        $destinationWeather = $this->weather->getLocationWeather($shipment?->destination);

        return view('tracking', [
            'shipment' => $shipment,
            'shipments' => $shipments,
            'allShipments' => $allShipments,
            'trackingNumber' => $resolvedNumber,
            'delayEvaluation' => $delayEvaluation,
            'currentLocation' => $currentLocation,
            'originWeather' => $originWeather,
            'destinationWeather' => $destinationWeather,
        ]);
    }
}
