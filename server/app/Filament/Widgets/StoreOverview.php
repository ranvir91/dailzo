<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\OrderResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ServicePincodeResource;
use App\Filament\Resources\UserResource;
use App\Models\Order;
use App\Models\Product;
use App\Models\ServicePincode;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;

class StoreOverview extends BaseWidget
{
    protected static ?int $sort = -2;

    // Mixes revenue/customer counts in with order/product counts a STAFF
    // account would otherwise be fine seeing — simplest to gate the whole
    // widget rather than split it, since a dashboard summary wasn't part of
    // STAFF's explicitly granted scope (Catalog + Orders resources
    // themselves stay fully visible either way).
    public static function canView(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    protected function getStats(): array
    {
        // This is the superadmin's landing page after every login — these 8
        // aggregate queries were previously re-run on every single load. A
        // short TTL keeps the numbers close to live while sparing repeat
        // dashboard visits (and accidental refreshes) the full table scans.
        $numbers = Cache::remember('atlas:dashboard:store-overview', now()->addSeconds(60), function () {
            $pendingStatuses = ['PENDING', 'PAYMENT_PENDING', 'CONFIRMED', 'PROCESSING', 'PACKED'];

            return [
                'orders' => Order::count(),
                'pendingOrders' => Order::whereIn('status', $pendingStatuses)->count(),
                'revenue' => (float) Order::where('status', 'DELIVERED')->sum('total'),
                'customers' => User::where('role', 'CUSTOMER')->count(),
                'products' => Product::count(),
                'outOfStock' => Product::where('stock', '<=', 0)->count(),
                'pincodes' => ServicePincode::count(),
                'activePincodes' => ServicePincode::active()->count(),
            ];
        });

        return [
            Stat::make('Orders', $numbers['orders'])
                ->description($numbers['pendingOrders'].' open')
                ->color('primary')
                ->url(OrderResource::getUrl()),

            Stat::make('Revenue (delivered)', '₹'.number_format($numbers['revenue'], 2))
                ->color('success')
                ->url(OrderResource::getUrl()),

            Stat::make('Customers', $numbers['customers'])
                ->url(UserResource::getUrl()),

            Stat::make('Products', $numbers['products'])
                ->description($numbers['outOfStock'].' out of stock')
                ->color($numbers['outOfStock'] > 0 ? 'warning' : 'gray')
                ->url(ProductResource::getUrl()),

            Stat::make('Pincodes', $numbers['pincodes'])
                ->description($numbers['activePincodes'].' active')
                ->color('gray')
                ->url(ServicePincodeResource::getUrl()),
        ];
    }
}
