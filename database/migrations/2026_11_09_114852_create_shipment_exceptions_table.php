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
        Schema::create('shipment_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->onDelete('cascade'); // Relasi ke tabel shipments
            $table->string('exception_type'); // Jenis kendala (e.g., DELAYED, DAMAGED, LOST)
            $table->text('description'); // Deskripsi masalah
            $table->dateTime('reported_at'); // Waktu kendala dilaporkan
            $table->string('status')->default('OPEN'); // Status penanganan (OPEN, RESOLVED)
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shipment_exceptions');
    }
};
