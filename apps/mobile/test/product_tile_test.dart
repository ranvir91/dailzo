import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:dailzu_mobile/models/product.dart';
import 'package:dailzu_mobile/widgets/product_tile.dart';

void main() {
  Product buildProduct() {
    return Product(
      id: '1',
      name: 'Aata 5kg',
      description: '',
      sku: 'AATA-5',
      price: 300,
      discountedPrice: 300,
      stock: 10,
      reserved: 0,
      category: 'Staples',
      imageUrls: const [],
    );
  }

  testWidgets('shows the product name and price', (tester) async {
    await tester.pumpWidget(MaterialApp(
      home: Scaffold(
        body: SizedBox(
          width: 180,
          height: 260,
          child: ProductTile(
            product: buildProduct(),
            onTap: () {},
            onAddToCart: () {},
          ),
        ),
      ),
    ));

    expect(find.text('Aata 5kg'), findsOneWidget);
    expect(find.text('₹300'), findsOneWidget);
  });

  testWidgets('tapping the Add button calls onAddToCart, not onTap',
      (tester) async {
    var tileTapped = false;
    var addedToCart = false;

    await tester.pumpWidget(MaterialApp(
      home: Scaffold(
        body: SizedBox(
          width: 180,
          height: 260,
          child: ProductTile(
            product: buildProduct(),
            onTap: () => tileTapped = true,
            onAddToCart: () => addedToCart = true,
          ),
        ),
      ),
    ));

    await tester.tap(find.text('Add'));
    await tester.pump();

    expect(addedToCart, isTrue);
    expect(tileTapped, isFalse);
  });

  testWidgets('tapping elsewhere on the tile calls onTap', (tester) async {
    var tileTapped = false;

    await tester.pumpWidget(MaterialApp(
      home: Scaffold(
        body: SizedBox(
          width: 180,
          height: 260,
          child: ProductTile(
            product: buildProduct(),
            onTap: () => tileTapped = true,
            onAddToCart: () {},
          ),
        ),
      ),
    ));

    await tester.tap(find.text('Aata 5kg'));
    await tester.pump();

    expect(tileTapped, isTrue);
  });
}
