import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';

import '../models/cart.dart';
import '../models/product.dart';
import '../services/freebie_pricing.dart';
import '../theme/app_colors.dart';
import '../widgets/image_placeholder.dart';

class CartScreen extends StatelessWidget {
  const CartScreen({
    super.key,
    required this.cart,
    required this.productsById,
    required this.onRefresh,
    required this.onRemoveItem,
    required this.onUpdateQuantity,
    required this.onCheckout,
    this.isServiceable = true,
    this.minOrderValueEnabled = false,
    this.minOrderValue = 0,
    this.deliveryCharges = 0,
    this.maxFreebieQuantityPerOrder = 1,
    this.onBrowseProducts,
  });

  final Cart cart;
  final Map<String, Product> productsById;
  final Future<void> Function() onRefresh;
  final Future<void> Function(String itemId) onRemoveItem;
  final Future<void> Function({required String itemId, required int quantity})
      onUpdateQuantity;
  final Future<void> Function() onCheckout;
  final bool isServiceable;
  final bool minOrderValueEnabled;
  final double minOrderValue;
  final double deliveryCharges;
  final int maxFreebieQuantityPerOrder;

  /// Jumps back to the catalog (home tab) — only shown on the empty state
  /// when the caller wires it up; harmless to omit (e.g. in tests).
  final VoidCallback? onBrowseProducts;

  double _subtotal(Map<String, double> effectivePrices) {
    var total = 0.0;
    for (final item in cart.items) {
      final price = effectivePrices[item.id];
      if (price == null) continue;
      total += price * item.quantity;
    }
    return total;
  }

  @override
  Widget build(BuildContext context) {
    final effectivePrices = FreebiePricing.effectivePrices(
      cart: cart,
      productsById: productsById,
      maxFreebieQuantityPerOrder: maxFreebieQuantityPerOrder,
    );
    final freebieUnitsInCart =
        FreebiePricing.freebieUnitsInCart(cart: cart, productsById: productsById);
    final subtotal = _subtotal(effectivePrices);
    final delivery = cart.items.isEmpty ? 0.0 : deliveryCharges;
    final total = subtotal + delivery;
    final belowMinimum = minOrderValueEnabled && subtotal < minOrderValue;
    final canCheckout = isServiceable && !belowMinimum;

    if (cart.items.isEmpty) {
      return RefreshIndicator(
        onRefresh: onRefresh,
        child: _buildEmptyState(context),
      );
    }

    return RefreshIndicator(
      onRefresh: onRefresh,
      child: Column(
        children: [
          Expanded(
            child: ListView.separated(
              padding: const EdgeInsets.fromLTRB(14, 14, 14, 6),
              itemCount: cart.items.length,
              separatorBuilder: (_, __) => const SizedBox(height: 10),
              itemBuilder: (context, index) {
                final item = cart.items[index];
                final product = productsById[item.productId];
                final unitPrice = effectivePrices[item.id] ?? 0.0;
                final isFreebiePrice =
                    product != null && product.isFreebie && unitPrice == product.freebiePrice;
                // Incrementing any freebie line once the shared cap is used
                // up won't get the freebie price for the new unit (server
                // caps it) — keep the button disabled there rather than let
                // the customer silently lose it.
                final atMaxFreebieQuantity = product != null &&
                    product.isFreebie &&
                    freebieUnitsInCart >= maxFreebieQuantityPerOrder;

                return _CartItemRow(
                  item: item,
                  product: product,
                  unitPrice: unitPrice,
                  isFreebiePrice: isFreebiePrice,
                  incrementDisabled: atMaxFreebieQuantity,
                  onIncrement: () => onUpdateQuantity(
                      itemId: item.id, quantity: item.quantity + 1),
                  onDecrement: () => onUpdateQuantity(
                      itemId: item.id, quantity: item.quantity - 1),
                  onRemove: () => onRemoveItem(item.id),
                );
              },
            ),
          ),
          _CartSummary(
            subtotal: subtotal,
            delivery: delivery,
            total: total,
            isServiceable: isServiceable,
            belowMinimum: belowMinimum,
            minOrderValue: minOrderValue,
            canCheckout: canCheckout,
            onCheckout: onCheckout,
          ),
        ],
      ),
    );
  }

