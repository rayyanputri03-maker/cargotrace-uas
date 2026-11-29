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
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // Nama lokasi/pelabuhan/gudang (contoh: Port of Singapore)
            $table->string('city'); // Kota
            $table->string('country'); // Negara
            $table->decimal('latitude', 10, 8)->nullable(); // Koordinat peta (latitude)
            $table->decimal('longitude', 11, 8)->nullable(); // Koordinat peta (longitude)
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
