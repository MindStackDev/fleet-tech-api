<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('category')->default('General'); // Diagnóstico, Eléctrica, Mecánica, Seguridad
            $table->string('brand_model')->nullable();
            $table->string('serial_number')->nullable();
            $table->string('status')->default('available'); // available, assigned, maintenance, lost
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tool_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tool_id')->constrained('tools')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamp('returned_at')->nullable();
            $table->string('status')->default('active'); // active, returned
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('tool_handovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('technician_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('receiver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('shift')->default('morning'); // morning, afternoon, night
            $table->date('date');
            $table->unsignedInteger('total_tools')->default(0);
            $table->unsignedInteger('missing_count')->default(0);
            $table->unsignedInteger('damaged_count')->default(0);
            $table->longText('technician_signature_path')->nullable();
            $table->longText('receiver_signature_path')->nullable();
            $table->text('notes')->nullable();
            $table->string('status')->default('conforme'); // conforme, observado
            $table->timestamps();
        });

        Schema::create('tool_handover_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tool_handover_id')->constrained('tool_handovers')->cascadeOnDelete();
            $table->foreignId('tool_id')->constrained('tools')->cascadeOnDelete();
            $table->string('condition')->default('operational'); // operational, damaged, missing
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tool_handover_items');
        Schema::dropIfExists('tool_handovers');
        Schema::dropIfExists('tool_assignments');
        Schema::dropIfExists('tools');
    }
};
