import 'package:dailzu_mobile/models/product.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('Product.displayName', () {
    test('uses the backends own displayName when present', () {
      final product = Product.fromJson({
        'id': '1',
        'name': 'Aata 10kg',
        'variantLabel': '10kg',
        'displayName': 'Aata 10kg (10kg)',
      });

      expect(product.displayName, 'Aata 10kg (10kg)');
    });

    test('falls back to "name (variantLabel)" when displayName is absent', () {
      final product = Product.fromJson({
        'id': '1',
        'name': 'Aata 10kg',
        'variantLabel': '10kg',
      });

      expect(product.displayName, 'Aata 10kg (10kg)');
    });

    test('is just the plain name for a standalone product with no variant label', () {
      final product = Product.fromJson({'id': '1', 'name': 'Bread'});

      expect(product.displayName, 'Bread');
    });
  });

  group('Product.fromJson disclosure fields', () {
    test('parses itemCode, variantsCount, and the new disclosure fields', () {
      final product = Product.fromJson({
        'id': '1',
        'name': 'Classic cigarettes',
        'sku': 'SKU-1',
        'itemCode': 'ITEM-001',
        'hasVariants': true,
        'variantsCount': 3,
        'mfgDate': '2026-01-15',
        'expiryDate': '2027-01-15',
        'warningMessage': 'Smoking is injurious to health',
        'countryOfOrigin': 'India',
      });

      expect(product.itemCode, 'ITEM-001');
      expect(product.variantsCount, 3);
      expect(product.mfgDate, DateTime(2026, 1, 15));
      expect(product.expiryDate, DateTime(2027, 1, 15));
      expect(product.warningMessage, 'Smoking is injurious to health');
      expect(product.countryOfOrigin, 'India');
    });

    test('defaults the new fields to empty/zero when absent', () {
      final product = Product.fromJson({'id': '1', 'name': 'Bread'});

      expect(product.itemCode, '');
      expect(product.variantsCount, 0);
      expect(product.mfgDate, isNull);
      expect(product.expiryDate, isNull);
      expect(product.warningMessage, '');
      expect(product.countryOfOrigin, '');
    });
  });
}
