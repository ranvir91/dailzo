import 'dart:convert';
import 'dart:typed_data';

import 'package:http/http.dart' as http;

import '../config/app_env.dart';
import '../models/acquisition_status.dart';
import '../models/address.dart';
import '../models/auth_session.dart';
import '../models/cart.dart';
import '../models/category.dart';
import '../models/coupon.dart';
import '../models/offer.dart';
import '../models/order.dart';
import '../models/order_tracking.dart';
import '../models/product.dart';
import '../models/serviceable_pincode.dart';
import '../models/user_profile.dart';
import 'catalog_cache.dart';
import 'session_store.dart';

/// Thrown for every error this service raises (bad responses, missing
/// session, malformed payloads, ...). `toString()` returns just the message
/// — screens interpolate `$error` straight into SnackBars, and the plain
/// `Exception` class's default `toString()` prepends "Exception: ", which
/// leaked into user-facing text (e.g. "Checkout failed: Exception: You have
/// already used this coupon...").
class ApiException implements Exception {
  ApiException(this.message);

  final String message;

  @override
  String toString() => message;
}

class ApiService {
  ApiService._();

  static final ApiService instance = ApiService._();

  final http.Client _client = http.Client();
  final SessionStore _store = SessionStore();
  AuthSession? _session;

  bool get isAuthenticated => (_session?.accessToken ?? '').isNotEmpty;
  String get currentUserId => _session?.userId ?? '';

  Future<void> bootstrap() async {
    final stored = await _store.readSession();
    if (stored != null && stored.accessToken.isNotEmpty) {
      _session = stored;
    }
  }

  Future<bool> fetchMaintenanceMode() async {
    try {
      final json = await _request(method: 'GET', path: '/settings/store');
      final data = json['data'];
      if (data is Map<String, dynamic>) {
        return data['maintenanceMode'] == true;
      }
      return false;
    } catch (_) {
      return false;
    }
  }

  /// Reads the store-configured minimum order value so the app enforces the
  /// same minimum-order threshold and delivery charge the backend will
  /// actually apply at checkout, instead of guessed client-side constants
  /// that can drift out of sync.
  Future<
      ({
        bool minOrderValueEnabled,
        double minOrderValue,
        double deliveryCharges,
        int maxFreebieQuantityPerOrder,
        List<String> paymentMethods,
        bool noticeEnabled,
        String noticeMessage,
      })> fetchStoreSettings() async {
    const fallbackPaymentMethods = ['COD', 'UPI', 'Cards'];
    const fallback = (
      minOrderValueEnabled: false,
      minOrderValue: 0.0,
      deliveryCharges: 0.0,
      maxFreebieQuantityPerOrder: 1,
      paymentMethods: fallbackPaymentMethods,
      noticeEnabled: false,
      noticeMessage: '',
    );
    try {
      final json = await _request(method: 'GET', path: '/settings/store');
      final data = json['data'];
      if (data is Map<String, dynamic>) {
        final paymentMethods = (data['paymentMethods'] as List?)
            ?.whereType<String>()
            .where((method) => method.trim().isNotEmpty)
            .toList();
        return (
          minOrderValueEnabled: data['minOrderValueEnabled'] == true,
          minOrderValue:
              double.tryParse(data['minOrderValue']?.toString() ?? '0') ?? 0,
          deliveryCharges: double.tryParse(
                  data['deliveryCharges']?.toString() ?? '0') ??
              0,
          maxFreebieQuantityPerOrder: int.tryParse(
                  data['maxFreebieQuantityPerOrder']?.toString() ?? '1') ??
              1,
          paymentMethods: (paymentMethods == null || paymentMethods.isEmpty)
              ? fallbackPaymentMethods
              : paymentMethods,
          noticeEnabled: data['noticeEnabled'] == true,
          noticeMessage: (data['noticeMessage'] as String?)?.trim() ?? '',
        );
      }
      return fallback;
    } catch (_) {
      return fallback;
    }
  }

  Future<void> sendOtp({required String phone}) async {
    await _request(
      method: 'POST',
      path: '/auth/send-otp',
      body: {'phone': phone},
    );
  }

