import 'package:flutter/material.dart';

import '../models/product.dart';
import '../screens/freebie_products_screen.dart';

/// A single freebie row — name, MRP, and an "Add ₹x" button — shared by the
/// sheet's 5-item preview and FreebieProductsScreen's full list, so both
/// look and behave identically.
class FreebieProductRow extends StatelessWidget {
  const FreebieProductRow({
    super.key,
    required this.product,
    required this.atCap,
    required this.onAdd,
  });

  final Product product;
  final bool atCap;
  final VoidCallback onAdd;

  @override
  Widget build(BuildContext context) {
    return ListTile(
      contentPadding: EdgeInsets.zero,
      title: Text(product.name, maxLines: 2, overflow: TextOverflow.ellipsis),
      subtitle: Text('MRP ₹${product.price.toStringAsFixed(0)}'),
      trailing: SizedBox(
        width: 92,
        height: 36,
        child: ElevatedButton(
          onPressed: atCap ? null : onAdd,
          style: ElevatedButton.styleFrom(
            padding: const EdgeInsets.symmetric(horizontal: 4),
          ),
          // FittedBox so "Add ₹123" never wraps to two lines regardless of
          // how many digits the price has — fixed width, variable content.
          child: FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(
              atCap ? 'Added' : 'Add ₹${product.freebiePrice.toStringAsFixed(0)}',
              maxLines: 1,
            ),
          ),
        ),
      ),
    );
  }
}

/// Shows the "freebie unlocked" bottom sheet — pops up once one or more
/// freebie products' own thresholds are crossed (see HomeScreen's
/// _checkFreebieUnlocks), naming the now-addable products and letting the
/// user add them right from the sheet, up to the shared
/// maxFreebieQuantityPerOrder cap across whichever ones they pick. Only
/// previews the first 5 — "+N more" pushes FreebieProductsScreen for the
/// rest, so the sheet itself never becomes one giant scrollable list.
Future<void> showFreebieUnlockedSheet(
  BuildContext context, {
  required List<Product> products,
  required int maxFreebieQuantityPerOrder,
  required int alreadyInCartCount,
  required Future<void> Function(Product product) onAddToCart,
}) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    shape: const RoundedRectangleBorder(
      borderRadius: BorderRadius.vertical(top: Radius.circular(18)),
    ),
    builder: (_) => FreebieUnlockedSheet(
      products: products,
      maxFreebieQuantityPerOrder: maxFreebieQuantityPerOrder,
      alreadyInCartCount: alreadyInCartCount,
      onAddToCart: onAddToCart,
    ),
  );
}

class FreebieUnlockedSheet extends StatefulWidget {
  const FreebieUnlockedSheet({
    super.key,
    required this.products,
    required this.maxFreebieQuantityPerOrder,
    required this.alreadyInCartCount,
    required this.onAddToCart,
  });

  final List<Product> products;
  final int maxFreebieQuantityPerOrder;
  final int alreadyInCartCount;
  final Future<void> Function(Product product) onAddToCart;

  @override
  State<FreebieUnlockedSheet> createState() => _FreebieUnlockedSheetState();
}

class _FreebieUnlockedSheetState extends State<FreebieUnlockedSheet> {
  static const _previewLimit = 5;

  // Shared across every product listed here — adding ANY of them counts
  // against the same store-wide cap, unlike a per-product limit.
  late int _addedCount = widget.alreadyInCartCount;

  bool get _atCap => _addedCount >= widget.maxFreebieQuantityPerOrder;

  int get _previewCount =>
      widget.products.length < _previewLimit ? widget.products.length : _previewLimit;
  int get _remainingCount => widget.products.length - _previewCount;

  Future<void> _handleAddToCart(Product product) async {
    await widget.onAddToCart(product);
    if (!mounted) return;
    setState(() => _addedCount++);
  }

  // Carries over however many have already been added from this sheet, so
  // the full-screen list's cap state picks up exactly where this left off.
  Future<void> _openAllFreebieProducts() async {
    Navigator.of(context).pop();
    await Navigator.of(context).push(MaterialPageRoute(
      builder: (_) => FreebieProductsScreen(
        products: widget.products,
        maxFreebieQuantityPerOrder: widget.maxFreebieQuantityPerOrder,
        alreadyInCartCount: _addedCount,
        onAddToCart: widget.onAddToCart,
      ),
    ));
  }

  // Every eligible product still gets its own row in the scrollable list
  // below — this summary line only needs to name a few, not run on into one
  // giant sentence when dozens of products are freebie-eligible at once.
  static const _maxNamedInSummary = 3;

  String get _message {
    final remaining = widget.maxFreebieQuantityPerOrder;
    final names = widget.products.map((p) => p.name).toList();
    final itemWord = remaining == 1 ? 'item' : 'items';

    String joined;
    if (names.length <= _maxNamedInSummary) {
      joined = names.length <= 1
          ? (names.isEmpty ? '' : names.first)
          : '${names.sublist(0, names.length - 1).join(', ')} or ${names.last}';
    } else {
      final shown = names.sublist(0, _maxNamedInSummary);
      final remainingCount = names.length - _maxNamedInSummary;
      joined = '${shown.join(', ')} and $remainingCount more';
    }
    return 'You can add $remaining free $itemWord to your order — pick from $joined.';
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(18, 18, 18, 10),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Icon(Icons.card_giftcard, color: Theme.of(context).colorScheme.primary),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    'Freebie unlocked!',
                    style: Theme.of(context)
                        .textTheme
                        .titleMedium
                        ?.copyWith(fontWeight: FontWeight.w700),
                  ),
                ),
                IconButton(
                  icon: const Icon(Icons.close),
                  onPressed: () => Navigator.of(context).pop(),
                ),
              ],
            ),
            const SizedBox(height: 6),
            Text(_message),
            const SizedBox(height: 14),
            ConstrainedBox(
              constraints: BoxConstraints(maxHeight: MediaQuery.of(context).size.height * 0.4),
              child: ListView.separated(
                shrinkWrap: true,
                itemCount: _previewCount + (_remainingCount > 0 ? 1 : 0),
                separatorBuilder: (_, __) => const Divider(height: 1),
                itemBuilder: (context, index) {
                  if (index >= _previewCount) {
                    return ListTile(
                      contentPadding: EdgeInsets.zero,
                      onTap: _openAllFreebieProducts,
                      title: Text(
                        '+$_remainingCount more',
                        style: TextStyle(
                          fontWeight: FontWeight.w700,
                          color: Theme.of(context).colorScheme.primary,
                        ),
                      ),
                      trailing: const Icon(Icons.chevron_right),
                    );
                  }
                  final product = widget.products[index];
                  return FreebieProductRow(
                    product: product,
                    atCap: _atCap,
                    onAdd: () => _handleAddToCart(product),
                  );
                },
              ),
            ),
          ],
        ),
      ),
    );
  }
}
