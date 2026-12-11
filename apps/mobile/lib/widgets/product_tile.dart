import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';

import '../models/product.dart';
import '../theme/app_colors.dart';
import 'image_placeholder.dart';

class ProductImageCarousel extends StatefulWidget {
  const ProductImageCarousel({
    super.key,
    required this.imageUrls,
    this.borderRadius = 10,
  });

  final List<String> imageUrls;
  final double borderRadius;

  @override
  State<ProductImageCarousel> createState() => _ProductImageCarouselState();
}

class _ProductImageCarouselState extends State<ProductImageCarousel> {
  int _page = 0;

  @override
  Widget build(BuildContext context) {
    final hasImages = widget.imageUrls.isNotEmpty;
    return ClipRRect(
      borderRadius: BorderRadius.circular(widget.borderRadius),
      // A square 1:1 box, matching the backend's product images, so the
      // full image always fits without cropping the top/bottom or sides.
      child: AspectRatio(
        aspectRatio: 1,
        child: Container(
          color: Theme.of(context).colorScheme.surfaceContainerHighest,
          child: Stack(
            children: [
              Positioned.fill(
                child: hasImages
                    ? PageView.builder(
                        itemCount: widget.imageUrls.length,
                        onPageChanged: (index) => setState(() => _page = index),
                        itemBuilder: (_, index) {
                          return CachedNetworkImage(
                            imageUrl: widget.imageUrls[index],
                            fit: BoxFit.contain,
                            placeholder: (_, __) => const ShimmerImagePlaceholder(),
                            errorWidget: (_, __, ___) => const Center(
                              child: Icon(Icons.image_not_supported_outlined,
                                  size: 34),
                            ),
                          );
                        },
                      )
                    : const Center(child: Icon(Icons.image_outlined, size: 34)),
              ),
            if (widget.imageUrls.length > 1)
              Positioned(
                left: 0,
                right: 0,
                bottom: 6,
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: List.generate(
                    widget.imageUrls.length,
                    (index) => Container(
                      margin: const EdgeInsets.symmetric(horizontal: 2),
                      width: _page == index ? 8 : 5,
                      height: 5,
                      decoration: BoxDecoration(
                        borderRadius: BorderRadius.circular(20),
                        color: _page == index ? Colors.white : Colors.white70,
                      ),
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
      ),
    );
  }
}

class ProductTile extends StatelessWidget {
  const ProductTile({
    super.key,
    required this.product,
    required this.onTap,
    required this.onAddToCart,
    this.isServiceable = true,
  });

  final Product product;
  final VoidCallback onTap;
  final VoidCallback onAddToCart;
  final bool isServiceable;

  /// Pack-size variants ("Aata 10kg") carry this in variantLabel; a
  /// standalone product only has the billing `unit` (PCS/KG/GM/...), which
  /// isn't a real quantity like "100g" — there's no such field for those
  /// yet, so this falls back to whatever's there rather than inventing one.
  String get _quantityLabel =>
      product.variantLabel.isNotEmpty ? product.variantLabel : product.unit;

  // Always sits above the image now (never overlapping it) — small and
  // compact so it doesn't eat into the tile's tight vertical budget.
  Widget _buildDiscountBadge() {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1.5),
      decoration: BoxDecoration(
        color: AppColors.discountBadgeBackground,
        borderRadius: BorderRadius.circular(4),
      ),
      child: Text(
        '${product.discountPercent}% OFF',
        style: const TextStyle(
          color: AppColors.discountBadgeText,
          fontWeight: FontWeight.w700,
          fontSize: 9,
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final hasDiscount = product.discountPercent > 0;
    final quantityLabel = _quantityLabel;

    return GestureDetector(
      onTap: onTap,
      child: Card(
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(6, 6, 6, 8),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (hasDiscount) ...[
                _buildDiscountBadge(),
                const SizedBox(height: 3),
              ],
              ProductImageCarousel(
                imageUrls: product.imageUrls,
                borderRadius: 10,
              ),
              const SizedBox(height: 5),
              Text(
                product.name,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700),
              ),
              if (quantityLabel.isNotEmpty) ...[
                const SizedBox(height: 1),
                Text(
                  quantityLabel,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(fontSize: 9.5, color: Colors.grey.shade600),
                ),
              ],
              const Spacer(),
              const SizedBox(height: 4),
              Row(
                children: [
                  // mrp, then the discounted price, each shrinking via
                  // Flexible/ellipsis before this Row can overflow — the
                  // tile sits in a 2-column grid, so its width is tight.
                  if (hasDiscount) ...[
                    Flexible(
                      child: Text(
                        '₹${product.originalPrice.toStringAsFixed(0)}',
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          fontSize: 10,
                          color: Colors.grey.shade600,
                          decoration: TextDecoration.lineThrough,
                        ),
                      ),
                    ),
                    const SizedBox(width: 4),
                  ],
                  Flexible(
                    child: Text(
                      '₹${product.currentPrice.toStringAsFixed(0)}',
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                          fontWeight: FontWeight.w800,
                          fontSize: 13,
                          color: AppColors.ink),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 4),
              SizedBox(
                width: double.infinity,
                height: 26,
                child: OutlinedButton(
                  onPressed: isServiceable ? onAddToCart : null,
                  style: OutlinedButton.styleFrom(
                    side: BorderSide(
                      color: isServiceable
                          ? Theme.of(context).colorScheme.primary
                          : Colors.grey,
                    ),
                    shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(8)),
                    padding: EdgeInsets.zero,
                  ),
                  child: Text(
                    isServiceable ? 'ADD' : 'Unavailable',
                    textAlign: TextAlign.center,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      fontWeight: FontWeight.w800,
                      fontSize: 10,
                      color: isServiceable ? null : Colors.grey,
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
