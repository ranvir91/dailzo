import 'package:flutter/material.dart';

import '../models/address.dart';
import '../models/cart.dart';
import '../models/coupon.dart';
import '../models/product.dart';
import '../services/api_service.dart';
import '../services/freebie_pricing.dart';

class CheckoutScreen extends StatefulWidget {
  const CheckoutScreen({
    super.key,
    required this.cart,
    required this.productsById,
    required this.addresses,
    required this.coupons,
    required this.onOrderPlaced,
    required this.onAddAddress,
    this.hasPriorOrders = false,
    this.minOrderValueEnabled = false,
    this.minOrderValue = 0,
    this.deliveryCharges = 0,
    this.maxFreebieQuantityPerOrder = 1,
    this.paymentMethods = const ['COD', 'UPI', 'Cards'],
  });

  final Cart cart;
  final Map<String, Product> productsById;
  final List<Address> addresses;
  final List<Coupon> coupons;
  final Future<void> Function() onOrderPlaced;

  /// Opens the address-management screen; called when the user taps "Add
  /// address" from the empty-address state below. The caller is
  /// responsible for the actual add flow (reuses the Profile screen) — this
  /// screen just refreshes its own address list once that returns.
  final Future<void> Function() onAddAddress;
  final bool hasPriorOrders;
  final bool minOrderValueEnabled;
  final double minOrderValue;
  final double deliveryCharges;
  final int maxFreebieQuantityPerOrder;

  /// Store-configured list of payment methods (Atlas > Settings > App &
  /// operations), in the exact string form the order/payment APIs expect —
  /// not a hardcoded fixed set, so adding/removing one in Atlas takes
  /// effect here without an app update.
  final List<String> paymentMethods;

  @override
  State<CheckoutScreen> createState() => _CheckoutScreenState();
}

class _CheckoutScreenState extends State<CheckoutScreen> {
  late String _paymentMethod;
  String? _selectedAddressId;
  Coupon? _selectedCoupon;
  bool _isSubmitting = false;
  bool _loadingAddresses = false;
  late List<Address> _addresses;

  @override
  void initState() {
    super.initState();
    _addresses = widget.addresses;
    _paymentMethod = widget.paymentMethods.isNotEmpty
        ? widget.paymentMethods.first
        : 'COD';
    _selectDefaultAddress();
  }

  void _selectDefaultAddress() {
    if (_addresses.isEmpty) return;
    _selectedAddressId = _addresses
        .firstWhere((address) => address.isDefault, orElse: () => _addresses.first)
        .id;
  }

  Future<void> _addAddress() async {
    setState(() => _loadingAddresses = true);
    try {
      await widget.onAddAddress();
      final addresses = await ApiService.instance.fetchAddresses();
      if (!mounted) return;
      setState(() {
        _addresses = addresses;
        _selectDefaultAddress();
      });
    } finally {
      if (mounted) setState(() => _loadingAddresses = false);
    }
  }

  double _subtotal() {
    final effectivePrices = FreebiePricing.effectivePrices(
      cart: widget.cart,
      productsById: widget.productsById,
      maxFreebieQuantityPerOrder: widget.maxFreebieQuantityPerOrder,
    );
    var total = 0.0;
    for (final item in widget.cart.items) {
      final price = effectivePrices[item.id];
      if (price == null) continue;
      total += price * item.quantity;
    }
    return total;
  }

  /// A coupon is only usable when the cart meets its own minimum order
  /// value, it isn't restricted to first-time orders the user already
  /// placed one, it hasn't passed its expiry, and — the check that was
  /// missing before — the signed-in user hasn't already redeemed it as many
  /// times as its perUserLimit allows. This mirrors (but does not replace)
  /// the authoritative checks in CouponService::resolveForCheckout on the
  /// backend, which rejects the order outright if any of these slip
  /// through here.
  bool _isCouponEligible(Coupon coupon, double subtotal) {
    if (!coupon.isActive) return false;
    if (subtotal < coupon.minOrderValue) return false;
    if (coupon.firstOrderOnly && widget.hasPriorOrders) return false;
    if (coupon.expiresAt != null && coupon.expiresAt!.isBefore(DateTime.now())) {
      return false;
    }
    if (coupon.isExhaustedByUser) return false;
    return true;
  }

