import 'package:dailzu_mobile/models/coupon.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('Coupon.isExhaustedByUser', () {
    test('false when perUserLimit is null (unlimited)', () {
      final coupon = Coupon.fromJson({
        'code': 'FLAT100',
        'discount': '100',
        'type': 'FIXED',
        'usedByUser': 5,
      });

      expect(coupon.isExhaustedByUser, isFalse);
    });

    test('false while usedByUser is below perUserLimit', () {
      final coupon = Coupon.fromJson({
        'code': 'FLAT100',
        'discount': '100',
        'type': 'FIXED',
        'perUserLimit': 2,
        'usedByUser': 1,
      });

      expect(coupon.isExhaustedByUser, isFalse);
    });

    test('true once usedByUser reaches perUserLimit', () {
      final coupon = Coupon.fromJson({
        'code': 'FLAT100',
        'discount': '100',
        'type': 'FIXED',
        'perUserLimit': 2,
        'usedByUser': 2,
      });

      expect(coupon.isExhaustedByUser, isTrue);
    });

    test('defaults usedByUser to 0 for a guest response', () {
      final coupon = Coupon.fromJson({
        'code': 'FLAT100',
        'discount': '100',
        'type': 'FIXED',
        'perUserLimit': 2,
      });

      expect(coupon.usedByUser, 0);
      expect(coupon.isExhaustedByUser, isFalse);
    });
  });

  test('isActive defaults to true when the server omits the field', () {
    final coupon = Coupon.fromJson({
      'code': 'FLAT100',
      'discount': '100',
      'type': 'FIXED',
    });

    expect(coupon.isActive, isTrue);
  });

  test('isActive is false when the server explicitly says so', () {
    final coupon = Coupon.fromJson({
      'code': 'FLAT100',
      'discount': '100',
      'type': 'FIXED',
      'isActive': false,
    });

    expect(coupon.isActive, isFalse);
  });

  group('Coupon.isExpired', () {
    test('false when expiresAt is absent', () {
      final coupon = Coupon.fromJson({'code': 'FLAT100', 'discount': '100', 'type': 'FIXED'});

      expect(coupon.isExpired, isFalse);
    });

    test('true once expiresAt is in the past', () {
      final coupon = Coupon.fromJson({
        'code': 'FLAT100',
        'discount': '100',
        'type': 'FIXED',
        'expiresAt': DateTime.now().subtract(const Duration(days: 1)).toIso8601String(),
      });

      expect(coupon.isExpired, isTrue);
    });
  });

  group('Coupon.isUsableForUser', () {
    test('true for a plain active coupon', () {
      final coupon = Coupon.fromJson({'code': 'WELCOME', 'discount': '50', 'type': 'FIXED'});

      expect(coupon.isUsableForUser(hasPriorOrders: false), isTrue);
    });

    test('false once inactive', () {
      final coupon = Coupon.fromJson({
        'code': 'WELCOME',
        'discount': '50',
        'type': 'FIXED',
        'isActive': false,
      });

      expect(coupon.isUsableForUser(hasPriorOrders: false), isFalse);
    });

    test('false once exhausted by the user', () {
      final coupon = Coupon.fromJson({
        'code': 'WELCOME',
        'discount': '50',
        'type': 'FIXED',
        'perUserLimit': 1,
        'usedByUser': 1,
      });

      expect(coupon.isUsableForUser(hasPriorOrders: false), isFalse);
    });

    test('false when firstOrderOnly and the user already has orders', () {
      final coupon = Coupon.fromJson({
        'code': 'WELCOME',
        'discount': '50',
        'type': 'FIXED',
        'firstOrderOnly': true,
      });

      expect(coupon.isUsableForUser(hasPriorOrders: true), isFalse);
      expect(coupon.isUsableForUser(hasPriorOrders: false), isTrue);
    });
  });
}
