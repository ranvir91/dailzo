import 'package:dailzo_partner/main.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  testWidgets('App boots to the login screen when signed out',
      (WidgetTester tester) async {
    SharedPreferences.setMockInitialValues({});

    await tester.pumpWidget(const DailzoPartnerApp());
    await tester.pumpAndSettle();

    // Shown twice by design: once in the header, once in the footer.
    expect(find.text('Dailzu Delivery Partner'), findsNWidgets(2));
  });
}