  Future<AuthSession> login({
    required String phone,
    required String otp,
  }) async {
    final json = await _request(
      method: 'POST',
      path: '/auth/login',
      body: {'phone': phone, 'otp': otp},
    );
    final session = AuthSession.fromJson(json);
    if (session.accessToken.isEmpty) {
      throw ApiException('Login succeeded but access token is missing.');
    }
    _session = session;
    await _store.writeSession(session);
    return session;
  }

  Future<void> logout() async {
    _session = null;
    await _store.clearSession();
  }

  Future<UserProfile?> fetchProfile() async {
    final json =
        await _request(method: 'GET', path: '/users/me', authRequired: true);
    final data = json['data'];
    if (data is Map<String, dynamic>) {
      return UserProfile.fromJson(data);
    }
    return null;
  }

  Future<UserProfile> updateProfile({
    required String name,
    required String phone,
    required String gender,
    String? email,
  }) async {
    final userId = await _resolveCheckoutUserId();
    final body = <String, dynamic>{
      'name': name,
      'phone': phone,
      'gender': gender,
      // Always sent (even as null, to clear it) — the backend's 'email'
      // rule is 'sometimes'+'nullable', so an explicit JSON null is valid
      // and distinct from omitting the key (which would leave it untouched).
      'email': email,
    };

    try {
      final json = await _request(
        method: 'PATCH',
        path: '/users/$userId',
        body: body,
        authRequired: true,
      );
      final data = json['data'];
      if (data is! Map<String, dynamic>) {
        throw ApiException(_profileUpdateFailureMessage(json));
      }
      return UserProfile.fromJson(data);
    } catch (error) {
      final message = error.toString();
      final methodMissing = message.contains('Cannot PATCH') ||
          message.contains('Method Not Allowed');
      if (!methodMissing) {
        rethrow;
      }
    }

    final fallbackJson = await _request(
      method: 'PUT',
      path: '/users/$userId',
      body: body,
      authRequired: true,
    );
    final fallbackData = fallbackJson['data'];
    if (fallbackData is! Map<String, dynamic>) {
      throw ApiException(_profileUpdateFailureMessage(fallbackJson));
    }
    return UserProfile.fromJson(fallbackData);
  }

  /// The server still returns `success: true` with a null `data` for cases
  /// like "user not found" (see UserController), so it never trips
  /// `_request()`'s own error handling — this is the last point that still
  /// has the original response's `message` (e.g. "User not found") to show
  /// instead of a bare technical "response is invalid" string.
  String _profileUpdateFailureMessage(Map<String, dynamic> json) {
    final message = json['message']?.toString().trim();
    if (message != null && message.isNotEmpty) return message;
    return 'We couldn\'t update your profile right now. Please try again.';
  }

  Future<List<Category>> fetchCategories() async {
    final body = await _fetchCachedBody(
      path: '/categories',
      readCache: CatalogCache.readCategories,
      saveCache: CatalogCache.saveCategories,
    );
    return _parseCategoriesBody(body);
  }

  /// The plain no-args call (home screen's very first paint) keeps the old
  /// disk-cache + ETag/304 fast path (see [_fetchCachedBody]). Any filter —
  /// [page] beyond 1, [category], [search], a non-default [sort], [tag], or
  /// [exclude] — bypasses that cache and hits `GET /products` directly,
  /// 20 results per page; the server orders them, so unlike the cached
  /// path this must NOT be re-sorted client-side by sortOrder.
  Future<List<Product>> fetchProducts({
    int page = 1,
    String? category,
    String? search,
    String sort = 'recommended',
    String? tag,
    String? exclude,
  }) async {
    final isDefault = page == 1 &&
        (category == null || category.isEmpty) &&
        (search == null || search.isEmpty) &&
        sort == 'recommended' &&
        (tag == null || tag.isEmpty) &&
        (exclude == null || exclude.isEmpty);

    if (isDefault) {
      final body = await _fetchCachedBody(
        path: '/products',
        readCache: CatalogCache.readProducts,
        saveCache: CatalogCache.saveProducts,
      );
      return _parseProductsBody(body);
    }

    final query = <String, String>{'page': '$page', 'sort': sort};
    if (category != null && category.isNotEmpty) query['category'] = category;
    if (search != null && search.isNotEmpty) query['search'] = search;
    if (tag != null && tag.isNotEmpty) query['tag'] = tag;
    if (exclude != null && exclude.isNotEmpty) query['exclude'] = exclude;

    final queryString = Uri(queryParameters: query).query;
    final json = await _request(method: 'GET', path: '/products?$queryString');
    final data = json['data'];
    if (data is! List) return const [];
    return data.whereType<Map<String, dynamic>>().map(Product.fromJson).toList();
  }