  Widget _buildEmptyState(BuildContext context) {
    return ListView(
      children: [
        SizedBox(height: MediaQuery.of(context).size.height * 0.14),
        Center(
          child: Container(
            width: 96,
            height: 96,
            decoration: BoxDecoration(
              color: AppColors.primary.withValues(alpha: 0.1),
              shape: BoxShape.circle,
            ),
            child: Icon(Icons.shopping_bag_outlined,
                size: 44, color: AppColors.primary),
          ),
        ),
        const SizedBox(height: 20),
        const Text(
          'Your cart is empty',
          textAlign: TextAlign.center,
          style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: AppColors.ink),
        ),
        const SizedBox(height: 8),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 32),
          child: Text(
            'Add essentials from the catalog to begin your order.',
            textAlign: TextAlign.center,
            style: TextStyle(color: Colors.grey.shade600),
          ),
        ),
        if (onBrowseProducts != null) ...[
          const SizedBox(height: 20),
          Center(
            child: ElevatedButton(
              onPressed: onBrowseProducts,
              style: ElevatedButton.styleFrom(
                padding: const EdgeInsets.symmetric(horizontal: 28, vertical: 14),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
              ),
              child: const Text('Browse products'),
            ),
          ),
        ],
      ],
    );
  }
}

class _CartItemRow extends StatelessWidget {
  const _CartItemRow({
    required this.item,
    required this.product,
    required this.unitPrice,
    required this.isFreebiePrice,
    required this.incrementDisabled,
    required this.onIncrement,
    required this.onDecrement,
    required this.onRemove,
  });

  final CartItem item;
  final Product? product;
  final double unitPrice;
  final bool isFreebiePrice;
  final bool incrementDisabled;
  final VoidCallback onIncrement;
  final VoidCallback onDecrement;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    final title = product?.displayName ?? item.productId;
    final imageUrl = product?.primaryImageUrl ?? '';
    final lineTotal = unitPrice * item.quantity;

    return Container(
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: Colors.grey.shade200),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(10),
            child: Container(
              width: 60,
              height: 60,
              color: Theme.of(context).colorScheme.surfaceContainerHighest,
              child: imageUrl.isEmpty
                  ? const Icon(Icons.image_outlined, size: 22)
                  : CachedNetworkImage(
                      imageUrl: imageUrl,
                      fit: BoxFit.contain,
                      placeholder: (_, __) => const ShimmerImagePlaceholder(),
                      errorWidget: (_, __, ___) =>
                          const Icon(Icons.image_outlined, size: 22),
                    ),
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Text(
                        title,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700),
                      ),
                    ),
                    SizedBox(
                      width: 28,
                      height: 28,
                      child: IconButton(
                        padding: EdgeInsets.zero,
                        constraints: const BoxConstraints(),
                        onPressed: onRemove,
                        icon: Icon(Icons.delete_outline,
                            size: 18, color: Colors.grey.shade500),
                      ),
                    ),
                  ],
                ),
                if (isFreebiePrice) ...[
                  const SizedBox(height: 4),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                    decoration: BoxDecoration(
                      color: AppColors.discountBadgeBackground,
                      borderRadius: BorderRadius.circular(4),
                    ),
                    child: const Text(
                      'FREEBIE',
                      style: TextStyle(
                        color: AppColors.discountBadgeText,
                        fontWeight: FontWeight.w700,
                        fontSize: 9,
                      ),
                    ),
                  ),
                ],
                const SizedBox(height: 8),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          isFreebiePrice
                              ? '₹${unitPrice.toStringAsFixed(0)} freebie price'
                              : '₹${unitPrice.toStringAsFixed(0)} each',
                          style: TextStyle(
                            fontSize: 11,
                            color: isFreebiePrice
                                ? AppColors.discountBadgeBackground
                                : Colors.grey.shade600,
                            fontWeight: isFreebiePrice ? FontWeight.w700 : null,
                          ),
                        ),
                        Text(
                          '₹${lineTotal.toStringAsFixed(0)}',
                          style: const TextStyle(
                              fontSize: 15, fontWeight: FontWeight.w800, color: AppColors.ink),
                        ),
                      ],
                    ),
                    _QuantityStepper(
                      quantity: item.quantity,
                      incrementDisabled: incrementDisabled,
                      onIncrement: onIncrement,
                      onDecrement: onDecrement,
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _QuantityStepper extends StatelessWidget {
  const _QuantityStepper({
    required this.quantity,
    required this.incrementDisabled,
    required this.onIncrement,
    required this.onDecrement,
  });

  final int quantity;
  final bool incrementDisabled;
  final VoidCallback onIncrement;
  final VoidCallback onDecrement;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(8),
        border: Border.all(color: AppColors.primary),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          _stepperButton(icon: Icons.remove, onPressed: onDecrement),
          SizedBox(
            width: 28,
            child: Text(
              '$quantity',
              textAlign: TextAlign.center,
              style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
            ),
          ),
          _stepperButton(
            icon: Icons.add,
            onPressed: incrementDisabled ? null : onIncrement,
          ),
        ],
      ),
    );
  }

  Widget _stepperButton({required IconData icon, required VoidCallback? onPressed}) {
    return SizedBox(
      width: 26,
      height: 26,
      child: IconButton(
        padding: EdgeInsets.zero,
        constraints: const BoxConstraints(),
        onPressed: onPressed,
        icon: Icon(icon, size: 15, color: onPressed == null ? Colors.grey : AppColors.primary),
      ),
    );
  }
}