  String _ineligibilityReason(Coupon coupon, double subtotal) {
    if (!coupon.isActive) {
      return 'unavailable';
    }
    if (subtotal < coupon.minOrderValue) {
      return 'min order ₹${coupon.minOrderValue.toStringAsFixed(0)}';
    }
    if (coupon.firstOrderOnly && widget.hasPriorOrders) {
      return 'first order only';
    }
    if (coupon.expiresAt != null && coupon.expiresAt!.isBefore(DateTime.now())) {
      return 'expired';
    }
    if (coupon.isExhaustedByUser) {
      return 'usage limit reached';
    }
    return 'not eligible';
  }

  String _describeDiscount(Coupon coupon) {
    if (coupon.isPercentage) {
      final cap = coupon.maxDiscountAmount > 0
          ? ', up to ₹${coupon.maxDiscountAmount.toStringAsFixed(0)}'
          : '';
      return '${coupon.discount.toStringAsFixed(0)}% off$cap';
    }
    return '₹${coupon.discount.toStringAsFixed(0)} off';
  }

  double _discountAmount(double subtotal) {
    final coupon = _selectedCoupon;
    if (coupon == null || !_isCouponEligible(coupon, subtotal)) return 0;
    double amount = coupon.isPercentage
        ? subtotal * (coupon.discount / 100)
        : coupon.discount;
    if (coupon.isPercentage && coupon.maxDiscountAmount > 0) {
      amount = amount > coupon.maxDiscountAmount ? coupon.maxDiscountAmount : amount;
    }
    return amount > subtotal ? subtotal : amount;
  }

