<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DeliveryAssignment;
use App\Models\Order;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Services\AcquisitionService;
use App\Services\CouponService;
use App\Services\InvoiceService;
use App\Services\SmsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    private const WITH = ['items.product', 'coupon'];

    public function __construct(
        private readonly CouponService $coupons,
        private readonly InvoiceService $invoices,
        private readonly SmsService $sms,
        private readonly AcquisitionService $acquisition,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'addressId' => ['sometimes', 'nullable', 'integer'],
            'paymentMethod' => ['required', 'string'],
            // Kept for backward compatibility with older app builds; no
            // longer trusted for the order total (see below) — a client
            // could otherwise send any total it likes, coupon rules or not.
            'total' => ['required', 'numeric'],
            'couponCode' => ['sometimes', 'nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.productId' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        $settings = StoreSetting::current();

        $products = Product::with('category')
            ->whereIn('id', collect($data['items'])->pluck('productId'))
            ->get()
            ->keyBy('id');

        $prices = $products->map(fn (Product $p) => (float) ($p->discounted_price ?? $p->price));

        // Snapshotted onto each order_item below so a category's tax_rate
        // (or a product's own override — see Product::getTaxRateAttribute)
        // changing later never rewrites an already-placed order's invoice.
        $taxRates = $products->map(fn (Product $p) => (float) $p->tax_rate);

        // order_items.mrp snapshots the product's MRP (= price, now that
        // there's no separate mrp field) at order time, distinct from the
        // above $prices (what was actually charged) — the invoice's
        // MRP/discount columns must stay frozen even if price changes later.
        $mrps = $products->map(fn (Product $p) => (float) $p->price);

        $this->applyFreebiePricing($data['items'], $prices, $products, $settings);

        $subtotal = collect($data['items'])
            ->sum(fn (array $item) => ($prices[$item['productId']] ?? 0) * $item['quantity']);

        if ($settings->min_order_value_enabled && $subtotal < (float) $settings->min_order_value) {
            abort(400, "Minimum order value is ₹{$settings->min_order_value}. Please add more items to your cart.");
        }

        $order = DB::transaction(function () use ($request, $data, $prices, $taxRates, $mrps, $subtotal, $settings) {
            ['coupon' => $coupon, 'discount' => $discount] = $this->coupons->resolveForCheckout(
                $data['couponCode'] ?? null,
                $request->user(),
                $subtotal,
            );

            $total = max(0, $subtotal + (float) $settings->delivery_charges - $discount);

            $order = $request->user()->orders()->create([
                'status' => 'PENDING',
                'payment_method' => $data['paymentMethod'],
                'total' => $total,
                'coupon_id' => $coupon?->id,
                'discount_amount' => $discount,
                'delivery_charges' => (float) $settings->delivery_charges,
                'address_id' => $data['addressId'] ?? null,
            ]);

            foreach ($data['items'] as $item) {
                $order->items()->create([
                    'product_id' => $item['productId'],
                    'quantity' => $item['quantity'],
                    'price' => $prices[$item['productId']] ?? 0,
                    'tax_rate' => $taxRates[$item['productId']] ?? 0,
                    'mrp' => $mrps[$item['productId']] ?? 0,
                ]);
            }

            if ($coupon) {
                $coupon->usages()->create([
                    'user_id' => $request->user()->id,
                    'order_id' => $order->id,
                ]);
            }

            return $order;
        });

        if ($request->user()->phone) {
            $this->sms->send($request->user()->phone, 'order_placed', [
                'orderId' => $order->id,
                'total' => number_format((float) $order->total, 2),
            ]);
        }

        $this->acquisition->assignGoodieForPacking($order);

        return ApiResponse::success($this->present($order->load(self::WITH)), 'Order created successfully');
    }

    /**
     * Drops keys the customer app never reads (order.dart only parses
     * id/status/total/paymentMethod/items — see its fromJson) to keep this
     * response light. Deliberately scoped to this controller only: the
     * delivery-partner app's own order response (PartnerOrderController)
     * shares the same Order model but still needs createdAt, so that trim
     * can't happen at the model level without breaking it there.
     */
    private function present(Order $order): array
    {
        $data = $order->toArray();
        unset(
            $data['userId'],
            $data['vendorId'],
            $data['couponId'],
            $data['discountAmount'],
            $data['deliveryCharges'],
            $data['addressId'],
            $data['createdAt'],
            $data['updatedAt'],
            $data['coupon'],
        );

        return $data;
    }

    /** @param  \Illuminate\Support\Collection<int, Order>  $orders */
    private function presentMany($orders): array
    {
        return $orders->map(fn (Order $order) => $this->present($order))->all();
    }

    private const ORDERS_PER_PAGE = 20;

    /**
     * Offset pagination (not paginate()'s LengthAwarePaginator) — the
     * mobile app's infinite scroll only needs "is there another page"
     * (inferred client-side from getting a full page back), not a total
     * count, so this skips the extra COUNT query on every request.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Order::with(self::WITH)->orderByDesc('created_at');

        if (! $request->user()->isAdmin()) {
            $query->where('user_id', $request->user()->id);
        }

        $page = max(1, (int) $request->integer('page', 1));
        $orders = $query->forPage($page, self::ORDERS_PER_PAGE)->get();

        return ApiResponse::success($this->presentMany($orders), 'Orders fetched successfully');
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $order = $this->find($request, $id);

        return ApiResponse::success(
            $order ? $this->present($order) : null,
            $order ? 'Order fetched successfully' : 'Order not found',
        );
    }

    /**
     * Polled by the customer app's "Track order" screen. trackingEnabled is
     * the single source of truth the client needs — folds in the
     * StoreSetting kill switch and the delivery stage so the app never has
     * to separately ask whether the feature itself is on.
     */
    public function tracking(Request $request, string $id): JsonResponse
    {
        $order = $this->find($request, $id);
        if (! $order) {
            return ApiResponse::success(null, 'Order not found');
        }

        $assignment = $order->activeAssignment;
        $settings = StoreSetting::current();

        $trackingEnabled = (bool) $settings->live_tracking_enabled
            && $assignment?->status === DeliveryAssignment::STATUS_OUT_FOR_DELIVERY
            && $assignment->current_lat !== null
            && $assignment->current_lng !== null;

        return ApiResponse::success([
            'trackingEnabled' => $trackingEnabled,
            'deliveryStatus' => $assignment?->status,
            'latitude' => $trackingEnabled ? (float) $assignment->current_lat : null,
            'longitude' => $trackingEnabled ? (float) $assignment->current_lng : null,
            'updatedAt' => $trackingEnabled ? $assignment->location_updated_at?->toIso8601String() : null,
        ], 'Tracking status fetched successfully');
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $order = $this->find($request, $id);
        if (! $order) {
            return ApiResponse::success(null, 'Order not found');
        }

        if (in_array($order->status, ['DELIVERED', 'CANCELLED'], true)) {
            return ApiResponse::success($order, 'Order cannot be cancelled in its current state');
        }

        $order->update(['status' => 'CANCELLED']);

        return ApiResponse::success($this->present($order->load(self::WITH)), 'Order cancelled successfully');
    }

    public function updateStatus(Request $request, string $id): JsonResponse
    {
        $order = Order::find($id);
        if (! $order) {
            return ApiResponse::success(null, 'Order not found');
        }

        $data = $request->validate(['status' => ['required', 'string']]);

        if (! $order->canTransitionTo($data['status'])) {
            return ApiResponse::success($this->present($order->load(self::WITH)), 'Invalid order status transition');
        }

        $order->update(['status' => $data['status']]);

        if ($data['status'] === 'DELIVERED') {
            $this->acquisition->onOrderDelivered($order);
        }

        return ApiResponse::success($this->present($order->load(self::WITH)), 'Order status updated successfully');
    }

    public function invoice(Request $request, string $id): JsonResponse|Response
    {
        $order = $this->find($request, $id);
        if (! $order) {
            return ApiResponse::success(null, 'Order not found');
        }

        $pdf = $this->invoices->render($order);

        return $pdf->stream("invoice-{$this->invoices->invoiceNumber($order)}.pdf");
    }

    private function find(Request $request, string $id): ?Order
    {
        $query = Order::with(self::WITH)->whereKey($id);

        if (! $request->user()->isAdmin()) {
            $query->where('user_id', $request->user()->id);
        }

        return $query->first();
    }

    /**
     * Overrides $prices in place for any item that qualifies as a freebie —
     * never trusts the client for this, re-derived from scratch server-side
     * every time:
     *
     *   - the product must have is_freebie = true
     *   - every OTHER item in the cart (i.e. not itself a freebie product),
     *     priced normally, must already total at least THIS product's own
     *     freebie_min_order_value (different freebie products may unlock at
     *     different spend levels)
     *   - the TOTAL quantity of freebie units charged at freebie price in
     *     this order — summed across every distinct freebie product, not
     *     just this one — must not exceed
     *     store_settings.max_freebie_quantity_per_order. This is a single
     *     store-wide cap rather than a per-product one: capping per product
     *     let a customer pick up 1 of freebie A *and* 1 of freebie B when
     *     only one freebie total was intended, which was a real bug.
     *
     * Freebie items are processed in cart order; once the global cap is
     * used up, any further freebie lines (whether the same or a different
     * product) revert to normal pricing — a line is never split into a
     * freebie-priced portion plus a normal-priced one.
     *
     * @param  array<int, array{productId: int, quantity: int}>  $items
     * @param  Collection<int, Product>  $products  Keyed by product id.
     */
    private function applyFreebiePricing(array $items, Collection $prices, Collection $products, StoreSetting $settings): void
    {
        $isFreebieItem = fn (array $item) => (bool) $products->get($item['productId'])?->is_freebie;

        $freebieItems = collect($items)->filter($isFreebieItem);
        if ($freebieItems->isEmpty()) {
            return;
        }

        $regularSubtotal = collect($items)
            ->reject($isFreebieItem)
            ->sum(fn (array $item) => ($prices[$item['productId']] ?? 0) * $item['quantity']);

        $remaining = (int) $settings->max_freebie_quantity_per_order;

        foreach ($freebieItems as $item) {
            if ($remaining <= 0) {
                break;
            }

            $product = $products->get($item['productId']);
            if ($regularSubtotal < (float) $product->freebie_min_order_value) {
                continue;
            }

            $qty = $item['quantity'];
            if ($qty <= $remaining) {
                $prices[$item['productId']] = (float) $product->freebie_price;
                $remaining -= $qty;
            }
        }
    }
}
