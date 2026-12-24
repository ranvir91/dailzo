import 'package:flutter/material.dart';

import '../models/product.dart';
import '../theme/app_colors.dart';
import '../widgets/product_tile.dart';

class ProductDetailScreen extends StatefulWidget {
  const ProductDetailScreen({
    super.key,
    required this.product,
    required this.onFetchSimilarProducts,
    required this.onAddToCart,
    required this.onOpenProduct,
    required this.onGoToCart,
    required this.cartItemCount,
    this.isServiceable = true,
  });

  final Product product;
  // Fetches other products in the same category, resolved server-side from
  // this product's own id (see ProductController::similar()) — the product
  // no longer carries its own categoryId in the API response.
  final Future<List<Product>> Function(String productId) onFetchSimilarProducts;
  final Future<void> Function(Product product) onAddToCart;
  final Future<void> Function(Product product) onOpenProduct;
  final Future<void> Function() onGoToCart;
  final int cartItemCount;
  final bool isServiceable;

  @override
  State<ProductDetailScreen> createState() => _ProductDetailScreenState();
}

class _ProductDetailScreenState extends State<ProductDetailScreen> {
  late int _cartItemCount;
  late Product _selected;
  late List<Product> _packSizes;
  List<Product> _similarProducts = const [];

  @override
  void initState() {
    super.initState();
    _cartItemCount = widget.cartItemCount;
    _selected = widget.product;
    // The product the app fetched directly embeds its own pack-size
    // siblings in `variants` (see ProductController::show()); a variant
    // itself has an empty `variants` list, so this only ever runs once.
    _packSizes = [widget.product, ...widget.product.variants];
    _loadSimilarProducts();
  }

  Future<void> _loadSimilarProducts() async {
    final fetched = await widget.onFetchSimilarProducts(widget.product.id);
    if (!mounted) return;
    setState(() {
      _similarProducts = fetched
          .where((item) => !_packSizes.any((size) => size.id == item.id))
          .take(6)
          .toList();
    });
  }

  String _packSizeLabel(Product product) {
    if (product.variantLabel.isNotEmpty) return product.variantLabel;
    if (product.unit.isNotEmpty) return product.unit;
    return 'Standard';
  }

  String _formatDate(DateTime date) {
    final day = date.day.toString().padLeft(2, '0');
    final month = date.month.toString().padLeft(2, '0');
    return '$day/$month/${date.year}';
  }

  Future<void> _handleAddToCart(Product product) async {
    await widget.onAddToCart(product);
    if (!mounted) return;
    setState(() {
      _cartItemCount += 1;
    });
  }

