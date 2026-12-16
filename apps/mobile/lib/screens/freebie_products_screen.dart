import 'package:flutter/material.dart';

import '../models/product.dart';
import '../widgets/freebie_unlocked_sheet.dart';

/// Full listing of every freebie-eligible product — pushed from the
/// "Freebie unlocked!" sheet's "+N more" row (see FreebieUnlockedSheet),
/// which only previews the first 5 so the sheet itself doesn't turn into
/// one giant scrollable list when dozens of products are eligible at once.
class FreebieProductsScreen extends StatefulWidget {
  const FreebieProductsScreen({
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
  State<FreebieProductsScreen> createState() => _FreebieProductsScreenState();
}

class _FreebieProductsScreenState extends State<FreebieProductsScreen> {
  // Shared across every product listed here — adding ANY of them counts
  // against the same store-wide cap, unlike a per-product limit. Seeded
  // from whatever was already added in the sheet before "+N more" was
  // tapped (see FreebieUnlockedSheet._openAllFreebieProducts).
  late int _addedCount = widget.alreadyInCartCount;

  bool get _atCap => _addedCount >= widget.maxFreebieQuantityPerOrder;

  Future<void> _handleAddToCart(Product product) async {
    await widget.onAddToCart(product);
    if (!mounted) return;
    setState(() => _addedCount++);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Free items')),
      body: ListView.separated(
        padding: const EdgeInsets.symmetric(horizontal: 18),
        itemCount: widget.products.length,
        separatorBuilder: (_, __) => const Divider(height: 1),
        itemBuilder: (context, index) {
          final product = widget.products[index];
          return FreebieProductRow(
            product: product,
            atCap: _atCap,
            onAdd: () => _handleAddToCart(product),
          );
        },
      ),
    );
  }
}
