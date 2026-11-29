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
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->string('shipment_number')->unique(); // Nomor resi / nomor shipment unik
            $table->foreignId('user_id')->constrained()->onDelete('cascade'); // Relasi ke tabel users (customer/pembuat)
            $table->foreignId('carrier_id')->constrained()->onDelete('cascade'); // Relasi ke tabel carriers
            $table->foreignId('origin_id')->constrained('locations')->onDelete('cascade'); // Lokasi asal
            $table->foreignId('destination_id')->constrained('locations')->onDelete('cascade'); // Lokasi tujuan
        
            $table->string('cargo_type'); // Jenis barang/kargo
            $table->decimal('weight', 8, 2); // Berat barang (kg)
            $table->dateTime('expected_departure'); // Jadwal perkiraan berangkat
            $table->dateTime('expected_arrival'); // Jadwal perkiraan sampai
        
            // Status pengiriman sesuai brief CargoTrace (CREATED, BOOKED, PICKED_UP, IN_TRANSIT, DELIVERED)[cite: 1]
            $table->string('status')->default('CREATED'); 
        
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
