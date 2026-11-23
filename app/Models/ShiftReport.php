<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ShiftReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'operator_id',
        'incoming_operator_id',
        'shift',
        'date',
        'inspections_count',
        'defects_reported_count',
        'defects_resolved_count',
        'tool_handover_id',
        'tools_total',
        'tools_missing',
        'tools_damaged',
        'summary_payload',
        'notes',
        'recipient_email',
        'email_sent',
        'email_error',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'inspections_count' => 'integer',
            'defects_reported_count' => 'integer',
            'defects_resolved_count' => 'integer',
            'tools_total' => 'integer',
            'tools_missing' => 'integer',
            'tools_damaged' => 'integer',
            'summary_payload' => 'array',
            'email_sent' => 'boolean',
            'closed_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    public function incomingOperator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'incoming_operator_id');
    }

    public function toolHandover(): BelongsTo
    {
        return $this->belongsTo(ToolHandover::class);
    }
}