  /// Every freebie-flagged product, unpaginated — see
  /// ProductController::index's `onlyFreebies` param. Needed because
  /// [fetchProducts] only returns the currently-loaded catalog page(s), but
  /// the freebie-unlock check (_checkFreebieUnlocks in main.dart) needs to
  /// know about every freebie product regardless of what's loaded.
  Future<List<Product>> fetchFreebieProducts() async {
    final json = await _request(method: 'GET', path: '/products?onlyFreebies=1');
    final data = json['data'];
    if (data is! List) return const [];
    return data.whereType<Map<String, dynamic>>().map(Product.fromJson).toList();
  }

  /// Disk-only (no network) read of the last cached catalog, so the home
  /// screen can render instantly on launch before [fetchCategories]'s
  /// network round trip even starts. Null if nothing's cached yet (e.g. the
  /// very first launch) — callers should fall back to the normal
  /// loading-spinner flow in that case.
  Future<List<Category>?> readCachedCategories() async {
    final cached = await CatalogCache.readCategories();
    if (cached == null) return null;
    return _parseCategoriesBody(cached.json);
  }

  Future<List<Product>?> readCachedProducts() async {
    final cached = await CatalogCache.readProducts();
    if (cached == null) return null;
    return _parseProductsBody(cached.json);
  }

  List<Category> _parseCategoriesBody(String body) {
    final categories = _decodeDataList(body)
        .whereType<Map<String, dynamic>>()
        .map(Category.fromJson)
        .toList();
    return _stableSortBySortOrder(categories, (c) => c.sortOrder);
  }

  List<Product> _parseProductsBody(String body) {
    final products = _decodeDataList(body)
        .whereType<Map<String, dynamic>>()
        .map(Product.fromJson)
        .toList();
    return _stableSortBySortOrder(products, (p) => p.sortOrder);
  }

  List<dynamic> _decodeDataList(String body) {
    final decoded = jsonDecode(body);
    if (decoded is! Map<String, dynamic>) return const [];
    final data = decoded['data'];
    return data is List ? data : const [];
  }

  /// Fetches a cache-backed list endpoint (/categories, /products) with
  /// conditional-GET support: sends the previously-cached ETag as
  /// If-None-Match, and on a 304 (server says it's unchanged) reuses the
  /// cached body instead of re-downloading and re-parsing it — the common
  /// case once the catalog has stabilized, and much cheaper for a basic
  /// shared-hosting backend than a full response every time. Also falls
  /// back to the cached body if the request fails outright (e.g. offline),
  /// so a transient network blip doesn't blank out an already-working
  /// catalog.
  Future<String> _fetchCachedBody({
    required String path,
    required Future<CachedResponse?> Function() readCache,
    required Future<void> Function(String json, String? etag) saveCache,
  }) async {
    final cached = await readCache();

    final uri = Uri.parse('${AppEnv.baseUrl}$path');
    final headers = <String, String>{'Content-Type': 'application/json'};
    if (cached?.etag != null) {
      headers['If-None-Match'] = cached!.etag!;
    }

    http.Response response;
    try {
      response = await _client.get(uri, headers: headers);
    } catch (_) {
      if (cached != null) return cached.json;
      rethrow;
    }

    if (response.statusCode == 304 && cached != null) {
      return cached.json;
    }
    if (response.statusCode < 200 || response.statusCode >= 300) {
      if (cached != null) return cached.json;
      throw ApiException('Request failed for $path (${response.statusCode}).');
    }

    await saveCache(response.body, response.headers['etag']);
    return response.body;
  }

  /// Fetches a single product by id. Unlike [fetchProducts] (the catalog
  /// listing), this embeds its pack-size/weight variants — the listing
  /// deliberately hides them (see ProductController::index()).
  Future<Product?> fetchProduct(String id) async {
    final json = await _request(method: 'GET', path: '/products/$id');
    final data = json['data'];
    if (data is! Map<String, dynamic>) return null;
    return Product.fromJson(data);
  }