  @override
  Widget build(BuildContext context) {
    final subtotal = _subtotal();
    final delivery = widget.cart.items.isEmpty ? 0.0 : widget.deliveryCharges;
    final discount = _discountAmount(subtotal);
    final total = (subtotal + delivery - discount).clamp(0, double.infinity).toDouble();
    final belowMinimum = widget.minOrderValueEnabled && subtotal < widget.minOrderValue;

    return Scaffold(
      appBar: AppBar(title: const Text('Checkout')),
      body: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          children: [
            if (_addresses.isEmpty)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(14),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text('No saved delivery address found. Add one before placing an order.'),
                      const SizedBox(height: 4),
                      Align(
                        alignment: Alignment.centerLeft,
                        child: TextButton.icon(
                          onPressed: _loadingAddresses ? null : _addAddress,
                          icon: _loadingAddresses
                              ? const SizedBox(
                                  width: 16,
                                  height: 16,
                                  child: CircularProgressIndicator(strokeWidth: 2),
                                )
                              : const Icon(Icons.add_location_alt_outlined, size: 18),
                          label: const Text('Add delivery address'),
                          style: TextButton.styleFrom(padding: EdgeInsets.zero),
                        ),
                      ),
                    ],
                  ),
                ),
              )
            else
              DropdownButtonFormField<String>(
                initialValue: _selectedAddressId,
                decoration: const InputDecoration(labelText: 'Delivery address'),
                items: _addresses
                    .map(
                      (address) => DropdownMenuItem(
                        value: address.id,
                        child: Text('${address.label}: ${address.displayLine}'),
                      ),
                    )
                    .toList(),
                onChanged: (value) => setState(() => _selectedAddressId = value),
              ),
            const SizedBox(height: 12),
            DropdownButtonFormField<Coupon?>(
              initialValue: _selectedCoupon,
              decoration: const InputDecoration(labelText: 'Coupon'),
              items: [
                const DropdownMenuItem<Coupon?>(value: null, child: Text('No coupon')),
                ...widget.coupons.map((coupon) {
                  final eligible = _isCouponEligible(coupon, subtotal);
                  return DropdownMenuItem<Coupon?>(
                    value: coupon,
                    enabled: eligible,
                    child: Text(
                      eligible
                          ? '${coupon.code} — ${_describeDiscount(coupon)}'
                          : '${coupon.code} (${_ineligibilityReason(coupon, subtotal)})',
                      style: eligible
                          ? null
                          : TextStyle(color: Colors.grey.shade500),
                    ),
                  );
                }),
              ],
              onChanged: (value) {
                if (value != null && !_isCouponEligible(value, subtotal)) return;
                setState(() => _selectedCoupon = value);
              },
            ),
            const SizedBox(height: 12),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Payment method', style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
                    const SizedBox(height: 6),
                    SegmentedButton<String>(
                      segments: widget.paymentMethods
                          .map((method) => ButtonSegment(
                                value: method,
                                label: Text(method),
                              ))
                          .toList(),
                      selected: {_paymentMethod},
                      onSelectionChanged: (value) => setState(() => _paymentMethod = value.first),
                    ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 12),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [const Text('Subtotal'), Text('₹${subtotal.toStringAsFixed(0)}')],
                    ),
                    const SizedBox(height: 6),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [const Text('Delivery'), Text('₹${delivery.toStringAsFixed(0)}')],
                    ),
                    const SizedBox(height: 6),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [const Text('Discount'), Text('-₹${discount.toStringAsFixed(0)}')],
                    ),
                    const Divider(),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        const Text('Total', style: TextStyle(fontWeight: FontWeight.w700)),
                        Text('₹${total.toStringAsFixed(0)}', style: const TextStyle(fontWeight: FontWeight.w700)),
                      ],
                    ),
                  ],
                ),
              ),
            ),
            if (belowMinimum) ...[
              const SizedBox(height: 4),
              Text(
                'Minimum order value is ₹${widget.minOrderValue.toStringAsFixed(0)}. Add ₹${(widget.minOrderValue - subtotal).toStringAsFixed(0)} more to place your order.',
                textAlign: TextAlign.center,
                style: TextStyle(
                  fontSize: 12,
                  color: Theme.of(context).colorScheme.error,
                ),
              ),
            ],
            const Spacer(),
            SizedBox(
              width: double.infinity,
              child: ElevatedButton(
                onPressed: _isSubmitting || _selectedAddressId == null || belowMinimum
                    ? null
                    : () async {
                        setState(() => _isSubmitting = true);
                        try {
                          final order = await ApiService.instance.createOrder(
                            addressId: _selectedAddressId!,
                            paymentMethod: _paymentMethod,
                            total: total,
                            items: widget.cart.items,
                            couponCode: _selectedCoupon?.code,
                          );
                          String? paymentError;
                          try {
                            await ApiService.instance.createPayment(
                              orderId: order.id,
                              method: _paymentMethod,
                              amount: total,
                            );
                          } catch (error) {
                            paymentError = error.toString();
                          }
                          for (final item in widget.cart.items) {
                            try {
                              await ApiService.instance
                                  .removeCartItem(item.id);
                            } catch (_) {
                              // Best-effort cleanup; onOrderPlaced still
                              // refreshes the cart from the server after.
                            }
                          }
                          await widget.onOrderPlaced();
                          if (!context.mounted) return;
                          Navigator.of(context).pop();
                          ScaffoldMessenger.of(context).showSnackBar(
                            SnackBar(
                              content: Text(
                                paymentError == null
                                    ? 'Order number ${order.id} placed successfully'
                                    : 'Order number ${order.id} created. Payment pending: $paymentError',
                              ),
                            ),
                          );
                        } catch (error) {
                          if (!context.mounted) return;
                          // Show the server's message as-is (e.g. "You have
                          // already used this coupon the maximum number of
                          // times") — no "Checkout failed:"/"Exception:"
                          // framing in front of it.
                          ScaffoldMessenger.of(context).showSnackBar(
                            SnackBar(content: Text('$error')),
                          );
                        } finally {
                          if (mounted) {
                            setState(() => _isSubmitting = false);
                          }
                        }
                      },
                child: _isSubmitting
                    ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                    : const Text('Place order'),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
