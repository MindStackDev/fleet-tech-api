<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Mail\ShiftSummaryMail;
use App\Models\Company;
use App\Models\Tool;
use App\Models\ToolHandover;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ShiftReportApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_can_preview_close_shift_and_send_summary_email(): void
    {
        Mail::fake();

        $company = Company::create([
            'name' => 'FleetTech Test',
            'tax_id' => '20123456789',
        ]);

        $outgoing = User::factory()->create([
            'company_id' => $company->id,
            'name' => 'Juan Saliente',
            'email' => 'juan@fleettech.test',
            'is_active' => true,
        ]);

        $incoming = User::factory()->create([
            'company_id' => $company->id,
            'name' => 'Mario Entrante',
            'email' => 'mario@fleettech.test',
            'is_active' => true,
        ]);

        Tool::create([
            'company_id' => $company->id,
            'code' => 'HER-001',
            'name' => 'Llave de Torque',
            'category' => 'Mecánica',
            'status' => 'assigned',
        ]);

        ToolHandover::create([
            'company_id' => $company->id,
            'technician_id' => $outgoing->id,
            'receiver_id' => $incoming->id,
            'shift' => 'morning',
            'date' => now()->toDateString(),
            'total_tools' => 1,
            'missing_count' => 0,
            'damaged_count' => 0,
            'status' => 'conforme',
        ]);

        Sanctum::actingAs($outgoing);

        $previewResponse = $this->getJson('/api/v1/shifts/preview');
        $previewResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.tool_handover.receiver_name', 'Mario Entrante');

        $closeResponse = $this->postJson('/api/v1/shifts/close', [
            'shift' => 'morning',
            'incoming_operator_id' => $incoming->id,
            'notes' => 'Todo conforme en patio.',
            'recipient_email' => 'mario@fleettech.test',
            'send_email' => true,
        ]);

        $closeResponse->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email_sent', true)
            ->assertJsonPath('data.recipient_email', 'mario@fleettech.test');

        Mail::assertSent(ShiftSummaryMail::class, function (ShiftSummaryMail $mail) {
            return $mail->hasTo('mario@fleettech.test');
        });

        $this->getJson('/api/v1/shifts/latest')
            ->assertOk()
            ->assertJsonPath('data.notes', 'Todo conforme en patio.');

        $this->getJson('/api/v1/shifts/reports')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
