import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:dailzu_mobile/widgets/notice_banner.dart';

void main() {
  testWidgets('renders the admin-configured message with a campaign icon',
      (tester) async {
    await tester.pumpWidget(const MaterialApp(
      home: Scaffold(
        body: NoticeBanner(message: 'Delivery closed on 26th Dec.'),
      ),
    ));

    expect(find.text('Delivery closed on 26th Dec.'), findsOneWidget);
    expect(find.byIcon(Icons.campaign_outlined), findsOneWidget);
  });
}
