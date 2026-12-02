import 'package:dailzo_mobile/models/product.dart';
import 'package:dailzo_mobile/models/sort_option.dart';
import 'package:flutter_test/flutter_test.dart';

Product _product({
  required String id,
  required String name,
  double price = 100,
  double discountedPrice = 100,
  bool isBestSeller = false,
  bool isLatest = false,
}) {
  return Product(
    id: id,
    name: name,
    description: '',
    sku: '',
    price: price,
    discountedPrice: discountedPrice,
    stock: 10,
    reserved: 0,
    categoryId: '1',
    category: 'Groceries',
    imageUrls: const [],
    isBestSeller: isBestSeller,
    isLatest: isLatest,
  );
}

void main() {
  group('sortProducts', () {
    final products = [
      _product(id: '1', name: 'Banana', price: 50, discountedPrice: 40),
      _product(id: '2', name: 'Apple', price: 200, discountedPrice: 200),
      _product(
          id: '3',
          name: 'Carrot',
          price: 100,
          discountedPrice: 100,
          isBestSeller: true),
      _product(id: '4', name: 'Dates', price: 300, discountedPrice: 150),
      _product(id: '5', name: 'Eggs', price: 60, discountedPrice: 60, isLatest: true),
    ];

    test('recommended leaves the original order untouched', () {
      final sorted = sortProducts(products, ProductSortOption.recommended);
      expect(sorted.map((p) => p.id), ['1', '2', '3', '4', '5']);
    });

    test('priceLowToHigh sorts by currentPrice ascending', () {
      final sorted = sortProducts(products, ProductSortOption.priceLowToHigh);
      // currentPrice: 1=40, 5=60, 3=100, 4=150, 2=200
      expect(sorted.map((p) => p.id), ['1', '5', '3', '4', '2']);
    });

    test('priceHighToLow sorts by currentPrice descending', () {
      final sorted = sortProducts(products, ProductSortOption.priceHighToLow);
      expect(sorted.map((p) => p.id), ['2', '4', '3', '5', '1']);
    });

    test('nameAToZ sorts alphabetically, case-insensitively', () {
      final sorted = sortProducts(products, ProductSortOption.nameAToZ);
      expect(sorted.map((p) => p.name),
          ['Apple', 'Banana', 'Carrot', 'Dates', 'Eggs']);
    });

    test('nameZToA sorts reverse-alphabetically, case-insensitively', () {
      final sorted = sortProducts(products, ProductSortOption.nameZToA);
      expect(sorted.map((p) => p.name),
          ['Eggs', 'Dates', 'Carrot', 'Banana', 'Apple']);
    });

    test('discountHighToLow sorts by discount percent descending', () {
      final sorted = sortProducts(products, ProductSortOption.discountHighToLow);
      // Dates: 300->150 = 50% off, Banana: 50->40 = 20% off, rest 0%.
      expect(sorted.first.id, '4');
      expect(sorted[1].id, '1');
    });

    test('discountLowToHigh sorts by discount percent ascending', () {
      final sorted = sortProducts(products, ProductSortOption.discountLowToHigh);
      // Dates (50% off) must end up last; Banana (20% off) second-to-last.
      expect(sorted.last.id, '4');
      expect(sorted[sorted.length - 2].id, '1');
    });

    test('bestSeller pushes tagged products first without reordering the rest', () {
      final sorted = sortProducts(products, ProductSortOption.bestSeller);
      expect(sorted.first.id, '3');
      expect(sorted.skip(1).map((p) => p.id), ['1', '2', '4', '5']);
    });

    test('latest pushes tagged products first without reordering the rest', () {
      final sorted = sortProducts(products, ProductSortOption.latest);
      expect(sorted.first.id, '5');
      expect(sorted.skip(1).map((p) => p.id), ['1', '2', '3', '4']);
    });

    test('does not mutate the original list', () {
      final original = [...products];
      sortProducts(products, ProductSortOption.priceHighToLow);
      expect(products.map((p) => p.id), original.map((p) => p.id));
    });
  });
}
