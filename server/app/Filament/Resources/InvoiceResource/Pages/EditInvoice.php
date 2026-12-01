<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Support\InvoiceBilling;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditInvoice extends EditRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('send')
                ->label('Send invoice')
                ->icon('heroicon-o-paper-airplane')
                ->visible(fn () => $this->getRecord()->isDraft())
                ->requiresConfirmation()
                ->modalDescription(fn () => 'Saves your changes, creates the PayPal invoice and emails it to '
                    . implode(', ', $this->getRecord()->recipients()) . '.')
                ->action(function () {
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);

                    if ($invoice = InvoiceResource::attempt(fn () => app(InvoiceBilling::class)->send($this->getRecord()->fresh()))) {
                        Notification::make()->success()->title('Invoice #' . $invoice->invoice_number . ' sent')->send();
                        $this->redirect(InvoiceResource::getUrl('index'));
                    }
                }),

            Actions\Action::make('open')
                ->label('Open PayPal invoice')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => $this->getRecord()->payment_url)
                ->openUrlInNewTab()
                ->visible(fn () => filled($this->getRecord()->payment_url)),

            Actions\DeleteAction::make()
                ->color('gray')
                ->icon('heroicon-o-trash')
                ->visible(fn () => $this->getRecord()->isDraft()),
        ];
    }

    /** Sent and paid invoices are a record of what was billed; only drafts can change. */
    protected function getFormActions(): array
    {
        return $this->getRecord()->status === Invoice::STATUS_DRAFT ? parent::getFormActions() : [];
    }
}