  @override
  Widget build(BuildContext context) {
    final canGoToCart = _cartItemCount > 0;

    return Scaffold(
      appBar: AppBar(title: Text(_selected.name)),
      body: ListView(
        padding: const EdgeInsets.all(14),
        children: [
          ProductImageCarousel(
            imageUrls: _selected.imageUrls,
            borderRadius: 14,
          ),
          const SizedBox(height: 12),
          Text(
            _selected.name,
            style: Theme.of(context)
                .textTheme
                .titleLarge
                ?.copyWith(fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: 6),
          Row(
            children: [
              const Icon(Icons.star, size: 18, color: AppColors.rating),
              const SizedBox(width: 4),
              const Text('4.5', style: TextStyle(fontWeight: FontWeight.w700)),
              const SizedBox(width: 12),
              Text(_selected.category,
                  style: TextStyle(color: Colors.grey.shade700)),
            ],
          ),
          if (_packSizes.length > 1) ...[
            const SizedBox(height: 12),
            Text(
              'Pack size',
              style: Theme.of(context)
                  .textTheme
                  .labelLarge
                  ?.copyWith(fontWeight: FontWeight.w700),
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: _packSizes.map((size) {
                final isSelected = size.id == _selected.id;
                return ChoiceChip(
                  label: Text(_packSizeLabel(size)),
                  selected: isSelected,
                  onSelected: (_) => setState(() => _selected = size),
                );
              }).toList(),
            ),
          ],
          const SizedBox(height: 10),
          Row(
            children: [
              Text(
                '₹${_selected.currentPrice.toStringAsFixed(0)}',
                style: const TextStyle(
                    fontSize: 24,
                    fontWeight: FontWeight.w800,
                    color: AppColors.ink),
              ),
              if (_selected.discountPercent > 0) ...[
                const SizedBox(width: 10),
                Text(
                  'MRP ₹${_selected.originalPrice.toStringAsFixed(0)}',
                  style: TextStyle(
                    color: Colors.grey.shade700,
                    decoration: TextDecoration.lineThrough,
                    fontSize: 16,
                  ),
                ),
                const SizedBox(width: 10),
                Container(
                  padding:
                      const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                  decoration: BoxDecoration(
                    color: AppColors.discountBadgeBackground,
                    borderRadius: BorderRadius.circular(6),
                  ),
                  child: Text(
                    '${_selected.discountPercent}% OFF',
                    style: const TextStyle(
                        color: AppColors.discountBadgeText,
                        fontWeight: FontWeight.w700,
                        fontSize: 11),
                  ),
                ),
              ],
            ],
          ),
          if (_selected.unit.isNotEmpty) ...[
            const SizedBox(height: 4),
            Text(_selected.unit,
                style: TextStyle(color: Colors.grey.shade700, fontSize: 13)),
          ],
          if (_selected.warningMessage.isNotEmpty) ...[
            const SizedBox(height: 12),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(
                color: Colors.red.shade50,
                borderRadius: BorderRadius.circular(8),
                border: Border.all(color: Colors.red.shade200),
              ),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Icon(Icons.warning_amber_rounded,
                      color: Colors.red.shade700, size: 20),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      _selected.warningMessage,
                      style: TextStyle(
                        color: Colors.red.shade800,
                        fontWeight: FontWeight.w600,
                        fontSize: 13,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ],
          const SizedBox(height: 10),
          Text(_selected.description.isNotEmpty
              ? _selected.description
              : 'Everyday essentials, delivered on demand.'),
          const SizedBox(height: 10),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (_selected.itemCode.isNotEmpty)
                    Text('Item code: ${_selected.itemCode}'),
                  if (_selected.brand.isNotEmpty)
                    Text('Brand: ${_selected.brand}'),
                  if (_selected.hsnSacCode.isNotEmpty)
                    Text('HSN/SAC: ${_selected.hsnSacCode}'),
                  Text('Category: ${_selected.category}'),
                  if (_selected.countryOfOrigin.isNotEmpty)
                    Text('Country of origin: ${_selected.countryOfOrigin}'),
                  if (_selected.mfgDate != null)
                    Text('Mfg date: ${_formatDate(_selected.mfgDate!)}'),
                  if (_selected.expiryDate != null)
                    Text('Expiry date: ${_formatDate(_selected.expiryDate!)}'),
                ],
              ),
            ),
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: SizedBox(
                  height: 44,
                  child: ElevatedButton(
                    onPressed: widget.isServiceable
                        ? () async {
                            await _handleAddToCart(_selected);
                            if (!context.mounted) return;
                            ScaffoldMessenger.of(context).showSnackBar(
                              SnackBar(
                                content:
                                    Text('${_selected.name} added to cart'),
                                backgroundColor:
                                    Theme.of(context).colorScheme.primary,
                              ),
                            );
                          }
                        : null,
                    child: Text(
                        widget.isServiceable ? 'Add to cart' : 'Not serviceable'),
                  ),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: SizedBox(
                  height: 44,
                  child: OutlinedButton(
                    onPressed:
                        canGoToCart ? () async => widget.onGoToCart() : null,
                    child: const Text('Go to cart'),
                  ),
                ),
              ),
            ],
          ),
          if (_similarProducts.isNotEmpty) ...[
            const SizedBox(height: 16),
            Text(
              'Similar products',
              style: Theme.of(context)
                  .textTheme
                  .titleMedium
                  ?.copyWith(fontWeight: FontWeight.w700),
            ),
            const SizedBox(height: 10),
            GridView.builder(
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              itemCount: _similarProducts.length,
              gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                crossAxisCount: 2,
                mainAxisSpacing: 10,
                crossAxisSpacing: 10,
                // Tall enough for a 2-line product name — see the same
                // note on the home page's grid.
                childAspectRatio: 0.60,
              ),
              itemBuilder: (_, index) {
                final similar = _similarProducts[index];
                return ProductTile(
                  product: similar,
                  onTap: () async => widget.onOpenProduct(similar),
                  onAddToCart: () async => _handleAddToCart(similar),
                  isServiceable: widget.isServiceable,
                );
              },
            ),
          ],
        ],
      ),
    );
  }
}
