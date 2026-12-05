import 'package:shared_preferences/shared_preferences.dart';

/// A cached catalog response: the raw JSON body as returned by the server,
/// and the ETag it came with (if any) to send back as If-None-Match on the
/// next request.
typedef CachedResponse = ({String json, String? etag});

/// Disk cache for the /categories and /products list endpoints, so the app
/// can render the last-known catalog instantly on launch instead of
/// blocking behind a network call every time. Read/written exclusively by
/// [ApiService] — see `fetchCategories`/`fetchProducts`
/// (network, ETag-aware) and `readCachedCategories`/`readCachedProducts`
/// (disk-only, for instant first paint).
class CatalogCache {
  CatalogCache._();

  static const _categoriesJsonKey = 'catalog_cache.categories.json';
  static const _categoriesEtagKey = 'catalog_cache.categories.etag';
  static const _productsJsonKey = 'catalog_cache.products.json';
  static const _productsEtagKey = 'catalog_cache.products.etag';

  static Future<CachedResponse?> readCategories() =>
      _read(_categoriesJsonKey, _categoriesEtagKey);

  static Future<void> saveCategories(String json, String? etag) =>
      _save(_categoriesJsonKey, _categoriesEtagKey, json, etag);

  static Future<CachedResponse?> readProducts() =>
      _read(_productsJsonKey, _productsEtagKey);

  static Future<void> saveProducts(String json, String? etag) =>
      _save(_productsJsonKey, _productsEtagKey, json, etag);

  static Future<CachedResponse?> _read(String jsonKey, String etagKey) async {
    final prefs = await SharedPreferences.getInstance();
    final json = prefs.getString(jsonKey);
    if (json == null) return null;
    return (json: json, etag: prefs.getString(etagKey));
  }

  static Future<void> _save(
    String jsonKey,
    String etagKey,
    String json,
    String? etag,
  ) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(jsonKey, json);
    if (etag != null) {
      await prefs.setString(etagKey, etag);
    } else {
      await prefs.remove(etagKey);
    }
  }
}
