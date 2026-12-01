<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A one-off invoice raised from the admin panel and billed through PayPal (App\Support\InvoiceBilling).
 *
 * Created as a draft, so a batch can be reviewed before anything goes out; sending creates the
 * PayPal invoice and emails our branded notice with the payment link.
 */
class Invoice extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_SENT = 'sent';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELED = 'canceled';

    protected $fillable = [
        'client_id', 'batch', 'recipient_name', 'recipient_company', 'email', 'cc',
        'title', 'description', 'amount', 'currency', 'due_date', 'note',
        'status', 'paypal_invoice_id', 'invoice_number', 'payment_url',
        'sent_at', 'paid_at', 'last_reminded_at', 'reminder_count', 'paypal_response',
    ];

    protected function casts(): array
    {
        return [
            'cc' => 'array',
            'amount' => 'decimal:2',
            'due_date' => 'date',
            'sent_at' => 'datetime',
            'paid_at' => 'datetime',
            'last_reminded_at' => 'datetime',
            'paypal_response' => 'array',
        ];
    }

    /** @return array<string, string> */
    public static function statuses(): array
    {
        return [
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_SENT => 'Sent',
            self::STATUS_PAID => 'Paid',
            self::STATUS_CANCELED => 'Canceled',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** Primary address first, then copies. */
    public function recipients(): array
    {
        return array_values(array_unique(array_filter(array_map('trim', [$this->email, ...($this->cc ?? [])]))));
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_SENT;
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isCanceled(): bool
    {
        return $this->status === self::STATUS_CANCELED;
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_date && $this->due_date->isPast() && ! $this->due_date->isToday();
    }

    public function displayStatus(): string
    {
        return $this->isOverdue() ? 'Overdue' : (self::statuses()[$this->status] ?? $this->status);
    }
}
