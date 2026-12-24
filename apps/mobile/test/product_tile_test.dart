import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:dailzu_mobile/models/product.dart';
import 'package:dailzu_mobile/widgets/product_tile.dart';

void main() {
  Product buildProduct({required bool hasVariants, required int variantsCount}) {
    return Product(
      id: '1',
      name: 'Aata',
      description: '',
      sku: 'AATA-5',
      price: 300,
      discountedPrice: 300,
      stock: 10,
      reserved: 0,
      category: 'Staples',
      imageUrls: const [],
      hasVariants: hasVariants,
      variantsCount: variantsCount,
    );
  }

  testWidgets('shows a "N sizes" badge when the product has multiple pack sizes',
      (tester) async {
    await tester.pumpWidget(MaterialApp(
      home: Scaffold(
        body: SizedBox(
          width: 180,
          height: 260,
          child: ProductTile(
            product: buildProduct(hasVariants: true, variantsCount: 3),
            onTap: () {},
            onAddToCart: () {},
          ),
        ),
      ),
    ));

    expect(find.text('3 sizes'), findsOneWidget);
  });

  testWidgets('hides the badge for a product with no other pack sizes',
      (tester) async {
    await tester.pumpWidget(MaterialApp(
      home: Scaffold(
        body: SizedBox(
          width: 180,
          height: 260,
          child: ProductTile(
            product: buildProduct(hasVariants: false, variantsCount: 0),
            onTap: () {},
            onAddToCart: () {},
          ),
        ),
      ),
    ));

    expect(find.textContaining('sizes'), findsNothing);
  });
}
