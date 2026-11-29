<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tracking_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->onDelete('cascade'); // Relasi ke tabel shipments
            $table->foreignId('location_id')->nullable()->constrained('locations')->onDelete('set null'); // Lokasi saat event terjadi
            $table->string('status'); // Status pada titik ini (e.g., PICKED_UP, IN_TRANSIT, ARRIVED_AT_HUB)
            $table->text('description'); // Keterangan detail kejadian
            $table->dateTime('event_time'); // Waktu kejadian
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tracking_events');
    }
};
