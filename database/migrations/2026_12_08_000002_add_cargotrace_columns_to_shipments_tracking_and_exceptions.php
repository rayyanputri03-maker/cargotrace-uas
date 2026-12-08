<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            if (!Schema::hasColumn('shipments', 'volume')) {
                $table->decimal('volume', 8, 2)->nullable()->after('weight');
            }
            if (!Schema::hasColumn('shipments', 'estimated_arrival')) {
                $table->dateTime('estimated_arrival')->nullable()->after('expected_arrival');
            }
            $table->index('status');
            $table->index('expected_arrival');
        });

        Schema::table('tracking_events', function (Blueprint $table) {
            if (!Schema::hasColumn('tracking_events', 'user_id')) {
                $table->foreignId('user_id')->nullable()->after('location_id')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('tracking_events', 'latitude')) {
                $table->decimal('latitude', 10, 8)->nullable()->after('description');
            }
            if (!Schema::hasColumn('tracking_events', 'longitude')) {
                $table->decimal('longitude', 11, 8)->nullable()->after('latitude');
            }
            $table->index('event_time');
        });

        Schema::table('shipment_exceptions', function (Blueprint $table) {
            if (!Schema::hasColumn('shipment_exceptions', 'severity')) {
                $table->string('severity', 20)->default('MEDIUM')->after('exception_type');
            }
            if (!Schema::hasColumn('shipment_exceptions', 'detected_at')) {
                $table->dateTime('detected_at')->nullable()->after('reported_at');
            }
            if (!Schema::hasColumn('shipment_exceptions', 'resolved_at')) {
                $table->dateTime('resolved_at')->nullable()->after('detected_at');
            }
            if (!Schema::hasColumn('shipment_exceptions', 'reported_by')) {
                $table->foreignId('reported_by')->nullable()->after('shipment_id')->constrained('users')->nullOnDelete();
            }
            $table->index('status');
            $table->index('exception_type');
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $cols = array_filter(['volume', 'estimated_arrival'], fn ($c) => Schema::hasColumn('shipments', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('tracking_events', function (Blueprint $table) {
            if (Schema::hasColumn('tracking_events', 'user_id')) {
                $table->dropConstrainedForeignId('user_id');
            }
            $cols = array_filter(['latitude', 'longitude'], fn ($c) => Schema::hasColumn('tracking_events', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('shipment_exceptions', function (Blueprint $table) {
            if (Schema::hasColumn('shipment_exceptions', 'reported_by')) {
                $table->dropConstrainedForeignId('reported_by');
            }
            $cols = array_filter(['severity', 'detected_at', 'resolved_at'], fn ($c) => Schema::hasColumn('shipment_exceptions', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
