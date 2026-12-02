import 'product.dart';

/// How the catalog grid (home screen, tagged-products screen) orders
/// products — purely a client-side re-ordering of whatever `_products`
/// already holds, no extra API call needed.
enum ProductSortOption {
  recommended,
  priceLowToHigh,
  priceHighToLow,
  nameAToZ,
  nameZToA,
  latest,
  discountLowToHigh,
  discountHighToLow,
  bestSeller;

  String get label {
    switch (this) {
      case ProductSortOption.recommended:
        return 'Recommended';
      case ProductSortOption.priceLowToHigh:
        return 'Price: Low to High';
      case ProductSortOption.priceHighToLow:
        return 'Price: High to Low';
      case ProductSortOption.nameAToZ:
        return 'Name: A to Z';
      case ProductSortOption.nameZToA:
        return 'Name: Z to A';
      case ProductSortOption.latest:
        return 'Latest';
      case ProductSortOption.discountLowToHigh:
        return 'Discount: Low to High';
      case ProductSortOption.discountHighToLow:
        return 'Discount: High to Low';
      case ProductSortOption.bestSeller:
        return 'Best Seller';
    }
  }
}

/// Returns a new, re-ordered list — never mutates [products]. The
/// "latest"/"bestSeller" modes aren't a numeric sort: they push whichever
/// products Atlas has tagged (Product.isLatest / isBestSeller) to the
/// front, keeping everything else in its original relative order — a
/// stable partition, not `List.sort` (which Dart doesn't guarantee is
/// stable), so the untagged majority doesn't visibly shuffle around.
List<Product> sortProducts(List<Product> products, ProductSortOption option) {
  switch (option) {
    case ProductSortOption.recommended:
      return products;
    case ProductSortOption.priceLowToHigh:
      return [...products]
        ..sort((a, b) => a.currentPrice.compareTo(b.currentPrice));
    case ProductSortOption.priceHighToLow:
      return [...products]
        ..sort((a, b) => b.currentPrice.compareTo(a.currentPrice));
    case ProductSortOption.nameAToZ:
      return [...products]..sort(
          (a, b) => a.name.toLowerCase().compareTo(b.name.toLowerCase()));
    case ProductSortOption.nameZToA:
      return [...products]..sort(
          (a, b) => b.name.toLowerCase().compareTo(a.name.toLowerCase()));
    case ProductSortOption.latest:
      return _pushFlaggedFirst(products, (p) => p.isLatest);
    case ProductSortOption.discountLowToHigh:
      return [...products]
        ..sort((a, b) => a.discountPercent.compareTo(b.discountPercent));
    case ProductSortOption.discountHighToLow:
      return [...products]
        ..sort((a, b) => b.discountPercent.compareTo(a.discountPercent));
    case ProductSortOption.bestSeller:
      return _pushFlaggedFirst(products, (p) => p.isBestSeller);
  }
}

List<Product> _pushFlaggedFirst(
  List<Product> products,
  bool Function(Product) isFlagged,
) {
  final flagged = products.where(isFlagged).toList();
  final rest = products.where((p) => !isFlagged(p)).toList();
  return [...flagged, ...rest];
}
