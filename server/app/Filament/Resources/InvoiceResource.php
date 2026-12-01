<?php

namespace App\Filament\Resources;

use App\Filament\Resources\InvoiceResource\Pages;
use App\Models\Client;
use App\Models\Invoice;
use App\Support\InvoiceBilling;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * One-off invoices — member dues, ad-hoc work — billed through PayPal like hosting renewals.
 *
 * Invoices start as drafts. "New batch" creates one draft per recipient from a pasted list
 * (the yearly SLS dues), and "Send" on the selected drafts raises the PayPal invoices and
 * emails each person their own notice.
 */
class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('invoices') ?? false;
    }

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static ?string $navigationLabel = 'Invoices';

    protected static ?int $navigationSort = 4;

    public static function getNavigationBadge(): ?string
    {
        $open = Invoice::where('status', Invoice::STATUS_SENT)->count();

        return $open ? (string) $open : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Sent and not yet paid';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Bill to')
                ->schema([
                    Forms\Components\Select::make('client_id')
                        ->label('Client')
                        ->relationship('client', 'company')
                        ->getOptionLabelFromRecordUsing(fn (Client $record) => trim(($record->company ?: '') . ' · ' . $record->name, ' ·'))
                        ->searchable(['company', 'name', 'email'])
                        ->preload()
                        ->live()
                        ->helperText('Optional. Fills in the name, company and email below.')
                        ->afterStateUpdated(function ($state, Set $set) {
                            if ($client = $state ? Client::find($state) : null) {
                                $set('recipient_name', $client->name);
                                $set('recipient_company', $client->company);
                                $set('email', $client->email);
                            }
                        }),

                    Forms\Components\TextInput::make('recipient_name')->label('Name')->maxLength(255),
                    Forms\Components\TextInput::make('recipient_company')->label('Company')->maxLength(255),
                    Forms\Components\TextInput::make('email')->email()->required()->maxLength(255),

                    Forms\Components\TagsInput::make('cc')
                        ->label('Copy to')
                        ->placeholder('Add email and press Enter')
                        ->nestedRecursiveRules(['email']),
                ])
                ->columns(2)
                ->disabled(fn (?Invoice $record) => $record && ! $record->isDraft()),

            Section::make('Invoice')
                ->schema([
                    Forms\Components\TextInput::make('title')
                        ->label('Item')
                        ->required()
                        ->maxLength(255)
                        ->placeholder('2027 Annual Dues')
                        ->columnSpanFull(),

                    Forms\Components\Textarea::make('description')
                        ->rows(2)
                        ->maxLength(1000)
                        ->helperText('Shown under the item on the PayPal invoice and in the email.')
                        ->columnSpanFull(),

                    Forms\Components\TextInput::make('amount')
                        ->numeric()
                        ->prefix('$')
                        ->minValue(0.01)
                        ->required(),

                    Forms\Components\DatePicker::make('due_date')
                        ->label('Due')
                        ->native(false)
                        ->helperText('Leave blank for due on receipt.'),

                    Forms\Components\TextInput::make('batch')
                        ->maxLength(255)
                        ->datalist(fn () => Invoice::whereNotNull('batch')->distinct()->orderByDesc('batch')->pluck('batch')->all())
                        ->helperText('Groups related invoices, e.g. "SLS Dues 2027".'),

                    Forms\Components\Textarea::make('note')
                        ->label('Note to recipient')
                        ->rows(2)
                        ->maxLength(1000),
                ])
                ->columns(2)
                ->disabled(fn (?Invoice $record) => $record && ! $record->isDraft()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('client'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('recipient_name')
                    ->label('Bill to')
                    ->weight('semibold')
                    ->state(fn (Invoice $record) => $record->recipient_name ?: $record->recipient_company ?: $record->email)
                    ->description(fn (Invoice $record) => $record->email)
                    ->searchable(['recipient_name', 'recipient_company', 'email']),

                Tables\Columns\TextColumn::make('title')
                    ->label('Item')
                    ->description(fn (Invoice $record) => $record->batch)
                    ->searchable(['title', 'batch'])
                    ->wrap(),

                Tables\Columns\TextColumn::make('amount')->money('USD')->sortable(),

                Tables\Columns\TextColumn::make('due_date')
                    ->label('Due')
                    ->date('M j, Y')
                    ->placeholder('On receipt')
                    ->sortable(),

                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->state(fn (Invoice $record) => $record->displayStatus())
                    ->color(fn (Invoice $record) => match (true) {
                        $record->isPaid() => 'success',
                        $record->isOverdue() => 'danger',
                        $record->isOpen() => 'warning',
                        default => 'gray',
                    })
                    ->description(fn (Invoice $record) => match (true) {
                        $record->isPaid() => $record->paid_at?->format('M j, Y'),
                        $record->isOpen() => 'Sent ' . $record->sent_at?->format('M j')
                            . ($record->reminder_count ? ' · reminded ' . $record->reminder_count . '×' : ''),
                        default => null,
                    }),

                Tables\Columns\TextColumn::make('invoice_number')
                    ->label('Invoice #')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(Invoice::statuses()),
                Tables\Filters\SelectFilter::make('batch')
                    ->options(fn () => Invoice::whereNotNull('batch')->distinct()->orderByDesc('batch')->pluck('batch', 'batch')->all()),
            ])
            ->actions([
                Action::make('send')
                    ->label('Send')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('primary')
                    ->visible(fn (Invoice $record) => $record->isDraft())
                    ->requiresConfirmation()
                    ->modalHeading(fn (Invoice $record) => 'Send invoice · $' . number_format((float) $record->amount, 2))
                    ->modalDescription(fn (Invoice $record) => 'Creates the PayPal invoice and emails it to ' . implode(', ', $record->recipients()) . '.')
                    ->action(function (Invoice $record) {
                        if ($invoice = static::attempt(fn () => app(InvoiceBilling::class)->send($record))) {
                            Notification::make()->success()->title('Invoice #' . $invoice->invoice_number . ' sent')->send();
                        }
                    }),

                Action::make('remind')
                    ->label('Remind')
                    ->icon('heroicon-o-bell-alert')
                    ->color('warning')
                    ->visible(fn (Invoice $record) => $record->isOpen())
                    ->requiresConfirmation()
                    ->modalDescription(fn (Invoice $record) => 'Checks PayPal first, so a paid invoice is never chased.'
                        . ($record->reminder_count ? ' Already reminded ' . $record->reminder_count . ' time(s), last on ' . $record->last_reminded_at->format('M j') . '.' : ''))
                    ->action(function (Invoice $record) {
                        if (static::attempt(fn () => app(InvoiceBilling::class)->remind($record) ?? true)) {
                            Notification::make()->success()->title('Reminder sent')->send();
                        }
                    }),

                ActionGroup::make([
                    Action::make('open')
                        ->label('Open PayPal invoice')
                        ->icon('heroicon-o-arrow-top-right-on-square')
                        ->url(fn (Invoice $record) => $record->payment_url)
                        ->openUrlInNewTab()
                        ->visible(fn (Invoice $record) => filled($record->payment_url)),

                    Action::make('checkPayment')
                        ->label('Check payment')
                        ->icon('heroicon-o-arrow-path')
                        ->visible(fn (Invoice $record) => $record->isOpen())
                        ->action(function (Invoice $record) {
                            $paid = static::attempt(fn () => app(InvoiceBilling::class)->sync($record));

                            if ($paid !== null) {
                                Notification::make()->{$paid ? 'success' : 'info'}()->title($paid ? 'Paid' : 'Not paid yet')->send();
                            }
                        }),

                    Action::make('markPaid')
                        ->label('Mark paid (outside PayPal)')
                        ->icon('heroicon-o-banknotes')
                        ->requiresConfirmation()
                        ->modalDescription('For an invoice paid by check or cash. The PayPal invoice is canceled so it cannot be paid twice.')
                        ->visible(fn (Invoice $record) => $record->isOpen() || $record->isDraft())
                        ->action(function (Invoice $record) {
                            $billing = app(InvoiceBilling::class);

                            static::attempt(function () use ($record, $billing) {
                                if ($record->isOpen()) {
                                    $billing->cancel($record);
                                }
                                $billing->markPaid($record->fresh());
                            });

                            Notification::make()->success()->title('Marked paid')->send();
                        }),

                    Action::make('cancel')
                        ->label('Cancel invoice')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Cancels it in PayPal too, so the payment link stops working.')
                        ->visible(fn (Invoice $record) => $record->isOpen() || $record->isDraft())
                        ->action(function (Invoice $record) {
                            if (static::attempt(fn () => app(InvoiceBilling::class)->cancel($record) ?? true)) {
                                Notification::make()->success()->title('Invoice canceled')->send();
                            }
                        }),

                    EditAction::make(),
                ]),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('sendSelected')
                        ->label('Send selected drafts')
                        ->icon('heroicon-o-paper-airplane')
                        ->requiresConfirmation()
                        ->modalDescription('Creates a PayPal invoice for each selected draft and emails each recipient their own. Invoices that are not drafts are skipped.')
                        ->deselectRecordsAfterCompletion()
                        ->action(fn (Collection $records) => static::sendMany($records)),

                    BulkAction::make('remindSelected')
                        ->label('Remind selected')
                        ->icon('heroicon-o-bell-alert')
                        ->requiresConfirmation()
                        ->modalDescription('Emails a reminder for each selected open invoice. Each is checked with PayPal first, so anyone who has paid is skipped.')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records) {
                            @set_time_limit(0);
                            $billing = app(InvoiceBilling::class);
                            $sent = $records->filter(fn (Invoice $i) => $i->isOpen()
                                && static::attempt(fn () => $billing->remind($i) ?? true, notify: false))->count();

                            Notification::make()->success()->title($sent . ' reminder(s) sent')->send();
                        }),

                    BulkAction::make('deleteDrafts')
                        ->label('Delete selected drafts')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Only drafts are deleted — sent and paid invoices are kept for the record.')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records) {
                            $drafts = $records->filter(fn (Invoice $i) => $i->isDraft());
                            $drafts->each->delete();

                            Notification::make()->success()->title($drafts->count() . ' draft(s) deleted')->send();
                        }),
                ]),
            ])
            ->headerActions([
                static::batchAction(),

                Action::make('checkAllPayments')
                    ->label('Check payments')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->action(function () {
                        @set_time_limit(0);
                        $billing = app(InvoiceBilling::class);
                        $open = Invoice::where('status', Invoice::STATUS_SENT)->get();
                        $paid = $open->filter(fn (Invoice $i) => static::attempt(fn () => $billing->sync($i), notify: false))->count();

                        Notification::make()->success()->title($open->count() . ' open invoice(s) checked')->body($paid . ' newly paid.')->send();
                    }),
            ]);
    }

    /** One draft per recipient from a pasted list — "Name, email" or "Name <email>" per line. */
    public static function batchAction(): Action
    {
        return Action::make('newBatch')
            ->label('New batch')
            ->icon('heroicon-o-queue-list')
            ->color('gray')
            ->modalHeading('New invoice batch')
            ->modalDescription('Creates one draft invoice per person, all for the same item and amount. Nothing is sent until you select the drafts and choose Send.')
            ->schema([
                Forms\Components\TextInput::make('batch')->required()->maxLength(255)->placeholder('SLS Dues 2027'),
                Forms\Components\TextInput::make('title')->label('Item')->required()->maxLength(255)->placeholder('2027 Annual Membership Dues'),
                Forms\Components\Textarea::make('description')->rows(2)->maxLength(1000),
                Forms\Components\TextInput::make('amount')->numeric()->prefix('$')->minValue(0.01)->required(),
                Forms\Components\DatePicker::make('due_date')->label('Due')->native(false),
                Forms\Components\Textarea::make('note')->label('Note to recipient')->rows(2)->maxLength(1000),
                Forms\Components\Textarea::make('recipients')
                    ->label('Recipients')
                    ->required()
                    ->rows(10)
                    ->placeholder("Jane Smith, jane@example.com\nJohn Doe <john@example.com>\nsam@example.com")
                    ->helperText('One per line. Paste straight from a spreadsheet — name and email in any order.'),
            ])
            ->modalSubmitActionLabel('Create drafts')
            ->action(function (array $data) {
                ['people' => $people, 'rejected' => $rejected] = static::parseRecipients($data['recipients']);

                foreach ($people as $person) {
                    Invoice::create([
                        'batch' => $data['batch'],
                        'recipient_name' => $person['name'],
                        'email' => $person['email'],
                        'title' => $data['title'],
                        'description' => $data['description'] ?? null,
                        'amount' => $data['amount'],
                        'due_date' => $data['due_date'] ?? null,
                        'note' => $data['note'] ?? null,
                        'status' => Invoice::STATUS_DRAFT,
                    ]);
                }

                Notification::make()
                    ->{$rejected ? 'warning' : 'success'}()
                    ->title(count($people) . ' draft invoice(s) created in "' . $data['batch'] . '"')
                    ->body($rejected ? 'Skipped lines with no valid email: ' . implode('; ', $rejected) : 'Filter by batch, select them and choose Send.')
                    ->persistent((bool) $rejected)
                    ->send();
            });
    }

    /** @return array{people: array<int, array{name: ?string, email: string}>, rejected: array<int, string>} */
    public static function parseRecipients(string $text): array
    {
        $people = [];
        $rejected = [];

        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            if (! preg_match('/[A-Z0-9._%+\'-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $line, $m)) {
                $rejected[] = Str::limit($line, 40);

                continue;
            }

            $email = Str::lower($m[0]);
            $name = trim(preg_replace('/\s+/', ' ', str_replace([$m[0], '<', '>', '"'], ' ', $line)), " \t,;|");

            // One invoice per address, however many times it was pasted, keeping any name given.
            $people[$email] = ['name' => $name !== '' ? $name : ($people[$email]['name'] ?? null), 'email' => $email];
        }

        return ['people' => array_values($people), 'rejected' => $rejected];
    }

    /** Send each draft in turn; a failure on one is reported and the rest still go. */
    public static function sendMany(Collection $records): void
    {
        @set_time_limit(0);

        $billing = app(InvoiceBilling::class);
        $failed = [];
        $sent = 0;

        foreach ($records->filter(fn (Invoice $i) => $i->isDraft()) as $invoice) {
            try {
                $billing->send($invoice);
                $sent++;
            } catch (\Throwable $e) {
                report($e);
                $failed[] = $invoice->email . ' (' . ($e instanceof \App\Exceptions\PayPalException ? ($e->issue() ?? $e->getMessage()) : $e->getMessage()) . ')';
            }
        }

        Notification::make()
            ->{$failed ? 'warning' : 'success'}()
            ->title($sent . ' invoice(s) sent')
            ->body($failed ? 'Not sent: ' . implode('; ', $failed) . '. They are still drafts — fix and send again.' : null)
            ->persistent((bool) $failed)
            ->send();
    }

    /** Same error handling as the hosting actions: a refusal or PayPal error becomes a notification. */
    public static function attempt(\Closure $call, bool $notify = true): mixed
    {
        return HostingAccountResource::attempt($call, $notify);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInvoices::route('/'),
            'create' => Pages\CreateInvoice::route('/create'),
            'edit' => Pages\EditInvoice::route('/{record}/edit'),
        ];
    }
}
