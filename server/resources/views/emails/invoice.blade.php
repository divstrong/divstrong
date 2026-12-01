@php
    $amount = '$' . number_format((float) $invoice->amount, 2) . ' ' . $invoice->currency;
    $name = $invoice->recipient_name ?: $invoice->client?->name;
    $greeting = $name ? 'Hi ' . strtok($name, ' ') . ',' : 'Hello,';
@endphp

<x-mail.layout
    :title="$isReminder ? 'Payment reminder' : $invoice->title"
    :preheader="$isReminder
        ? 'Your invoice for ' . $invoice->title . ' ' . $dueWords . '.'
        : 'Your invoice for ' . $invoice->title . ' is ready.'"
>
    @if($isReminder)
        <x-mail.heading eyebrow="Payment reminder" :title="'Your invoice ' . $dueWords">
            <x-mail.text>
                {{ $greeting }} a quick reminder that your invoice for {{ $invoice->title }} is still open.
                You can pay it in a minute from the link below.
            </x-mail.text>
        </x-mail.heading>
    @else
        <x-mail.heading eyebrow="Invoice" :title="$invoice->title">
            <x-mail.text>
                {{ $greeting }} your invoice is ready below.
                @if(filled($invoice->description)) {{ $invoice->description }} @endif
            </x-mail.text>
        </x-mail.heading>
    @endif

    <x-mail.details :rows="[
        ['label' => 'For', 'value' => $invoice->title],
        ['label' => 'Amount', 'value' => $amount, 'accent' => true],
        $invoice->due_date ? ['label' => 'Due', 'value' => $invoice->due_date->format('F j, Y')] : ['label' => 'Due', 'value' => 'On receipt'],
        $invoice->invoice_number ? ['label' => 'Invoice', 'value' => '#' . $invoice->invoice_number] : null,
    ]" />

    <x-mail.button :url="$invoice->payment_url" :link="true">View &amp; pay invoice</x-mail.button>

    <x-mail.text :space="24" :muted="true">
        You can pay by card or with PayPal on the invoice page — no account needed.
    </x-mail.text>

    <x-mail.signoff :name="'The ' . config('hosting.billing_name') . ' Department'" :email="config('hosting.billing_email')">
        @if(filled($invoice->note)){{ $invoice->note }} @endif Questions about this invoice? Just reply to this email.
    </x-mail.signoff>
</x-mail.layout>
