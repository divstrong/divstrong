<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** An admin-raised invoice — or a reminder of it — with the button to PayPal's invoice page. */
class InvoiceNotice extends Mailable
{
    use Queueable, SerializesModels;

    public const INVOICE = 'invoice';

    public const REMINDER = 'reminder';

    public function __construct(public Invoice $invoice, public string $kind = self::INVOICE) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(config('mail.from.address'), config('hosting.billing_name')),
            replyTo: [new Address(config('hosting.billing_email'), config('hosting.billing_name'))],
            subject: $this->kind === self::REMINDER
                ? 'Reminder: ' . $this->invoice->title . ' ' . $this->dueWords()
                : $this->invoice->title . ' · invoice ' . $this->invoice->invoice_number,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.invoice',
            with: [
                'invoice' => $this->invoice,
                'isReminder' => $this->kind === self::REMINDER,
                'dueWords' => $this->dueWords(),
            ],
        );
    }

    /** "is due in 7 days", "is due today", "was due 3 days ago" — or "is open" with no due date. */
    public function dueWords(): string
    {
        if (! $this->invoice->due_date) {
            return 'is still open';
        }

        $days = (int) now()->startOfDay()->diffInDays($this->invoice->due_date, false);

        return match (true) {
            $days > 1 => "is due in {$days} days",
            $days === 1 => 'is due tomorrow',
            $days === 0 => 'is due today',
            $days === -1 => 'was due yesterday',
            default => 'was due ' . abs($days) . ' days ago',
        };
    }
}
