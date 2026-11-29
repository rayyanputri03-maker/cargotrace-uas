<?php

namespace App\Services;

use App\Models\Carrier;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ShipmentWorkflowService
{
    private const ALLOWED_TRANSITIONS = [
        'CREATED' => ['PICKED_UP', 'IN_TRANSIT'],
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

    public function createShipment(array $validated): Shipment
    {
        $statusCol = $this->statusColumn();

        return DB::transaction(function () use ($validated, $statusCol) {
            $userId = auth()->id() ?? User::value('id') ?? 1;
            $carrierId = !empty($validated['carrier_id'])
                ? $validated['carrier_id']
                : (Carrier::value('id') ?? 1);

            $shipmentData = [
                'shipment_number' => strtoupper(trim($validated['shipment_number'])),
                'cargo_type' => trim($validated['cargo_type']),
                'weight' => $validated['weight'],
                'origin_id' => $validated['origin_id'],
                'destination_id' => $validated['destination_id'],
                $statusCol => $validated['status'],
            ];

            if (Schema::hasColumn('shipments', 'user_id')) {
                $shipmentData['user_id'] = $userId;
            }

            if (Schema::hasColumn('shipments', 'carrier_id')) {
                $shipmentData['carrier_id'] = $carrierId;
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

            $shipment = Shipment::create($shipmentData);

            $this->recordTrackingEvent(
                $shipment,
                $validated['status'],
                !empty($validated['description'])
                    ? trim($validated['description'])
                    : "Shipment created with status {$validated['status']}.",
                $shipment->origin_id,
                $userId
            );

            $this->recordAuditLog('CREATE_SHIPMENT', 'Shipment', $shipment->id, $userId, [
                'shipment_number' => $shipment->shipment_number,
                'status' => $validated['status'],
            ]);

            return $shipment;
        });
    }

    public function transitionStatus(int $shipmentId, string $newStatus, ?string $description = null): Shipment
    {
        $statusCol = $this->statusColumn();

        return DB::transaction(function () use ($shipmentId, $newStatus, $description, $statusCol) {
            $shipment = Shipment::lockForUpdate()->findOrFail($shipmentId);
            $currentStatus = strtoupper((string) ($shipment->{$statusCol} ?? 'CREATED'));
            $targetStatus = strtoupper($newStatus);
            $userId = auth()->id() ?? User::value('id') ?? 1;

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

            $shipment->{$statusCol} = $targetStatus;
            $shipment->save();

            $note = ($description !== null && trim($description) !== '')
                ? trim($description)
                : "Shipment status transitioned from {$currentStatus} to {$targetStatus}.";

            $locationId = $targetStatus === 'DELIVERED'
                ? ($shipment->destination_id ?? $shipment->origin_id)
                : ($shipment->origin_id ?? $shipment->destination_id);

            $this->recordTrackingEvent($shipment, $targetStatus, $note, $locationId, $userId);

            $this->recordAuditLog('UPDATE_SHIPMENT_STATUS', 'Shipment', $shipment->id, $userId, [
                'from' => $currentStatus,
                'to' => $targetStatus,
            ]);

            return $shipment;
        });
    }

    public function evaluateDelay(Shipment $shipment, ?string $estimatedArrivalInput = null, int $thresholdHours = 12): array
    {
        if (empty($shipment->expected_arrival)) {
            return [
                'is_delayed' => false,
                'delay_hours' => 0,
                'severity' => null,
                'reason' => 'No expected arrival timestamp set.',
            ];
        }

        $expected = Carbon::parse($shipment->expected_arrival);
        $estimated = $estimatedArrivalInput ? Carbon::parse($estimatedArrivalInput) : now();

        if ($estimated->lessThanOrEqualTo($expected)) {
            return [
                'is_delayed' => false,
                'delay_hours' => 0,
                'severity' => null,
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

        $exceedsThreshold = $delayHours > $thresholdHours;

        return [
            'is_delayed' => $isDelayed,
            'delay_hours' => $delayHours,
            'severity' => $severity,
            'exceeds_threshold' => $exceedsThreshold,
            'threshold_hours' => $thresholdHours,
            'reason' => "Estimated arrival is {$delayHours}h past expected arrival (threshold: {$thresholdHours}h, severity: {$severity}).",
        ];
    }

    public function createException(int $shipmentId, array $validated): void
    {
        DB::transaction(function () use ($shipmentId, $validated) {
            $shipment = Shipment::findOrFail($shipmentId);
            $userId = auth()->id() ?? User::value('id') ?? 1;

            $delayEval = $this->evaluateDelay($shipment, $validated['estimated_arrival'] ?? null);
            $severity = $validated['severity'] ?? ($delayEval['severity'] ?? 'MEDIUM');
            $description = trim($validated['description']);

            if ($delayEval['is_delayed']) {
                $description .= " [{$delayEval['reason']}]";
            }

            $hasSeverityCol = Schema::hasColumn('shipment_exceptions', 'severity');
            if (!$hasSeverityCol) {
                $description = "[Severity: {$severity}] " . $description;
            }

            $data = [
                'shipment_id' => $shipment->id,
                'exception_type' => $validated['exception_type'],
                'status' => 'OPEN',
                'description' => $description,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if ($hasSeverityCol) {
                $data['severity'] = $severity;
            }

            if (Schema::hasColumn('shipment_exceptions', 'reported_at')) {
                $data['reported_at'] = now();
            }

            if (Schema::hasColumn('shipment_exceptions', 'detected_at')) {
                $data['detected_at'] = now();
            }

            if (Schema::hasColumn('shipment_exceptions', 'reported_by')) {
                $data['reported_by'] = $userId;
            }

            if (Schema::hasColumn('shipment_exceptions', 'user_id')) {
                $data['user_id'] = $userId;
            }

            $exceptionId = DB::table('shipment_exceptions')->insertGetId($data);

            $statusCol = $this->statusColumn();
            $currentShipmentStatus = $shipment->{$statusCol} ?? 'IN_TRANSIT';

            $this->recordTrackingEvent(
                $shipment,
                $currentShipmentStatus,
                "Exception [{$validated['exception_type']}] logged ({$severity}): {$description}",
                $shipment->origin_id,
                $userId
            );

            $this->recordAuditLog('CREATE_EXCEPTION', 'ShipmentException', $exceptionId, $userId, [
                'shipment_id' => $shipment->id,
                'exception_type' => $validated['exception_type'],
                'severity' => $severity,
            ]);
        });
    }

    public function updateExceptionStatus(int $exceptionId, string $newStatus): void
    {
        DB::transaction(function () use ($exceptionId, $newStatus) {
            $exception = DB::table('shipment_exceptions')->where('id', $exceptionId)->first();
            if (!$exception) {
                throw ValidationException::withMessages([
                    'exception_status' => 'Exception record not found.',
                ]);
            }

            $userId = auth()->id() ?? User::value('id') ?? 1;
            $updateData = [
                'status' => $newStatus,
                'updated_at' => now(),
            ];

            if ($newStatus === 'RESOLVED' && Schema::hasColumn('shipment_exceptions', 'resolved_at')) {
                $updateData['resolved_at'] = now();
            }

            DB::table('shipment_exceptions')->where('id', $exceptionId)->update($updateData);

            $shipment = Shipment::find($exception->shipment_id);
            if ($shipment) {
                $statusCol = $this->statusColumn();
                $this->recordTrackingEvent(
                    $shipment,
                    $shipment->{$statusCol} ?? 'IN_TRANSIT',
                    "Exception [{$exception->exception_type}] updated to {$newStatus}.",
                    $shipment->origin_id,
                    $userId
                );
            }

            $this->recordAuditLog('UPDATE_EXCEPTION_STATUS', 'ShipmentException', $exceptionId, $userId, [
                'status' => $newStatus,
            ]);
        });
    }

    private function recordTrackingEvent(Shipment $shipment, string $status, string $description, ?int $locationId, int $userId): void
    {
        $eventData = [
            'shipment_id' => $shipment->id,
            'description' => $description,
        ];

        if (Schema::hasColumn('tracking_events', 'status')) {
            $eventData['status'] = $status;
        }
        if (Schema::hasColumn('tracking_events', 'event_type')) {
            $eventData['event_type'] = $status;
        }
        if (Schema::hasColumn('tracking_events', 'event_time')) {
            $eventData['event_time'] = now();
        }
        if (Schema::hasColumn('tracking_events', 'occurred_at')) {
            $eventData['occurred_at'] = now();
        }
        if (Schema::hasColumn('tracking_events', 'location_id') && $locationId) {
            $eventData['location_id'] = $locationId;
        }
        if (Schema::hasColumn('tracking_events', 'user_id')) {
            $eventData['user_id'] = $userId;
        }

        TrackingEvent::create($eventData);
    }

    private function recordAuditLog(string $action, string $entityType, int $entityId, int $actorId, array $meta = []): void
    {
        if (!Schema::hasTable('audit_logs')) {
            return;
        }

        $payload = [
            'action' => $action,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if (Schema::hasColumn('audit_logs', 'user_id')) {
            $payload['user_id'] = $actorId;
        }
        if (Schema::hasColumn('audit_logs', 'actor_id')) {
            $payload['actor_id'] = $actorId;
        }
        if (Schema::hasColumn('audit_logs', 'entity_type')) {
            $payload['entity_type'] = $entityType;
        }
        if (Schema::hasColumn('audit_logs', 'entity_id')) {
            $payload['entity_id'] = $entityId;
        }
        if (Schema::hasColumn('audit_logs', 'details')) {
            $payload['details'] = json_encode($meta);
        }
        if (Schema::hasColumn('audit_logs', 'metadata')) {
            $payload['metadata'] = json_encode($meta);
        }

        DB::table('audit_logs')->insert($payload);
    }
}