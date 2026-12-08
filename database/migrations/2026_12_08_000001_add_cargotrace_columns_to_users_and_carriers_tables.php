<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'role')) {
                $table->string('role', 30)->default('customer')->after('password')->index();
            }
        });

        Schema::table('carriers', function (Blueprint $table) {
            if (!Schema::hasColumn('carriers', 'name')) {
                $table->string('name')->default('Maritime Carrier')->after('id');
            }
            if (!Schema::hasColumn('carriers', 'code')) {
                $table->string('code', 40)->nullable()->unique()->after('name');
            }
            if (!Schema::hasColumn('carriers', 'contact_email')) {
                $table->string('contact_email')->nullable()->after('code');
            }
            if (!Schema::hasColumn('carriers', 'phone')) {
                $table->string('phone', 40)->nullable()->after('contact_email');
            }
            if (!Schema::hasColumn('carriers', 'mode')) {
                $table->string('mode', 30)->default('SEA')->after('phone');
            }
            if (!Schema::hasColumn('carriers', 'status')) {
                $table->string('status', 30)->default('ACTIVE')->after('mode');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'role')) {
                $table->dropColumn('role');
            }
        });

        Schema::table('carriers', function (Blueprint $table) {
            $cols = array_filter(['name', 'code', 'contact_email', 'phone', 'mode', 'status'], fn ($c) => Schema::hasColumn('carriers', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
