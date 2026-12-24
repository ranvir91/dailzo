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

  // Mirrors _buildDiscountBadge()'s look, pinned to the opposite corner —
  // tells a shopper there are other pack sizes without opening the product.
  Widget _buildVariantsBadge() {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1.5),
      decoration: BoxDecoration(
        color: Colors.black.withValues(alpha: 0.55),
        borderRadius: BorderRadius.circular(4),
      ),
      child: Text(
        '${product.variantsCount} sizes',
        style: const TextStyle(
          color: Colors.white,
          fontWeight: FontWeight.w700,
          fontSize: 9,
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final hasDiscount = product.discountPercent > 0;
    final hasMultipleVariants = product.hasVariants && product.variantsCount > 1;

    return GestureDetector(
      onTap: onTap,
      child: Card(
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(14),
          side: BorderSide(color: Colors.grey.shade200),
        ),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(8, 8, 8, 10),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              // The discount badge sits pinned over the image's top-left
              // corner (not stacked above it) — see the reference design.
              Stack(
                children: [
                  ProductImageCarousel(
                    imageUrls: product.imageUrls,
                    borderRadius: 10,
                  ),
                  if (hasDiscount)
                    Positioned(top: 4, left: 4, child: _buildDiscountBadge()),
                  if (hasMultipleVariants)
                    Positioned(top: 4, right: 4, child: _buildVariantsBadge()),
                ],
              ),
              const SizedBox(height: 8),
              Text(
                product.name,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                    fontSize: 11.5, fontWeight: FontWeight.w700, color: AppColors.ink),
              ),
              // Pushes the price/Add row to the bottom of the tile — titles
              // vary between 1 and 2 lines, but every tile in a grid row
              // shares the same fixed height, so without this the row would
              // land at a different vertical position per tile.
              const Spacer(),
              const SizedBox(height: 6),
              // Price (current, then struck-through original stacked below
              // it) on the left, "Add" pinned to the right — not a
              // full-width button underneath.
              Row(
                crossAxisAlignment: CrossAxisAlignment.center,
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(
                          '₹${product.currentPrice.toStringAsFixed(0)}',
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                              fontWeight: FontWeight.w800,
                              fontSize: 13,
                              color: AppColors.ink),
                        ),
                        if (hasDiscount)
                          Text(
                            '₹${product.originalPrice.toStringAsFixed(0)}',
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              fontSize: 10,
                              color: Colors.grey.shade500,
                              decoration: TextDecoration.lineThrough,
                            ),
                          ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 6),
                  SizedBox(
                    height: 28,
                    child: ElevatedButton(
                      onPressed: isServiceable ? onAddToCart : null,
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppColors.primary,
                        foregroundColor: AppColors.onPrimary,
                        disabledBackgroundColor: Colors.grey.shade300,
                        disabledForegroundColor: Colors.grey.shade600,
                        elevation: 0,
                        shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(20)),
                        padding: const EdgeInsets.symmetric(horizontal: 14),
                      ),
                      child: Text(
                        isServiceable ? 'Add' : 'Unavailable',
                        textAlign: TextAlign.center,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 11),
                      ),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
