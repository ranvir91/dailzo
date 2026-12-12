import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:dailzu_mobile/models/order.dart';
import 'package:dailzu_mobile/screens/orders_screen.dart';

void main() {
  testWidgets('shows order number, status, payment method and total', (tester) async {
    final order = Order(
      id: '42',
      status: 'OUT_FOR_DELIVERY',
      total: 601,
      paymentMethod: 'COD',
      items: [
        OrderLineItem(productId: 'p1', productName: 'Milk 1L', quantity: 2),
        OrderLineItem(productId: 'p2', productName: 'Bread', quantity: 1),
      ],
    );

    await tester.pumpWidget(MaterialApp(
      home: Scaffold(
        body: OrdersScreen(
          orders: [order],
          onRefresh: () async {},
          onLoadMore: (_) async => const [],
          onOpenOrder: (_) async {},
        ),
      ),
    ));

    expect(find.text('Order #42'), findsOneWidget);
    expect(find.text('Out For Delivery'), findsOneWidget);
    expect(find.text('COD'), findsOneWidget);
    expect(find.text('₹601'), findsOneWidget);
    expect(find.text('2 items in order'), findsOneWidget);
  });

  testWidgets('tapping an order calls onOpenOrder with its id', (tester) async {
    final order = Order(
      id: '7',
      status: 'PENDING',
      total: 100,
      paymentMethod: 'UPI',
      items: const [],
    );
    String? openedId;

    await tester.pumpWidget(MaterialApp(
      home: Scaffold(
        body: OrdersScreen(
          orders: [order],
          onRefresh: () async {},
          onLoadMore: (_) async => const [],
          onOpenOrder: (id) async => openedId = id,
        ),
      ),
    ));

    await tester.tap(find.text('Order #7'));
    await tester.pump();

    expect(openedId, '7');
  });

  testWidgets('empty state shows a Browse products button that invokes the callback',
      (tester) async {
    var browsed = false;

    await tester.pumpWidget(MaterialApp(
      home: Scaffold(
        body: OrdersScreen(
          orders: const [],
          onRefresh: () async {},
          onLoadMore: (_) async => const [],
          onOpenOrder: (_) async {},
          onBrowseProducts: () => browsed = true,
        ),
      ),
    ));

    expect(find.text('No orders yet'), findsOneWidget);
    await tester.tap(find.text('Browse products'));
    await tester.pump();

    expect(browsed, isTrue);
  });
}
