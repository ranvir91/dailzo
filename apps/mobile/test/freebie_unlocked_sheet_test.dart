import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:dailzo_mobile/models/product.dart';
import 'package:dailzo_mobile/widgets/freebie_unlocked_sheet.dart';

Product _product(String id, String name, {double freebiePrice = 1}) => Product(
      id: id,
      name: name,
      description: '',
      sku: '',
      price: 100,
      discountedPrice: 100,
      stock: 5,
      reserved: 0,
      categoryId: '1',
      category: 'Snacks',
      imageUrls: const [],
      isFreebie: true,
      freebiePrice: freebiePrice,
    );

void main() {
  testWidgets('shows the expected message naming the eligible products',
      (tester) async {
    final abc = _product('1', 'abc');
    final def = _product('2', 'def');

    await tester.pumpWidget(MaterialApp(
      home: Builder(
        builder: (context) => Scaffold(
          body: Center(
            child: ElevatedButton(
              onPressed: () => showFreebieUnlockedSheet(
                context,
                products: [abc, def],
                maxFreebieQuantityPerOrder: 1,
                alreadyInCartCount: 0,
                onAddToCart: (_) async {},
              ),
              child: const Text('open'),
            ),
          ),
        ),
      ),
    ));

    await tester.tap(find.text('open'));
    await tester.pumpAndSettle();

    expect(
      find.text('You can add 1 free item to your order — pick from abc or def.'),
      findsOneWidget,
    );
    expect(find.text('abc'), findsOneWidget);
    expect(find.text('def'), findsOneWidget);
    expect(find.text('Add ₹1'), findsNWidgets(2));
  });

  testWidgets('adding one product disables the others once the shared cap is hit',
      (tester) async {
    final abc = _product('1', 'abc');
    final def = _product('2', 'def');
    var added = 0;

    await tester.pumpWidget(MaterialApp(
      home: Builder(
        builder: (context) => Scaffold(
          body: Center(
            child: ElevatedButton(
              onPressed: () => showFreebieUnlockedSheet(
                context,
                products: [abc, def],
                maxFreebieQuantityPerOrder: 1,
                alreadyInCartCount: 0,
                onAddToCart: (_) async => added++,
              ),
              child: const Text('open'),
            ),
          ),
        ),
      ),
    ));

    await tester.tap(find.text('open'));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Add ₹1').first);
    await tester.pumpAndSettle();

    expect(added, 1);
    // Both rows now show "Added" — the cap is shared across the whole list.
    expect(find.text('Added'), findsNWidgets(2));
    expect(find.text('Add ₹1'), findsNothing);
  });

  testWidgets('a product already in the cart counts toward the shared cap on open',
      (tester) async {
    final abc = _product('1', 'abc');

    await tester.pumpWidget(MaterialApp(
      home: Builder(
        builder: (context) => Scaffold(
          body: Center(
            child: ElevatedButton(
              onPressed: () => showFreebieUnlockedSheet(
                context,
                products: [abc],
                maxFreebieQuantityPerOrder: 1,
                alreadyInCartCount: 1,
                onAddToCart: (_) async {},
              ),
              child: const Text('open'),
            ),
          ),
        ),
      ),
    ));

    await tester.tap(find.text('open'));
    await tester.pumpAndSettle();

    expect(find.text('Added'), findsOneWidget);
  });

  testWidgets(
      'the summary line names only the first few products once there are many eligible',
      (tester) async {
    final products = List.generate(10, (i) => _product('$i', 'Product $i'));

    await tester.pumpWidget(MaterialApp(
      home: Builder(
        builder: (context) => Scaffold(
          body: Center(
            child: ElevatedButton(
              onPressed: () => showFreebieUnlockedSheet(
                context,
                products: products,
                maxFreebieQuantityPerOrder: 1,
                alreadyInCartCount: 0,
                onAddToCart: (_) async {},
              ),
              child: const Text('open'),
            ),
          ),
        ),
      ),
    ));

    await tester.tap(find.text('open'));
    await tester.pumpAndSettle();

    // Only the first 3 are named in the summary — the other 7 still get
    // their own row in the scrollable list below, just not spelled out here.
    expect(
      find.text(
          'You can add 1 free item to your order — pick from Product 0, Product 1, Product 2 and 7 more.'),
      findsOneWidget,
    );
  });

  testWidgets(
      'previews only 5 products and opens the full list from "+N more"',
      (tester) async {
    // The sheet's preview list is height-capped to 40% of the screen (see
    // FreebieUnlockedSheet) — the default 600px test viewport isn't tall
    // enough to fit all 5 rows without scrolling.
    tester.view.physicalSize = const Size(800, 2000);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    final products = List.generate(8, (i) => _product('$i', 'Product $i'));

    await tester.pumpWidget(MaterialApp(
      home: Builder(
        builder: (context) => Scaffold(
          body: Center(
            child: ElevatedButton(
              onPressed: () => showFreebieUnlockedSheet(
                context,
                products: products,
                maxFreebieQuantityPerOrder: 1,
                alreadyInCartCount: 0,
                onAddToCart: (_) async {},
              ),
              child: const Text('open'),
            ),
          ),
        ),
      ),
    ));

    await tester.tap(find.text('open'));
    await tester.pumpAndSettle();

    expect(find.text('Product 0'), findsOneWidget);
    expect(find.text('Product 4'), findsOneWidget);
    expect(find.text('Product 5'), findsNothing);
    expect(find.text('+3 more'), findsOneWidget);

    await tester.tap(find.text('+3 more'));
    await tester.pumpAndSettle();

    expect(find.text('Free items'), findsOneWidget);
    for (var i = 0; i < 8; i++) {
      expect(find.text('Product $i'), findsOneWidget);
    }
  });
}