  /// Other products in the same category as [productId], resolved
  /// server-side (see ProductController::similar()) — the product no
  /// longer carries its own categoryId, so the client can't filter
  /// [fetchProducts] by category itself the way it used to.
  Future<List<Product>> fetchSimilarProducts(String productId) async {
    final json = await _request(method: 'GET', path: '/products/$productId/similar');
    final data = json['data'];
    if (data is! List) return const [];
    return data.whereType<Map<String, dynamic>>().map(Product.fromJson).toList();
  }

  Future<Cart> fetchCart() async {
    final json = await _request(method: 'GET', path: '/cart');
    final data = json['data'];
    if (data is! Map<String, dynamic>) {
      return Cart(id: '', items: const []);
    }
    return Cart.fromJson(data);
  }

  Future<void> addCartItem({
    required String productId,
    int quantity = 1,
  }) async {
    await _request(
      method: 'POST',
      path: '/cart/items',
      body: {'productId': productId, 'quantity': quantity},
    );
  }

  Future<void> updateCartItem({
    required String itemId,
    required int quantity,
  }) async {
    await _request(
      method: 'PATCH',
      path: '/cart/items/$itemId',
      body: {'quantity': quantity},
    );
  }

  Future<void> removeCartItem(String itemId) async {
    await _request(method: 'DELETE', path: '/cart/items/$itemId');
  }

  Future<List<Address>> fetchAddresses() async {
    final json = await _request(method: 'GET', path: '/addresses');
    final data = json['data'];
    if (data is! List) return const [];
    return data
        .whereType<Map<String, dynamic>>()
        .map(Address.fromJson)
        .toList();
  }

  Future<Address> createAddress({
    required String label,
    required String line1,
    required String city,
    required String pincode,
    bool isDefault = false,
    double? latitude,
    double? longitude,
    String? mapsLink,
  }) async {
    final json = await _request(
      method: 'POST',
      path: '/addresses',
      body: {
        'label': label,
        'line1': line1,
        'city': city,
        'pincode': pincode,
        'isDefault': isDefault,
        if (latitude != null) 'latitude': latitude,
        if (longitude != null) 'longitude': longitude,
        if (mapsLink != null) 'mapsLink': mapsLink,
      },
    );
    final data = json['data'];
    if (data is! Map<String, dynamic>) {
      throw ApiException('Address creation response is invalid.');
    }
    return Address.fromJson(data);
  }

  Future<Address> updateAddress({
    required String id,
    required String label,
    required String line1,
    required String city,
    required String pincode,
    bool isDefault = false,
    double? latitude,
    double? longitude,
    String? mapsLink,
  }) async {
    final json = await _request(
      method: 'PUT',
      path: '/addresses/$id',
      body: {
        'label': label,
        'line1': line1,
        'city': city,
        'pincode': pincode,
        'isDefault': isDefault,
        if (latitude != null) 'latitude': latitude,
        if (longitude != null) 'longitude': longitude,
        if (mapsLink != null) 'mapsLink': mapsLink,
      },
    );
    final data = json['data'];
    if (data is! Map<String, dynamic>) {
      throw ApiException('Address update response is invalid.');
    }
    return Address.fromJson(data);
  }

  Future<void> deleteAddress(String id) async {
    await _request(method: 'DELETE', path: '/addresses/$id');
  }

  /// Server returns up to 20 orders per page, newest first — [OrdersScreen]
  /// infers whether there's another page from whether this came back full.
  Future<List<Order>> fetchOrders({int page = 1}) async {
    final json = await _request(method: 'GET', path: '/orders?page=$page');
    final data = json['data'];
    if (data is! List) return const [];
    return data.whereType<Map<String, dynamic>>().map(Order.fromJson).toList();
  }

  Future<Order> fetchOrderById(String id) async {
    final json = await _request(method: 'GET', path: '/orders/$id');
    final data = json['data'];
    if (data is! Map<String, dynamic>) {
      throw ApiException('Order details unavailable for $id.');
    }
    return Order.fromJson(data);
  }

