<?php

namespace App\Mail;

use App\Models\PayrollEmployee;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PayrollSlipMail extends Mailable
{
    use Queueable, SerializesModels;

    public const TYPE_PAYROLL = 'payroll';

    public const TYPE_JASA_2026 = 'jasa_2026';

    public function __construct(
        public PayrollEmployee $employee,
        public string $pdfPath,
        public string $documentType = self::TYPE_PAYROLL,
    ) {}

    public function envelope(): Envelope
    {
        $period = $this->employee->import->period;
        if ($this->documentType === self::TYPE_JASA_2026) {
            $period = preg_replace('/^JASA\s+/i', '', $period) ?? $period;
        }
        $nama = $this->employee->nama;

        return new Envelope(
            subject: sprintf(
                '%s %s_%s_PT. Gading Gadjah Mada',
                $this->documentType === self::TYPE_JASA_2026 ? 'SLIP JASA' : 'SLIP GAJI',
                $period,
                $nama,
            ),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: $this->documentType === self::TYPE_JASA_2026
                ? 'emails.jasa'
                : 'emails.slip',
        );
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        $period = $this->employee->import->period;
        $nip = $this->employee->nip;
        $prefix = $this->documentType === self::TYPE_JASA_2026 ? 'SlipJasa' : 'SlipGaji';

        return [
            Attachment::fromStorage($this->pdfPath)
                ->as("{$prefix}_{$nip}_{$period}.pdf")
                ->withMime('application/pdf'),
        ];
    }
}
