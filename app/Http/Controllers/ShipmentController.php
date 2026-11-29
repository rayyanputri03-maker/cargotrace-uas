<?php

namespace App\Http\Controllers;

use App\Models\Shipment;
use App\Services\HubWeatherService;
use Illuminate\Http\Request;

class ShipmentController extends Controller
{
    public function __construct(private readonly HubWeatherService $weather)
    {
    }

    public function track(string $trackingNumber)
    {
        $code = strtoupper(trim($trackingNumber));

        $shipment = Shipment::with(['origin', 'destination', 'carrier', 'exceptions', 'trackingEvents'])
            ->where('shipment_number', $code)
            ->first();

        if (!$shipment) {
            return response()->json([
                'success' => false,
                'message' => 'Shipment not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $shipment,
        ], 200);
    }

    public function trackView(Request $request, ?string $trackingNumber = null)
    {
        $code = $trackingNumber ?? $request->query('tracking_number');
        $shipments = Shipment::with(['origin', 'destination'])->orderByDesc('id')->get();

        $shipment = null;
        if ($code) {
            $shipment = Shipment::with(['origin', 'destination', 'carrier', 'exceptions', 'trackingEvents'])
                ->where('shipment_number', strtoupper(trim($code)))
                ->first();
        }

        if (!$shipment) {
            $shipment = $shipments->first();
            if ($shipment) {
                $shipment->load(['origin', 'destination', 'carrier', 'exceptions', 'trackingEvents']);
            }
        }

        $allShipments = $shipments;
        $trackingNumber = $shipment?->shipment_number ?? strtoupper(trim((string) $code));

        $originWeather = $this->weather->getLocationWeather($shipment?->origin);
        $destinationWeather = $this->weather->getLocationWeather($shipment?->destination);

        return view('tracking', compact(
            'shipment',
            'shipments',
            'allShipments',
            'trackingNumber',
            'originWeather',
            'destinationWeather'
        ));
    }
}