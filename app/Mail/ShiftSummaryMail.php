<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\ShiftReport;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class ShiftSummaryMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly ShiftReport $report,
    ) {}

    public function envelope(): Envelope
    {
        $shiftLabel = match ($this->report->shift) {
            'morning' => 'Turno Mañana',
            'afternoon' => 'Turno Tarde',
            'night' => 'Turno Noche',
            default => ucfirst($this->report->shift),
        };

        $dateStr = $this->report->date?->format('d/m/Y') ?? now()->format('d/m/Y');

        return new Envelope(
            subject: "[FleetTech] Reporte de Cierre - {$shiftLabel} ({$dateStr})",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.shift_summary',
        );
    }
}
