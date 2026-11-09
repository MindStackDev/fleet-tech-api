<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class ToolHandover extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'technician_id',
        'receiver_id',
        'shift',
        'date',
        'total_tools',
        'missing_count',
        'damaged_count',
        'technician_signature_path',
        'receiver_signature_path',
        'notes',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'total_tools' => 'integer',
            'missing_count' => 'integer',
            'damaged_count' => 'integer',
        ];
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ToolHandoverItem::class);
    }
}
