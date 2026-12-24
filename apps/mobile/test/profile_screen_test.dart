import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:dailzu_mobile/models/user_profile.dart';
import 'package:dailzu_mobile/screens/profile_screen.dart';

void main() {
  final profile = UserProfile(
    id: '1',
    name: 'Jane',
    phone: '9818663272',
    email: '',
    role: 'CUSTOMER',
    gender: 'FEMALE',
  );

  testWidgets('the mobile number field is disabled; email is editable',
      (tester) async {
    await tester.pumpWidget(MaterialApp(
      home: ProfileScreen(
        profile: profile,
        addresses: const [],
        onReload: () async {},
        onSaveProfile: ({
          required name,
          required phone,
          required gender,
          email,
        }) async =>
            profile,
        onAddAddress: (
                {required label,
                required line1,
                required city,
                required pincode,
                required isDefault,
                latitude,
                longitude,
                mapsLink}) async =>
            throw UnimplementedError(),
        onUpdateAddress: (
                {required id,
                required label,
                required line1,
                required city,
                required pincode,
                required isDefault,
                latitude,
                longitude,
                mapsLink}) async =>
            throw UnimplementedError(),
        onDeleteAddress: (_) async {},
        onLogout: () async {},
      ),
    ));

    final mobileField = tester.widget<TextField>(find.ancestor(
      of: find.text('Mobile'),
      matching: find.byType(TextField),
    ));
    expect(mobileField.enabled, isFalse);

    final emailField = tester.widget<TextField>(find.ancestor(
      of: find.text('Email'),
      matching: find.byType(TextField),
    ));
    expect(emailField.enabled, isNot(false));
  });

  testWidgets('saving sends the typed email, or null when left blank',
      (tester) async {
    String? savedEmail = 'not-called';

    await tester.pumpWidget(MaterialApp(
      home: ProfileScreen(
        profile: profile,
        addresses: const [],
        onReload: () async {},
        onSaveProfile: ({
          required name,
          required phone,
          required gender,
          email,
        }) async {
          savedEmail = email;
          return profile;
        },
        onAddAddress: (
                {required label,
                required line1,
                required city,
                required pincode,
                required isDefault,
                latitude,
                longitude,
                mapsLink}) async =>
            throw UnimplementedError(),
        onUpdateAddress: (
                {required id,
                required label,
                required line1,
                required city,
                required pincode,
                required isDefault,
                latitude,
                longitude,
                mapsLink}) async =>
            throw UnimplementedError(),
        onDeleteAddress: (_) async {},
        onLogout: () async {},
      ),
    ));

    await tester.tap(find.text('Save profile'));
    await tester.pumpAndSettle();
    expect(savedEmail, isNull);

    await tester.enterText(find.ancestor(
      of: find.text('Email'),
      matching: find.byType(TextField),
    ), 'jane@example.com');
    await tester.tap(find.text('Save profile'));
    await tester.pumpAndSettle();
    expect(savedEmail, 'jane@example.com');
  });
}