  Future<OrderTracking> fetchOrderTracking(String id) async {
    final json = await _request(method: 'GET', path: '/orders/$id/tracking');
    final data = json['data'];
    if (data is! Map<String, dynamic>) {
      throw ApiException('Tracking unavailable for $id.');
    }
    return OrderTracking.fromJson(data);
  }

  /// Returns the raw PDF bytes for an order's invoice. Unlike `_request`,
  /// a successful response here is `application/pdf`, not JSON — only the
  /// failure path (e.g. "Order not found") comes back as the usual JSON
  /// envelope, so it's parsed just to extract a user-presentable message.
  Future<Uint8List> downloadInvoice(String orderId) async {
    if (!isAuthenticated) {
      throw ApiException('Please login first.');
    }

    final uri = Uri.parse('${AppEnv.baseUrl}/orders/$orderId/invoice');
    final response = await _client.get(uri, headers: {
      'Authorization': 'Bearer ${_session!.accessToken}',
    });

    final contentType = response.headers['content-type'] ?? '';
    if (response.statusCode >= 200 &&
        response.statusCode < 300 &&
        contentType.contains('application/pdf')) {
      return response.bodyBytes;
    }

    try {
      final decoded = jsonDecode(response.body);
      if (decoded is Map<String, dynamic>) {
        throw ApiException(
            decoded['message']?.toString() ?? 'Unable to download invoice.');
      }
    } on FormatException {
      // Fall through to the generic message below.
    }
    throw ApiException('Unable to download invoice.');
  }

  Future<List<Coupon>> fetchCoupons() async {
    final json = await _request(method: 'GET', path: '/coupons');
    final data = json['data'];
    if (data is! List) return const [];
    return data.whereType<Map<String, dynamic>>().map(Coupon.fromJson).toList();
  }

  /// Null when the customer is outside the acquisition window (or anything
  /// goes wrong) — callers should treat that the same as "nothing to show",
  /// not as an error.
  Future<AcquisitionStatus?> fetchAcquisitionStatus() async {
    try {
      final json = await _request(
          method: 'GET', path: '/acquisition/status', authRequired: true);
      final data = json['data'];
      if (data is Map<String, dynamic>) {
        return AcquisitionStatus.fromJson(data);
      }
      return null;
    } catch (_) {
      return null;
    }
  }

  Future<void> revealAcquisitionReward(String id) async {
    await _request(
      method: 'POST',
      path: '/acquisition/rewards/$id/reveal',
      authRequired: true,
    );
  }

  /// Null when there's no welcome coupon waiting to be revealed (already
  /// shown, already redeemed, or nothing configured) — same "treat errors
  /// as nothing to show" contract as fetchAcquisitionStatus.
  Future<Coupon?> fetchPendingWelcomeReward() async {
    try {
      final json = await _request(
          method: 'GET', path: '/rewards/welcome', authRequired: true);
      final data = json['data'];
      if (data is Map<String, dynamic> && data['coupon'] is Map<String, dynamic>) {
        return Coupon.fromJson(data['coupon'] as Map<String, dynamic>);
      }
      return null;
    } catch (_) {
      return null;
    }
  }

  Future<void> revealWelcomeReward() async {
    await _request(
      method: 'POST',
      path: '/rewards/welcome/reveal',
      authRequired: true,
    );
  }

  Future<List<Offer>> fetchOffers() async {
    final json = await _request(method: 'GET', path: '/offers');
    final data = json['data'];
    if (data is! List) return const [];
    return data.whereType<Map<String, dynamic>>().map(Offer.fromJson).toList();
  }

  Future<List<ServiceablePincode>> fetchServiceablePincodes() async {
    final json = await _request(method: 'GET', path: '/serviceable-pincodes');
    final data = json['data'];
    if (data is! List) return const [];
    return data
        .map(ServiceablePincode.fromValue)
        .where((p) => p.pincode.isNotEmpty)
        .toList();
  }

  bool isPincodeServiceable(
      String pincode, List<ServiceablePincode> serviceablePincodes) {
    return serviceablePincodes.any((p) => p.pincode == pincode && p.active);
  }

