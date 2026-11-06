<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('dni', 20)->nullable()->after('name')->index();
            $table->string('license_number', 50)->nullable()->after('phone');
            $table->string('license_category', 20)->nullable()->after('license_number');
            $table->date('license_expires_at')->nullable()->after('license_category');
            $table->string('shift', 30)->default('morning')->after('license_expires_at');
            $table->string('emergency_contact', 100)->nullable()->after('shift');
            $table->text('notes')->nullable()->after('emergency_contact');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['dni']);
            $table->dropColumn([
                'dni',
                'license_number',
                'license_category',
                'license_expires_at',
                'shift',
                'emergency_contact',
                'notes',
            ]);
        });
    }
};
