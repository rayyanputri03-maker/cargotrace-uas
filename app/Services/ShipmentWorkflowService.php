<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CargoNotification;
use App\Models\Carrier;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Models\TrackingEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ShipmentWorkflowService
{
    private const ALLOWED_TRANSITIONS = [
        'CREATED' => ['BOOKED', 'PICKED_UP', 'IN_TRANSIT'],
        'BOOKED' => ['PICKED_UP', 'IN_TRANSIT'],
        'PICKED_UP' => ['IN_TRANSIT', 'DELIVERED'],
        'IN_TRANSIT' => ['DELIVERED'],
        'DELIVERED' => [],
    ];

    public function statusColumn(): string
    {
        if (Schema::hasColumn('shipments', 'status')) {
            return 'status';
        }

        if (Schema::hasColumn('shipments', 'current_status')) {
            return 'current_status';
        }

        return 'status';
    }

    public function createShipment(array $validated, ?int $actorId = null): Shipment
    {
        $statusCol = $this->statusColumn();

        return DB::transaction(function () use ($validated, $statusCol, $actorId) {
            $resolvedActorId = $actorId ?? auth()->id() ?? User::value('id') ?? 1;
            $ownerUserId = !empty($validated['user_id']) ? (int) $validated['user_id'] : $resolvedActorId;
            $carrierId = !empty($validated['carrier_id'])
                ? (int) $validated['carrier_id']
                : (Carrier::value('id') ?? 1);

            $initialStatus = strtoupper((string) ($validated['status'] ?? 'CREATED'));

            $shipmentData = [
                'shipment_number' => strtoupper(trim($validated['shipment_number'])),
                'cargo_type' => trim($validated['cargo_type']),
                'weight' => $validated['weight'],
                'origin_id' => $validated['origin_id'],
                'destination_id' => $validated['destination_id'],
                $statusCol => $initialStatus,
            ];

            if (Schema::hasColumn('shipments', 'user_id')) {
                $shipmentData['user_id'] = $ownerUserId;
            }
            if (Schema::hasColumn('shipments', 'carrier_id')) {
                $shipmentData['carrier_id'] = $carrierId;
            }
            if (Schema::hasColumn('shipments', 'volume') && isset($validated['volume'])) {
                $shipmentData['volume'] = $validated['volume'];
            }
            if (Schema::hasColumn('shipments', 'expected_departure')) {
                $shipmentData['expected_departure'] = !empty($validated['expected_departure'])
                    ? $validated['expected_departure']
                    : now();
            }
            if (Schema::hasColumn('shipments', 'expected_arrival')) {
                $shipmentData['expected_arrival'] = !empty($validated['expected_arrival'])
                    ? $validated['expected_arrival']
                    : now()->addDays(2);
            }
            if (Schema::hasColumn('shipments', 'estimated_arrival') && !empty($validated['estimated_arrival'])) {
                $shipmentData['estimated_arrival'] = $validated['estimated_arrival'];
            }

            $shipment = Shipment::create($shipmentData);

            if (!empty($validated['items']) && is_array($validated['items']) && Schema::hasTable('shipment_items')) {
                foreach ($validated['items'] as $item) {
                    $shipment->items()->create([
                        'item_name' => $item['item_name'] ?? 'General Cargo',
                        'sku' => $item['sku'] ?? null,
                        'quantity' => (int) ($item['quantity'] ?? 1),
                        'weight' => $item['weight'] ?? null,
                        'volume' => $item['volume'] ?? null,
                        'description' => $item['description'] ?? null,
                    ]);
                }
            }

            $this->recordTrackingEvent(
                $shipment,
                $initialStatus,
                !empty($validated['description'])
                    ? trim($validated['description'])
                    : "Shipment created with status {$initialStatus}.",
                (int) $shipment->origin_id,
                $resolvedActorId
            );

            $this->notifyCustomer(
                $shipment,
                'SHIPMENT_CREATED',
                "Shipment {$shipment->shipment_number} Created",
                "Your shipment {$shipment->shipment_number} has been registered with status {$initialStatus}."
            );

            $this->recordAuditLog('CREATE_SHIPMENT', 'Shipment', $shipment->id, $resolvedActorId, [
                'shipment_number' => $shipment->shipment_number,
                'status' => $initialStatus,
                'owner_user_id' => $ownerUserId,
            ]);

            return $shipment;
        });
    }

    public function transitionStatus(
        int $shipmentId,
        string $newStatus,
        ?string $description = null,
        ?int $locationId = null,
        ?float $latitude = null,
        ?float $longitude = null,
        ?string $eventTime = null,
        ?int $actorId = null
    ): Shipment {
        $statusCol = $this->statusColumn();

        return DB::transaction(function () use ($shipmentId, $newStatus, $description, $locationId, $latitude, $longitude, $eventTime, $actorId, $statusCol) {
            $shipment = Shipment::lockForUpdate()->findOrFail($shipmentId);
            $currentStatus = strtoupper((string) ($shipment->{$statusCol} ?? 'CREATED'));
            $targetStatus = strtoupper(trim($newStatus));
            $resolvedActorId = $actorId ?? auth()->id() ?? User::value('id') ?? 1;

            if ($currentStatus === $targetStatus) {
                throw ValidationException::withMessages([
                    'status' => "Shipment is already in {$targetStatus} status.",
                ]);
            }

            if ($currentStatus === 'DELIVERED') {
                throw ValidationException::withMessages([
                    'status' => 'Delivered shipments are terminal and cannot revert to a previous status.',
                ]);
            }

            $allowedNext = self::ALLOWED_TRANSITIONS[$currentStatus] ?? [];
            if (!in_array($targetStatus, $allowedNext, true)) {
                $allowedText = empty($allowedNext) ? 'none' : implode(', ', $allowedNext);
                throw ValidationException::withMessages([
                    'status' => "Invalid status transition from {$currentStatus} to {$targetStatus}. Allowed next status: {$allowedText}.",
                ]);
            }

            $parsedTime = $this->validateEventTimestamp($shipment->id, $eventTime);

            $shipment->{$statusCol} = $targetStatus;
            if ($targetStatus === 'DELIVERED' && Schema::hasColumn('shipments', 'estimated_arrival') && empty($shipment->estimated_arrival)) {
                $shipment->estimated_arrival = $parsedTime;
            }
            $shipment->save();

            $note = ($description !== null && trim($description) !== '')
                ? trim($description)
                : "Shipment status transitioned from {$currentStatus} to {$targetStatus}.";

            $resolvedLocationId = $locationId ?: ($targetStatus === 'DELIVERED'
                ? ($shipment->destination_id ?? $shipment->origin_id)
                : ($shipment->origin_id ?? $shipment->destination_id));

            $this->recordTrackingEvent(
                $shipment,
                $targetStatus,
                $note,
                $resolvedLocationId ? (int) $resolvedLocationId : null,
                $resolvedActorId,
                $latitude,
                $longitude,
                $parsedTime
            );

            $this->notifyCustomer(
                $shipment,
                'STATUS_UPDATED',
                "Shipment {$shipment->shipment_number} is now {$targetStatus}",
                $note
            );

            $this->recordAuditLog('UPDATE_SHIPMENT_STATUS', 'Shipment', $shipment->id, $resolvedActorId, [
                'from' => $currentStatus,
                'to' => $targetStatus,
                'location_id' => $resolvedLocationId,
            ]);

            return $shipment;
        });
    }

    public function addTrackingEvent(int $shipmentId, array $validated, ?int $actorId = null): TrackingEvent
    {
        $statusCol = $this->statusColumn();

        return DB::transaction(function () use ($shipmentId, $validated, $actorId, $statusCol) {
            $shipment = Shipment::lockForUpdate()->findOrFail($shipmentId);
            $currentStatus = strtoupper((string) ($shipment->{$statusCol} ?? 'CREATED'));
            $targetStatus = strtoupper(trim((string) $validated['status']));
            $resolvedActorId = $actorId ?? auth()->id() ?? User::value('id') ?? 1;

            if ($currentStatus === 'DELIVERED' && $targetStatus !== 'DELIVERED') {
                throw ValidationException::withMessages([
                    'status' => 'Delivered shipments are terminal and cannot revert to a previous status.',
                ]);
            }

            if ($currentStatus === 'DELIVERED' && $targetStatus === 'DELIVERED') {
                throw ValidationException::withMessages([
                    'status' => 'Delivered shipments are terminal and cannot accept new lifecycle transitions.',
                ]);
            }

            $parsedTime = $this->validateEventTimestamp($shipment->id, $validated['event_time'] ?? null);

            if ($targetStatus !== $currentStatus) {
                $allowedNext = self::ALLOWED_TRANSITIONS[$currentStatus] ?? [];
                if (!in_array($targetStatus, $allowedNext, true)) {
                    $allowedText = empty($allowedNext) ? 'none' : implode(', ', $allowedNext);
                    throw ValidationException::withMessages([
                        'status' => "Invalid status transition from {$currentStatus} to {$targetStatus}. Allowed next status: {$allowedText}.",
                    ]);
                }

                $shipment->{$statusCol} = $targetStatus;
            }

            if (!empty($validated['estimated_arrival']) && Schema::hasColumn('shipments', 'estimated_arrival')) {
                $shipment->estimated_arrival = $validated['estimated_arrival'];
            } elseif ($targetStatus === 'DELIVERED' && Schema::hasColumn('shipments', 'estimated_arrival') && empty($shipment->estimated_arrival)) {
                $shipment->estimated_arrival = $parsedTime;
            }
            $shipment->save();

            $locationId = !empty($validated['location_id'])
                ? (int) $validated['location_id']
                : ($targetStatus === 'DELIVERED' ? $shipment->destination_id : $shipment->origin_id);

            $event = $this->recordTrackingEvent(
                $shipment,
                $targetStatus,
                trim((string) $validated['description']),
                $locationId ? (int) $locationId : null,
                $resolvedActorId,
                isset($validated['latitude']) ? (float) $validated['latitude'] : null,
                isset($validated['longitude']) ? (float) $validated['longitude'] : null,
                $parsedTime
            );

            $this->notifyCustomer(
                $shipment,
                'TRACKING_UPDATE',
                "Tracking update for {$shipment->shipment_number}",
                trim((string) $validated['description'])
            );

            $this->recordAuditLog('ADD_TRACKING_EVENT', 'TrackingEvent', $event->id, $resolvedActorId, [
                'shipment_id' => $shipment->id,
                'status' => $targetStatus,
                'location_id' => $locationId,
            ]);

            return $event;
        });
    }

    public function evaluateDelay(Shipment $shipment, ?string $estimatedArrivalInput = null, ?int $thresholdHours = null): array
    {
        $configuredThreshold = $thresholdHours ?? (int) config('cargotrace.delay_threshold_hours', 12);

        if (empty($shipment->expected_arrival)) {
            return [
                'is_delayed' => false,
                'delay_hours' => 0,
                'severity' => null,
                'exceeds_threshold' => false,
                'threshold_hours' => $configuredThreshold,
                'reason' => 'No expected arrival timestamp set.',
            ];
        }

        $expected = Carbon::parse($shipment->expected_arrival);

        $statusCol = $this->statusColumn();
        $isDelivered = strtoupper((string) ($shipment->{$statusCol} ?? '')) === 'DELIVERED';

        if ($estimatedArrivalInput) {
            $estimated = Carbon::parse($estimatedArrivalInput);
        } elseif (!empty($shipment->estimated_arrival)) {
            $estimated = Carbon::parse($shipment->estimated_arrival);
        } elseif ($isDelivered) {
            $deliveredEvent = $shipment->relationLoaded('trackingEvents')
                ? $shipment->trackingEvents->where('status', 'DELIVERED')->last()
                : $shipment->trackingEvents()->where('status', 'DELIVERED')->latest('event_time')->first();
            $estimated = $deliveredEvent?->event_time
                ? Carbon::parse($deliveredEvent->event_time)
                : Carbon::parse($shipment->updated_at ?? $shipment->expected_arrival);
        } else {
            $estimated = now();
        }

        if ($estimated->lessThanOrEqualTo($expected)) {
            return [
                'is_delayed' => false,
                'delay_hours' => 0,
                'severity' => null,
                'exceeds_threshold' => false,
                'threshold_hours' => $configuredThreshold,
                'expected_arrival' => $expected->toIso8601String(),
                'estimated_arrival' => $estimated->toIso8601String(),
                'reason' => 'Within expected arrival schedule.',
            ];
        }

        $delayHours = round($expected->floatDiffInHours($estimated), 2);
        $isDelayed = $delayHours > 0;

        if ($delayHours <= 6) {
            $severity = 'LOW';
        } elseif ($delayHours <= 24) {
            $severity = 'MEDIUM';
        } else {
            $severity = 'HIGH';
        }

        $exceedsThreshold = $delayHours > $configuredThreshold;

        return [
            'is_delayed' => $isDelayed,
            'delay_hours' => $delayHours,
            'severity' => $severity,
            'exceeds_threshold' => $exceedsThreshold,
            'threshold_hours' => $configuredThreshold,
            'expected_arrival' => $expected->toIso8601String(),
            'estimated_arrival' => $estimated->toIso8601String(),
            'reason' => "Estimated arrival is {$delayHours}h past expected arrival (threshold: {$configuredThreshold}h, severity: {$severity}).",
        ];
    }

    public function createException(int $shipmentId, array $validated, ?int $actorId = null): ShipmentException
    {
        return DB::transaction(function () use ($shipmentId, $validated, $actorId) {
            $shipment = Shipment::findOrFail($shipmentId);
            $resolvedActorId = $actorId ?? auth()->id() ?? User::value('id') ?? 1;

            if (!empty($validated['estimated_arrival']) && Schema::hasColumn('shipments', 'estimated_arrival')) {
                $shipment->estimated_arrival = $validated['estimated_arrival'];
                $shipment->save();
            }

            $delayEval = $this->evaluateDelay($shipment, $validated['estimated_arrival'] ?? null);
            $severity = $validated['severity'] ?? ($delayEval['severity'] ?? 'MEDIUM');
            $description = trim($validated['description']);

            if ($delayEval['is_delayed']) {
                $description .= " [{$delayEval['reason']}]";
            }

            $now = now();
            $data = [
                'shipment_id' => $shipment->id,
                'exception_type' => $validated['exception_type'],
                'status' => 'OPEN',
                'description' => $description,
                'reported_at' => $now,
            ];

            if (Schema::hasColumn('shipment_exceptions', 'severity')) {
                $data['severity'] = $severity;
            }
            if (Schema::hasColumn('shipment_exceptions', 'detected_at')) {
                $data['detected_at'] = $now;
            }
            if (Schema::hasColumn('shipment_exceptions', 'reported_by')) {
                $data['reported_by'] = $resolvedActorId;
            }

            $exception = ShipmentException::create($data);

            $this->recordTrackingEvent(
                $shipment,
                'EXCEPTION',
                "Exception [{$validated['exception_type']}] logged ({$severity}): {$description}",
                $shipment->origin_id,
                $resolvedActorId
            );

            $this->notifyCustomer(
                $shipment,
                'EXCEPTION_ALERT',
                "Exception on {$shipment->shipment_number}: {$validated['exception_type']}",
                "Severity {$severity}: {$description}"
            );

            $this->recordAuditLog('CREATE_EXCEPTION', 'ShipmentException', $exception->id, $resolvedActorId, [
                'shipment_id' => $shipment->id,
                'exception_type' => $validated['exception_type'],
                'severity' => $severity,
            ]);

            return $exception;
        });
    }

    public function updateExceptionStatus(int $exceptionId, string $newStatus, ?int $actorId = null): ShipmentException
    {
        return DB::transaction(function () use ($exceptionId, $newStatus, $actorId) {
            $exception = ShipmentException::find($exceptionId);
            if (!$exception) {
                throw ValidationException::withMessages([
                    'exception_status' => 'Exception record not found.',
                ]);
            }

            $resolvedActorId = $actorId ?? auth()->id() ?? User::value('id') ?? 1;
            $exception->status = $newStatus;

            if ($newStatus === 'RESOLVED' && Schema::hasColumn('shipment_exceptions', 'resolved_at')) {
                $exception->resolved_at = now();
            }
            $exception->save();

            $shipment = Shipment::find($exception->shipment_id);
            if ($shipment) {
                $this->recordTrackingEvent(
                    $shipment,
                    'EXCEPTION_UPDATE',
                    "Exception [{$exception->exception_type}] updated to {$newStatus}.",
                    $shipment->origin_id,
                    $resolvedActorId
                );

                $this->notifyCustomer(
                    $shipment,
                    'EXCEPTION_UPDATE',
                    "Exception {$newStatus} on {$shipment->shipment_number}",
                    "Exception [{$exception->exception_type}] status is now {$newStatus}."
                );
            }

            $this->recordAuditLog('UPDATE_EXCEPTION_STATUS', 'ShipmentException', $exceptionId, $resolvedActorId, [
                'status' => $newStatus,
            ]);

            return $exception;
        });
    }

    private function validateEventTimestamp(int $shipmentId, ?string $eventTimeInput): Carbon
    {
        $parsedTime = $eventTimeInput ? Carbon::parse($eventTimeInput) : now();

        if ($eventTimeInput) {
            $latestEvent = TrackingEvent::where('shipment_id', $shipmentId)
                ->orderByDesc('event_time')
                ->orderByDesc('id')
                ->first();

            if ($latestEvent && $latestEvent->event_time && $parsedTime->lessThan(Carbon::parse($latestEvent->event_time))) {
                throw ValidationException::withMessages([
                    'event_time' => 'Tracking event timestamp cannot be earlier than the latest recorded event.',
                ]);
            }
        }

        return $parsedTime;
    }

    private function recordTrackingEvent(
        Shipment $shipment,
        string $status,
        string $description,
        ?int $locationId,
        int $userId,
        ?float $latitude = null,
        ?float $longitude = null,
        ?Carbon $eventTime = null
    ): TrackingEvent {
        $location = $locationId ? Location::find($locationId) : null;
        $resolvedLat = $latitude ?? ($location?->latitude !== null ? (float) $location->latitude : null);
        $resolvedLng = $longitude ?? ($location?->longitude !== null ? (float) $location->longitude : null);
        $timestamp = $eventTime ?? now();

        $eventData = [
            'shipment_id' => $shipment->id,
            'status' => $status,
            'description' => $description,
            'event_time' => $timestamp,
        ];

        if (Schema::hasColumn('tracking_events', 'location_id') && $locationId) {
            $eventData['location_id'] = $locationId;
        }
        if (Schema::hasColumn('tracking_events', 'user_id')) {
            $eventData['user_id'] = $userId;
        }
        if (Schema::hasColumn('tracking_events', 'latitude') && $resolvedLat !== null) {
            $eventData['latitude'] = $resolvedLat;
        }
        if (Schema::hasColumn('tracking_events', 'longitude') && $resolvedLng !== null) {
            $eventData['longitude'] = $resolvedLng;
        }

        return TrackingEvent::create($eventData);
    }

    private function notifyCustomer(Shipment $shipment, string $type, string $title, string $message): void
    {
        if (!Schema::hasTable('notifications') || empty($shipment->user_id)) {
            return;
        }

        CargoNotification::create([
            'user_id' => $shipment->user_id,
            'shipment_id' => $shipment->id,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'is_read' => false,
        ]);
    }

    private function recordAuditLog(string $action, string $entityType, int $entityId, int $actorId, array $meta = []): void
    {
        if (!Schema::hasTable('audit_logs')) {
            return;
        }

        AuditLog::create([
            'user_id' => $actorId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'details' => json_encode($meta),
            'ip_address' => request()?->ip(),
        ]);
    }
}
