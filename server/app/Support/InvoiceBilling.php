<?php

namespace App\Support;

use App\Mail\InvoiceNotice;
use App\Models\HostingAccount;
use App\Models\Invoice;
use App\Services\PayPalInvoicing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Billing for admin-raised invoices: create the PayPal invoice, send our notice, remind, and
 * record the payment once PayPal says it is paid. The same flow as HostingBilling, without
 * a term to roll forward.
 */
class InvoiceBilling
{
    public function __construct(private PayPalInvoicing $invoicing) {}

    /**
     * Create the PayPal invoice for a draft and email the notice with its payment link.
     *
     * @throws \RuntimeException when the draft cannot be sent as it stands
     */
    public function send(Invoice $invoice): Invoice
    {
        if (! $invoice->isDraft()) {
            throw new \RuntimeException('Invoice ' . ($invoice->invoice_number ? '#' . $invoice->invoice_number . ' ' : '') . 'has already been ' . $invoice->status . '.');
        }

        $emails = $invoice->recipients();
        $this->refusePlaceholders($emails);

        if ($emails === []) {
            throw new \RuntimeException('Add an email address — there is nobody to send the invoice to.');
        }

        if ((float) $invoice->amount <= 0) {
            throw new \RuntimeException('The amount is $0 — set what this invoice is for first.');
        }

        // An invoice cannot be due before the day it is raised.
        $due = $invoice->due_date?->copy()->max(now()->startOfDay());

        $created = $this->invoicing->create([
            'business_name' => $invoice->recipient_company ?: $invoice->client?->company,
            'contact_name' => $invoice->recipient_name ?: $invoice->client?->name,
            'address' => MilestoneInvoicing::addressOf($invoice->client),
            'reference' => $invoice->batch,
            'currency' => $invoice->currency ?: 'USD',
            'amount' => $invoice->amount,
            'due_date' => $due?->toDateString(),
            'item_name' => $invoice->title,
            'item_description' => $invoice->description,
            'note' => $invoice->note,
        ], $emails);

        $paymentUrl = $this->invoicing->send($created['id']);

        $invoice->forceFill([
            'status' => Invoice::STATUS_SENT,
            'due_date' => $due?->toDateString(),
            'paypal_invoice_id' => $created['id'],
            'invoice_number' => $created['number'],
            'payment_url' => $paymentUrl,
            'sent_at' => now(),
            'paypal_response' => $created['response'],
        ])->save();

        $this->mail($invoice, $emails, InvoiceNotice::INVOICE);

        return $invoice;
    }

    public function remind(Invoice $invoice): void
    {
        if (! $invoice->isOpen()) {
            throw new \RuntimeException('This invoice is ' . $invoice->status . ' — there is nothing to remind about.');
        }

        // Paid since the last look? Then a reminder would be an insult.
        if ($this->sync($invoice)) {
            throw new \RuntimeException('PayPal shows invoice #' . $invoice->invoice_number . ' as paid.');
        }

        $this->mail($invoice, $invoice->recipients(), InvoiceNotice::REMINDER);

        $invoice->forceFill([
            'last_reminded_at' => now(),
            'reminder_count' => $invoice->reminder_count + 1,
        ])->save();
    }

    /** Ask PayPal where the invoice stands. Returns true when it is (now) paid. */
    public function sync(Invoice $invoice): bool
    {
        if ($invoice->isPaid()) {
            return true;
        }

        if (! $invoice->paypal_invoice_id || ! $invoice->isOpen()) {
            return false;
        }

        $remote = $this->invoicing->get($invoice->paypal_invoice_id);
        $status = $remote['status'] ?? null;

        if (in_array($status, ['PAID', 'MARKED_AS_PAID'], true)) {
            $paidAt = $remote['payments']['transactions'][0]['payment_date'] ?? null;
            $this->markPaid($invoice, $paidAt ? Carbon::parse($paidAt) : now());

            return true;
        }

        if ($status === 'CANCELLED') {
            $invoice->forceFill(['status' => Invoice::STATUS_CANCELED])->save();
        }

        return false;
    }

    public function markPaid(Invoice $invoice, ?Carbon $at = null): void
    {
        $invoice->forceFill(['status' => Invoice::STATUS_PAID, 'paid_at' => $at ?? now()])->save();

        Log::info('Invoice paid', ['invoice' => $invoice->invoice_number, 'amount' => $invoice->amount]);

        $this->notifyPaid($invoice);
    }

    /** Cancel in PayPal too, so the payment link stops working. A draft simply becomes canceled. */
    public function cancel(Invoice $invoice): void
    {
        if ($invoice->paypal_invoice_id && $invoice->isOpen()) {
            $this->invoicing->cancel($invoice->paypal_invoice_id);
        }

        $invoice->forceFill(['status' => Invoice::STATUS_CANCELED])->save();
    }

    /** @param  array<int, string>  $emails */
    private function refusePlaceholders(array $emails): void
    {
        $placeholders = array_filter($emails, fn (string $e) => HostingAccount::isPlaceholderEmail($e));

        if ($placeholders) {
            throw new \RuntimeException(implode(', ', $placeholders) . ' is a placeholder address, not a real contact.');
        }
    }

    /** @param  array<int, string>  $emails */
    private function mail(Invoice $invoice, array $emails, string $kind): void
    {
        Mail::to($emails[0])->cc(array_slice($emails, 1))->send(new InvoiceNotice($invoice, $kind));
    }

    private function notifyPaid(Invoice $invoice): void
    {
        $to = config('hosting.notify_email');

        if (blank($to)) {
            return;
        }

        try {
            $who = $invoice->recipient_name ?: $invoice->recipient_company ?: $invoice->email;

            Mail::raw(
                'Invoice paid: ' . $invoice->title . ' — ' . $who . "\n"
                . 'Amount: $' . number_format((float) $invoice->amount, 2) . "\n"
                . 'Invoice: #' . $invoice->invoice_number . ($invoice->batch ? ' (' . $invoice->batch . ')' : '') . "\n\n"
                . url('/admin/invoices/' . $invoice->id . '/edit'),
                fn ($message) => $message->to($to)->subject('Invoice paid: ' . $who . ' · $' . number_format((float) $invoice->amount, 2)),
            );
        } catch (\Throwable $e) {
            Log::error('Invoice paid notification failed', ['error' => $e->getMessage()]);
        }
    }
}