class _CartSummary extends StatelessWidget {
  const _CartSummary({
    required this.subtotal,
    required this.delivery,
    required this.total,
    required this.isServiceable,
    required this.belowMinimum,
    required this.minOrderValue,
    required this.canCheckout,
    required this.onCheckout,
  });

  final double subtotal;
  final double delivery;
  final double total;
  final bool isServiceable;
  final bool belowMinimum;
  final double minOrderValue;
  final bool canCheckout;
  final Future<void> Function() onCheckout;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.fromLTRB(18, 16, 18, 18),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(20)),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.06),
            blurRadius: 12,
            offset: const Offset(0, -4),
          ),
        ],
      ),
      child: Column(
        children: [
          _summaryRow('Subtotal', subtotal),
          const SizedBox(height: 6),
          _summaryRow('Delivery', delivery, isFree: delivery == 0),
          const Divider(height: 18),
          _summaryRow('To pay', total, emphasize: true),
          if (!isServiceable) ...[
            const SizedBox(height: 10),
            Text(
              'Delivery is not available at the selected pincode.',
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.error),
            ),
          ] else if (belowMinimum) ...[
            const SizedBox(height: 10),
            Text(
              'Minimum order value is ₹${minOrderValue.toStringAsFixed(0)}. Add ₹${(minOrderValue - subtotal).toStringAsFixed(0)} more to checkout.',
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.error),
            ),
          ],
          const SizedBox(height: 14),
          SizedBox(
            width: double.infinity,
            height: 48,
            child: ElevatedButton(
              onPressed: canCheckout ? () => onCheckout() : null,
              style: ElevatedButton.styleFrom(
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
              ),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  const Text('Checkout', style: TextStyle(fontWeight: FontWeight.w700)),
                  const SizedBox(width: 10),
                  Text('₹${total.toStringAsFixed(0)}',
                      style: const TextStyle(fontWeight: FontWeight.w700)),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _summaryRow(String label, double amount, {bool isFree = false, bool emphasize = false}) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        Text(
          label,
          style: TextStyle(
            fontWeight: emphasize ? FontWeight.w700 : FontWeight.w500,
            fontSize: emphasize ? 15 : 13,
            color: emphasize ? AppColors.ink : Colors.grey.shade700,
          ),
        ),
        isFree
            ? const Text('FREE',
                style: TextStyle(color: AppColors.discountBadgeBackground, fontWeight: FontWeight.w700))
            : Text(
                '₹${amount.toStringAsFixed(0)}',
                style: TextStyle(
                  fontWeight: emphasize ? FontWeight.w800 : FontWeight.w700,
                  fontSize: emphasize ? 16 : 13,
                  color: emphasize ? AppColors.ink : null,
                ),
              ),
      ],
    );
  }
}
