<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Support\InvoiceBilling;
use Illuminate\Console\Command;

/** Ask PayPal about every open admin-raised invoice and record the ones that have been paid. */
class SyncInvoices extends Command
{
    protected $signature = 'invoices:sync';

    protected $description = 'Mark admin-raised invoices paid once PayPal says so';

    public function handle(InvoiceBilling $billing): int
    {
        $open = Invoice::where('status', Invoice::STATUS_SENT)->get();
        $paid = 0;

        foreach ($open as $invoice) {
            try {
                $paid += $billing->sync($invoice) ? 1 : 0;
            } catch (\Throwable $e) {
                $this->warn("Could not check #{$invoice->invoice_number}: {$e->getMessage()}");
            }
        }

        $this->line("Checked {$open->count()} open invoice(s); {$paid} newly paid.");

        return self::SUCCESS;
    }
}
