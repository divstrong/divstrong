<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One-off invoices raised from the admin panel — member dues, ad-hoc work — billed through
 * the same PayPal invoicing as hosting renewals and milestones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            // Groups invoices created together, e.g. "SLS Dues 2027", for filtering and bulk sends.
            $table->string('batch')->nullable()->index();
            $table->string('recipient_name')->nullable();
            $table->string('recipient_company')->nullable();
            $table->string('email');
            $table->json('cc')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->decimal('amount', 10, 2);
            $table->string('currency', 3)->default('USD');
            $table->date('due_date')->nullable();
            $table->text('note')->nullable();
            $table->string('status')->default('draft');
            $table->string('paypal_invoice_id')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('payment_url', 1024)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('last_reminded_at')->nullable();
            $table->unsignedInteger('reminder_count')->default(0);
            $table->json('paypal_response')->nullable();
            $table->timestamps();

            $table->index(['status', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
