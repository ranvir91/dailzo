<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\VisibleToSuperAdminOnly;
use App\Models\StoreSetting;
use App\Services\OrphanedUploadsService;
use App\Services\SmsService;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Tabs;
use Filament\Forms\Components\Tabs\Tab;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\View;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class ManageStoreSettings extends Page implements HasForms
{
    use InteractsWithForms;
    use VisibleToSuperAdminOnly;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationGroup = 'Settings';

    protected static ?string $title = 'Store settings';

    protected static string $view = 'filament.pages.manage-store-settings';

    public ?array $data = [];

    /** @var Collection<int, array{path: string, name: string, size: int, modifiedAt: int, url: string}> */
    public Collection $orphans;

    /** Only ever set by clicking "Check balance" — never fetched on page load. */
    public ?array $smsBalance = null;

    public static function canAccess(): bool
    {
        return static::isSuperAdmin();
    }

    public function mount(): void
    {
        $s = StoreSetting::current();

        $this->refresh();

        $this->form->fill([
            'delivery_charges' => $s->delivery_charges,
            'tax' => $s->tax,
            'min_order_value' => $s->min_order_value,
            'min_order_value_enabled' => $s->min_order_value_enabled,
            'max_freebie_quantity_per_order' => $s->max_freebie_quantity_per_order,
            'maintenance_mode' => $s->maintenance_mode,
            'app_version' => $s->app_version,
            'store_open_time' => $s->store_open_time,
            'store_close_time' => $s->store_close_time,
            'payment_methods' => $s->payment_methods,
            'acquisition_milestone_window' => $s->acquisition_milestone_window,
            'acquisition_order1_min_value' => $s->acquisition_order1_min_value,
            'acquisition_order2_deadline_days' => $s->acquisition_order2_deadline_days,
            'acquisition_order3_deadline_days' => $s->acquisition_order3_deadline_days,
            'acquisition_reminder_days' => $s->acquisition_reminder_days,
            'acquisition_coupon_amount' => $s->acquisition_coupon_amount,
            'acquisition_enabled' => $s->acquisition_enabled,
            'live_tracking_enabled' => $s->live_tracking_enabled,
            'max_product_images' => $s->max_product_images,
            'payment_qr_code' => $s->payment_qr_code,
            'invoice_signature' => $s->invoice_signature,
            'business_name' => $s->business_name,
            'business_address' => $s->business_address,
            'business_state' => $s->business_state,
            'business_pincode' => $s->business_pincode,
            'gstin' => $s->gstin,
            'pan' => $s->pan,
            'fssai_license' => $s->fssai_license,
            'cin' => $s->cin,
            'notice_enabled' => $s->notice_enabled,
            'notice_message' => $s->notice_message,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Tabs::make('Settings')
                    ->persistTabInQueryString()
                    ->tabs([
                        // Everything that changes what a customer pays at
                        // checkout — base charges plus the one promo-style
                        // mechanic (freebies) that also affects the total.
                        Tab::make('Checkout & pricing')
                            ->icon('heroicon-o-banknotes')
                            ->schema([
                                Section::make('Charges')->schema([
                                    TextInput::make('delivery_charges')->numeric()->prefix('₹')->required(),
                                    TextInput::make('tax')->numeric()->suffix('%')->required(),
                                    TextInput::make('min_order_value')->numeric()->prefix('₹')->required(),
                                    Toggle::make('min_order_value_enabled')->label('Enforce minimum order value'),
                                ])->columns(2),

                                Section::make('Freebies')
                                    ->description('How many freebie units a customer may add in total per order, across any product marked as a freebie (Catalog > Products). Each freebie product sets its own price and unlock threshold.')
                                    ->schema([
                                        TextInput::make('max_freebie_quantity_per_order')
                                            ->label('Max freebie units per order')
                                            ->numeric()->integer()->minValue(1)->default(1)->required(),
                                    ]),

                                Section::make('Payment QR code')
                                    ->description('Shown to customers as a scan-to-pay option during checkout.')
                                    ->schema([
                                        FileUpload::make('payment_qr_code')
                                            ->label('QR code')
                                            ->image()->disk('web')->directory('uploads')->visibility('public')
                                            ->hintAction(
                                                Action::make('previewPaymentQrCode')
                                                    ->label('Preview in app')
                                                    ->icon('heroicon-o-eye')
                                                    ->modalHeading('Payment section preview')
                                                    ->modalSubmitAction(false)
                                                    ->modalCancelActionLabel('Close')
                                                    ->modalContent(fn () => view('filament.pages.partials.qr-code-preview', [
                                                        'qrPath' => StoreSetting::current()->payment_qr_code,
                                                    ]))
                                            ),
                                    ]),
                            ]),

                        // The new-customer milestone mechanic — already its
                        // own cohesive feature with enough fields to warrant
                        // a tab of its own rather than sharing one.
                        Tab::make('Customer acquisition')
                            ->icon('heroicon-o-gift')
                            ->schema([
                                Section::make('Customer acquisition & retention')
                                    ->description('The new-customer milestone mechanic: a goodie on order 1 and 2 (configured in Marketing > Acquisition Goodies), a cashback coupon on order 3. Regular promotions/coupons are unaffected.')
                                    ->schema([
                                        Toggle::make('acquisition_enabled')
                                            ->label('Enabled')
                                            ->helperText('Off switches this mechanic off immediately, store-wide, without touching any other settings.')
                                            ->columnSpanFull(),
                                        TextInput::make('acquisition_milestone_window')
                                            ->label('Milestone window (orders)')
                                            ->numeric()->integer()->minValue(1)->required()
                                            ->helperText('After a customer\'s Nth order, this mechanic stops applying to them entirely.'),
                                        TextInput::make('acquisition_order1_min_value')
                                            ->label('Order 1 minimum order value')
                                            ->numeric()->prefix('₹')->required()
                                            ->helperText('Order 1 must be at least this value to earn the welcome goodie. Set to 0 to disable.'),
                                        TextInput::make('acquisition_order2_deadline_days')
                                            ->label('Order 2 deadline (days after order 1)')
                                            ->numeric()->integer()->minValue(1)->required(),
                                        TextInput::make('acquisition_order3_deadline_days')
                                            ->label('Order 3 deadline (days after order 2)')
                                            ->numeric()->integer()->minValue(1)->required(),
                                        TextInput::make('acquisition_coupon_amount')
                                            ->label('Order 3 cashback coupon amount')
                                            ->numeric()->prefix('₹')->required(),
                                        TagsInput::make('acquisition_reminder_days')
                                            ->label('Reminder days (after order 1, if order 2 not yet placed)')
                                            ->placeholder('5, 10')
                                            ->columnSpanFull(),
                                    ])->columns(2),
                            ]),

                        // App-behavior toggles and operational config — none
                        // of these touch what a customer is charged, they
                        // just change how the app itself behaves.
                        Tab::make('App & operations')
                            ->icon('heroicon-o-cog-6-tooth')
                            ->schema([
                                Section::make('Store')->schema([
                                    TextInput::make('app_version')->required(),
                                    TimePicker::make('store_open_time')->seconds(false)->required(),
                                    TimePicker::make('store_close_time')->seconds(false)->required(),
                                    TagsInput::make('payment_methods')->placeholder('COD, UPI, Cards')->required(),
                                    Toggle::make('maintenance_mode')
                                        ->label('Maintenance mode')
                                        ->helperText('When on, the mobile app shows a maintenance screen.'),
                                ])->columns(2),

                                Section::make('Notice')
                                    ->description('A short message shown to every customer in the mobile app home screen — e.g. a holiday delivery schedule or a planned outage. Off by default.')
                                    ->schema([
                                        Toggle::make('notice_enabled')
                                            ->label('Show notice in app')
                                            ->live()
                                            ->columnSpanFull(),
                                        Textarea::make('notice_message')
                                            ->label('Message')
                                            ->rows(2)
                                            ->maxLength(500)
                                            ->visible(fn ($get) => $get('notice_enabled'))
                                            ->required(fn ($get) => $get('notice_enabled'))
                                            ->columnSpanFull(),
                                    ]),

                                Section::make('Delivery tracking')
                                    ->description('Lets customers watch their delivery partner move live on a map once an order is out for delivery.')
                                    ->schema([
                                        Toggle::make('live_tracking_enabled')
                                            ->label('Enable live rider tracking')
                                            ->helperText('When on, customers can tap "Track order" to see the delivery partner\'s live location once their order is out for delivery.'),
                                    ]),

                                Section::make('Catalog performance')
                                    ->description('Some products carry several images (6 or more) — capping how many the app actually fetches per product keeps the catalog API response light. Atlas itself still shows every image for editing; this only trims what\'s sent to the app.')
                                    ->schema([
                                        TextInput::make('max_product_images')
                                            ->label('Max images per product in the app')
                                            ->numeric()->integer()->minValue(1)->maxValue(20)->required(),
                                    ]),

                                Section::make('SMS gateway')
                                    ->description('Check your SMS Gateway Hub (smsgatewayhub.com) account balance — only fetched when you click, never automatically.')
                                    ->schema([
                                        View::make('filament.pages.partials.sms-balance')
                                            ->viewData(fn () => ['balance' => $this->smsBalance]),
                                    ]),
                            ]),

                        // Legal/business identity — printed on invoices,
                        // unrelated to pricing or app behavior.
                        Tab::make('Business & invoice')
                            ->icon('heroicon-o-document-text')
                            ->schema([
                                Section::make('Invoice details')
                                    ->description('Printed on every order invoice as the seller block, and used to decide CGST+SGST vs IGST against the delivery address state.')
                                    ->schema([
                                        TextInput::make('business_name')->label('Legal business name')->maxLength(255),
                                        TextInput::make('gstin')->label('GSTIN')->maxLength(20),
                                        Textarea::make('business_address')->rows(2)->columnSpanFull(),
                                        TextInput::make('business_state')->label('State'),
                                        TextInput::make('business_pincode')->label('Pincode'),
                                        TextInput::make('pan')->label('PAN'),
                                        TextInput::make('fssai_license')->label('FSSAI license no.')
                                            ->helperText('Leave blank if not applicable.'),
                                        TextInput::make('cin')->label('CIN')
                                            ->helperText('Leave blank if not applicable.'),
                                    ])->columns(2),

                                Section::make('Authorized signatory')
                                    ->description('Printed on every order invoice, near the authorized-signatory line.')
                                    ->schema([
                                        FileUpload::make('invoice_signature')
                                            ->label('Signature')
                                            ->image()->disk('web')->directory('uploads')->visibility('public'),
                                    ]),
                            ]),

                        // Server housekeeping — unrelated to any of the above,
                        // but there's only ever been one of these (orphaned
                        // uploads), so it doesn't need a page of its own.
                        Tab::make('Server & storage')
                            ->icon('heroicon-o-server')
                            ->schema([
                                Section::make('Optimize server')
                                    ->description('Files in public/uploads that no product image or category icon references anymore. Safe to delete — the same check the uploads:prune-orphans command runs.')
                                    ->schema([
                                        View::make('filament.pages.partials.optimize-server')
                                            ->viewData(fn () => [
                                                'orphans' => $this->orphans,
                                                'totalSize' => $this->getTotalSize(),
                                            ]),
                                    ]),
                            ]),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        StoreSetting::current()->update($this->form->getState());

        Notification::make()->success()->title('Store settings saved')->send();
    }

    public function refresh(): void
    {
        $this->orphans = app(OrphanedUploadsService::class)->find();
    }

    public function deleteFile(string $path): void
    {
        app(OrphanedUploadsService::class)->delete([$path]);

        $this->refresh();

        Notification::make()->title('File deleted')->success()->send();
    }

    public function deleteAll(): void
    {
        $count = app(OrphanedUploadsService::class)->delete($this->orphans->pluck('path')->all());

        $this->refresh();

        Notification::make()->title("Deleted {$count} orphaned file(s)")->success()->send();
    }

    public function checkSmsBalance(): void
    {
        $this->smsBalance = app(SmsService::class)->checkBalance();

        if ($this->smsBalance['ok']) {
            Notification::make()->success()->title('SMS balance: '.$this->smsBalance['balance'])->send();
        } else {
            Notification::make()->danger()->title('Could not check SMS balance')->body($this->smsBalance['message'])->send();
        }
    }

    public function getTotalSize(): string
    {
        $bytes = $this->orphans->sum('size');

        return $bytes >= 1024 * 1024
            ? number_format($bytes / (1024 * 1024), 1).' MB'
            : number_format($bytes / 1024, 1).' KB';
    }
}
