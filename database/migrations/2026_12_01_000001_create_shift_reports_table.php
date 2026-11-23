<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('operator_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('incoming_operator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('shift')->default('morning'); // morning, afternoon, night
            $table->date('date');
            $table->unsignedInteger('inspections_count')->default(0);
            $table->unsignedInteger('defects_reported_count')->default(0);
            $table->unsignedInteger('defects_resolved_count')->default(0);
            $table->foreignId('tool_handover_id')->nullable()->constrained('tool_handovers')->nullOnDelete();
            $table->unsignedInteger('tools_total')->default(0);
            $table->unsignedInteger('tools_missing')->default(0);
            $table->unsignedInteger('tools_damaged')->default(0);
            $table->json('summary_payload')->nullable();
            $table->text('notes')->nullable();
            $table->string('recipient_email')->nullable();
            $table->boolean('email_sent')->default(false);
            $table->string('email_error')->nullable();
            $table->timestamp('closed_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_reports');
    }
};