  Future<Order> createOrder({
    required String addressId,
    required String paymentMethod,
    required double total,
    required List<CartItem> items,
    String? couponCode,
  }) async {
    if (items.isEmpty) {
      throw ApiException('Cart is empty. Add items before checkout.');
    }

    final userId = await _resolveCheckoutUserId();
    final payload = <String, dynamic>{
      'addressId': addressId,
      'paymentMethod': paymentMethod,
      'total': total,
      'items': items
          .map((item) =>
              {'productId': item.productId, 'quantity': item.quantity})
          .toList(),
    };
    if (couponCode != null && couponCode.isNotEmpty) {
      payload['couponCode'] = couponCode;
    }
    if (userId.isNotEmpty) {
      payload['userId'] = userId;
    }

    final json = await _request(method: 'POST', path: '/orders', body: payload);
    final data = json['data'];
    if (data is! Map<String, dynamic>) {
      throw ApiException('Order creation response is invalid.');
    }
    return Order.fromJson(data);
  }

  Future<String> _resolveCheckoutUserId() async {
    if (currentUserId.isNotEmpty) {
      return currentUserId;
    }

    if (!isAuthenticated) {
      throw ApiException('Please login before placing the order.');
    }

    final profile = await fetchProfile();
    if (profile == null || profile.id.isEmpty) {
      throw ApiException('Unable to identify user for order creation.');
    }

    _session = AuthSession(
      accessToken: _session!.accessToken,
      refreshToken: _session!.refreshToken,
      userId: profile.id,
      phone: _session!.phone,
    );
    await _store.writeSession(_session!);
    return profile.id;
  }

  Future<Map<String, dynamic>> createPayment({
    required String orderId,
    required String method,
    required double amount,
  }) async {
    final json = await _request(
      method: 'POST',
      path: '/payments/create',
      body: {'orderId': orderId, 'method': method, 'amount': amount},
    );
    return json;
  }

  Future<Map<String, dynamic>> _request({
    required String method,
    required String path,
    Map<String, dynamic>? body,
    bool authRequired = false,
  }) async {
    if (authRequired && !isAuthenticated) {
      throw ApiException('Please login first.');
    }

    final uri = Uri.parse('${AppEnv.baseUrl}$path');
    final headers = <String, String>{'Content-Type': 'application/json'};
    if (isAuthenticated) {
      headers['Authorization'] = 'Bearer ${_session!.accessToken}';
    }

    late final http.Response response;
    switch (method) {
      case 'GET':
        response = await _client.get(uri, headers: headers);
        break;
      case 'POST':
        response = await _client.post(uri,
            headers: headers, body: jsonEncode(body ?? <String, dynamic>{}));
        break;
      case 'PATCH':
        response = await _client.patch(uri,
            headers: headers, body: jsonEncode(body ?? <String, dynamic>{}));
        break;
      case 'PUT':
        response = await _client.put(uri,
            headers: headers, body: jsonEncode(body ?? <String, dynamic>{}));
        break;
      case 'DELETE':
        response = await _client.delete(uri, headers: headers);
        break;
      default:
        throw ApiException('Unsupported method $method');
    }

    if (response.body.isEmpty) {
      throw ApiException('Empty response from $path.');
    }

    final dynamic decoded = jsonDecode(response.body);
    if (decoded is! Map<String, dynamic>) {
      throw ApiException('Invalid response from $path.');
    }

    if (response.statusCode < 200 ||
        response.statusCode >= 300 ||
        decoded['success'] == false) {
      final errors = decoded['errors'];
      if (errors is List && errors.isNotEmpty) {
        throw ApiException(errors.first.toString());
      }
      throw ApiException(
          decoded['message']?.toString() ?? 'Request failed for $path');
    }

    return decoded;
  }

  /// `List.sort` is not guaranteed stable, so tie-break equal sortOrder
  /// values by their original (server-provided) position instead of letting
  /// the sort algorithm reorder them arbitrarily.
  List<T> _stableSortBySortOrder<T>(List<T> items, int Function(T) sortOrderOf) {
    final indexed = items.asMap().entries.toList()
      ..sort((a, b) {
        final cmp = sortOrderOf(a.value).compareTo(sortOrderOf(b.value));
        return cmp != 0 ? cmp : a.key.compareTo(b.key);
      });
    return indexed.map((entry) => entry.value).toList();
  }
}
