import 'dart:async';
import 'dart:ui';

import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:speech_to_text/speech_recognition_result.dart';
import 'package:speech_to_text/speech_to_text.dart';

import 'models/acquisition_status.dart';
import 'models/address.dart';
import 'models/cart.dart';
import 'models/category.dart';
import 'models/coupon.dart';
import 'models/offer.dart';
import 'models/order.dart';
import 'models/product.dart';
import 'models/serviceable_pincode.dart';
import 'models/sort_option.dart';
import 'models/user_profile.dart';
import 'screens/cart_screen.dart';
import 'screens/checkout_screen.dart';
import 'screens/login_screen.dart';
import 'screens/maintenance_screen.dart';
import 'screens/order_detail_screen.dart';
import 'screens/orders_screen.dart';
import 'screens/product_detail_screen.dart';
import 'screens/profile_screen.dart';
import 'screens/reward_reveal_screen.dart';
import 'screens/rewards_screen.dart';
import 'screens/tagged_products_screen.dart';
import 'screens/welcome_reward_screen.dart';
import 'services/api_service.dart';
import 'services/crash_reporter.dart';
import 'services/freebie_pricing.dart';
import 'theme/app_colors.dart';
import 'theme/app_theme.dart';
import 'widgets/acquisition_banner.dart';
import 'widgets/freebie_unlocked_sheet.dart';
import 'widgets/image_placeholder.dart';
import 'widgets/notice_banner.dart';
import 'widgets/product_tile.dart';

void main() {
  FlutterError.onError = (details) {
    FlutterError.presentError(details);
    CrashReporter.report(details.exception, details.stack);
  };
  PlatformDispatcher.instance.onError = (error, stack) {
    CrashReporter.report(error, stack);
    return true;
  };

  // Flutter/plugin code often reports non-fatal issues via debugPrint
  // rather than throwing (so FlutterError.onError never sees them) — those
  // otherwise only show up in `flutter run`'s own console and never reach
  // the server's logs. Forward the ones that look like a warning; still
  // print everything locally exactly as before.
  final originalDebugPrint = debugPrint;
  debugPrint = (String? message, {int? wrapWidth}) {
    originalDebugPrint(message, wrapWidth: wrapWidth);
    if (message != null && message.toLowerCase().contains('warning')) {
      CrashReporter.reportWarning(message);
    }
  };

  runApp(const DailzoApp());
}

class DailzoApp extends StatefulWidget {
  const DailzoApp({super.key});

  @override
  State<DailzoApp> createState() => _DailzoAppState();
}

class _DailzoAppState extends State<DailzoApp> {
  bool _ready = false;
  bool _maintenanceMode = false;

  @override
  void initState() {
    super.initState();
    _bootstrap();
  }

  Future<void> _bootstrap() async {
    await ApiService.instance.bootstrap();
    final maintenanceMode = await ApiService.instance.fetchMaintenanceMode();
    if (!mounted) return;
    setState(() {
      _ready = true;
      _maintenanceMode = maintenanceMode;
    });
  }

  Future<void> _handleLogout() async {
    await ApiService.instance.logout();
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      debugShowCheckedModeBanner: false,
      title: 'Dailzu',
      theme: AppTheme.theme,
      // No login gate here: browsing is open to everyone. HomeScreen itself
      // prompts login only for the actions that actually need an account
      // (cart, checkout, orders, profile).
      home: !_ready
          ? const Scaffold(body: Center(child: CircularProgressIndicator()))
          : _maintenanceMode
              ? MaintenanceScreen(onRetry: _bootstrap)
              : HomeScreen(onLogout: _handleLogout),
    );
  }
}

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key, required this.onLogout});

  final Future<void> Function() onLogout;

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  int _selectedIndex = 0;
  bool _loading = false;
  String? _error;
  String _searchText = '';
  String _selectedCategoryId = 'all';
  ProductSortOption _sortOption = ProductSortOption.recommended;
  String _selectedPincode = '';

  final _searchController = TextEditingController();
  final _speech = SpeechToText();
  bool _speechAvailable = false;
  bool _isListening = false;

  List<Category> _categories = const [];
  // Holds only the catalog page(s) loaded so far for the *current*
  // category/search/sort combo (see ProductController::index's pagination)
  // — not the full catalog. Reset to page 1 whenever that combo changes;
  // appended to as the user scrolls (see _loadProducts).
  List<Product> _products = const [];
  static const _productsPerPage = 20;
  int _productsPage = 1;
  bool _productsHasMore = true;
  bool _loadingProducts = false;
  bool _loadingMoreProducts = false;
  Timer? _searchDebounce;
  final _homeScrollController = ScrollController();
  // Every freebie-flagged product, fetched unpaginated (see
  // ApiService.fetchFreebieProducts) — _checkFreebieUnlocks needs the full
  // set regardless of which catalog page happens to be loaded.
  List<Product> _freebieProducts = const [];
  // The catalog listing (_products) excludes pack-size/weight variants (see
  // ProductController::index()), but a cart item can point at one — this
  // caches whichever variant products have been looked up individually (via
  // opening their parent, or _resolveMissingCartProducts below) so the cart
  // screen can still show their name/price instead of falling back to a
  // raw id. See also _productMap().
  final Map<String, Product> _variantProductsById = {};
  Cart _cart = Cart(id: '', items: const []);
  List<Address> _addresses = const [];
  List<Coupon> _coupons = const [];
  List<Offer> _offers = const [];
  // Tracks which freebie products have already been offered via the
  // "unlocked" sheet for the current threshold crossing, so it doesn't
  // re-pop on every cart refresh — cleared for a product once its own
  // threshold is no longer met, so crossing it again later re-triggers it.
  final Set<String> _freebieSheetShownForProductIds = {};
  bool _freebieSheetOpen = false;
  List<Order> _orders = const [];
  List<ServiceablePincode> _serviceablePincodes = const [];
  UserProfile? _profile;
  bool _minOrderValueEnabled = false;
  double _minOrderValue = 0;
  double _deliveryCharges = 0;
  int _maxFreebieQuantityPerOrder = 1;
  List<String> _paymentMethods = const ['COD', 'UPI', 'Cards'];
  bool _noticeEnabled = false;
  String _noticeMessage = '';
  AcquisitionStatus? _acquisitionStatus;
  // Guards against pushing a second RewardRevealScreen on top of one
  // already open across repeated _loadData() calls (e.g. pull-to-refresh)
  // — mirrors _freebieSheetOpen above.
  bool _rewardRevealOpen = false;
  Coupon? _pendingWelcomeReward;
  // Mirrors _rewardRevealOpen, for WelcomeRewardScreen.
  bool _welcomeRevealOpen = false;

  @override
  void initState() {
    super.initState();
    _loadData();
    _speech.initialize().then((available) {
      if (mounted) setState(() => _speechAvailable = available);
    });
    _homeScrollController.addListener(_onHomeScroll);
  }

  @override
  void dispose() {
    _searchController.dispose();
    _speech.stop();
    _searchDebounce?.cancel();
    _homeScrollController.dispose();
    super.dispose();
  }

  void _onHomeScroll() {
    if (!_productsHasMore || _loadingMoreProducts || _loadingProducts) return;
    if (!_homeScrollController.hasClients) return;
    final position = _homeScrollController.position;
    if (position.pixels >= position.maxScrollExtent - 300) {
      _loadProducts();
    }
  }

  /// Debounces search-text changes (typed or voice) before re-querying the
  /// server — avoids firing a request on every keystroke/partial speech
  /// result (see ProductController::index's `search` param).
  void _onSearchChanged(String value) {
    setState(() => _searchText = value);
    _searchDebounce?.cancel();
    _searchDebounce = Timer(const Duration(milliseconds: 400), () {
      if (mounted) _loadProducts(reset: true);
    });
  }

  /// Toggles voice search: starts listening on the mic tap, or stops early
  /// on a second tap. Recognized speech replaces the search box text as the
  /// same box the user would otherwise type into, so it flows through the
  /// same debounced `_onSearchChanged` path as typing.
  Future<void> _toggleVoiceSearch() async {
    if (_isListening) {
      await _speech.stop();
      if (mounted) setState(() => _isListening = false);
      return;
    }

    if (!_speechAvailable) {
      final available = await _speech.initialize();
      if (!mounted) return;
      setState(() => _speechAvailable = available);
      if (!available) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text(
                'Voice search is unavailable. Check microphone permission in your device settings.'),
          ),
        );
        return;
      }
    }

    setState(() => _isListening = true);
    await _speech.listen(
      onResult: (SpeechRecognitionResult result) {
        if (!mounted) return;
        _searchController.text = result.recognizedWords;
        _searchController.selection = TextSelection.fromPosition(
          TextPosition(offset: _searchController.text.length),
        );
        _onSearchChanged(result.recognizedWords);
        if (result.finalResult && mounted) setState(() => _isListening = false);
      },
      listenOptions: SpeechListenOptions(
        partialResults: true,
        listenFor: const Duration(seconds: 10),
        pauseFor: const Duration(seconds: 3),
      ),
    );
  }

  Future<void> _loadData() async {
    // Render the last-known catalog immediately, before the network round
    // trip below even starts, instead of a blank spinner on every app open
    // (see ApiService.readCachedCategories/readCachedProducts). The real
    // fetch below still runs in the background to pick up any changes.
    final cachedCategories = await ApiService.instance.readCachedCategories();
    final cachedProducts = await ApiService.instance.readCachedProducts();
    final hasCachedCatalog = cachedCategories != null && cachedProducts != null;
    if (!mounted) return;
    if (hasCachedCatalog) {
      setState(() {
        _categories = cachedCategories;
        _products = cachedProducts;
        _productsPage = 1;
        _productsHasMore = cachedProducts.length >= _productsPerPage;
        _loading = false;
        _error = null;
      });
    } else {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
    try {
      // Categories/products/coupons/pincodes/settings are public and always
      // loaded so guests can browse freely. Cart/addresses/orders/profile
      // need an account, so they're only fetched when logged in — otherwise
      // they'd 401 and block the whole page behind the error screen below.
      final authenticated = ApiService.instance.isAuthenticated;
      final results = await Future.wait<dynamic>([
        ApiService.instance.fetchCategories(),
        // Re-fetches page 1 under whatever category/search/sort is currently
        // active (not always the unfiltered default) — this also covers
        // pull-to-refresh, which should reset pagination back to page 1
        // without losing the user's current filter.
        ApiService.instance.fetchProducts(
          category: _selectedCategoryId == 'all' ? null : _selectedCategoryId,
          search: _searchText.trim().isEmpty ? null : _searchText.trim(),
          sort: _sortOption.name,
        ),
        ApiService.instance.fetchFreebieProducts(),
        authenticated
            ? ApiService.instance.fetchCart()
            : Future.value(Cart(id: '', items: const [])),
        authenticated
            ? ApiService.instance.fetchAddresses()
            : Future.value(<Address>[]),
        ApiService.instance.fetchCoupons(),
        authenticated
            ? ApiService.instance.fetchOrders()
            : Future.value(<Order>[]),
        authenticated ? ApiService.instance.fetchProfile() : Future.value(null),
        ApiService.instance.fetchServiceablePincodes(),
        ApiService.instance.fetchStoreSettings(),
        ApiService.instance.fetchOffers(),
        authenticated
            ? ApiService.instance.fetchAcquisitionStatus()
            : Future.value(null),
        authenticated
            ? ApiService.instance.fetchPendingWelcomeReward()
            : Future.value(null),
      ]);
      if (!mounted) return;
      final pincodes = results[8] as List<ServiceablePincode>;
      final storeSettings = results[9] as ({
        bool minOrderValueEnabled,
        double minOrderValue,
        double deliveryCharges,
        int maxFreebieQuantityPerOrder,
        List<String> paymentMethods,
        bool noticeEnabled,
        String noticeMessage,
      });
      final fetchedProducts = results[1] as List<Product>;
      setState(() {
        _categories = results[0] as List<Category>;
        _products = fetchedProducts;
        _productsPage = 1;
        _productsHasMore = fetchedProducts.length >= _productsPerPage;
        _freebieProducts = results[2] as List<Product>;
        _cart = results[3] as Cart;
        _addresses = results[4] as List<Address>;
        _coupons = results[5] as List<Coupon>;
        _orders = results[6] as List<Order>;
        _profile = results[7] as UserProfile?;
        _serviceablePincodes = pincodes;
        _offers = results[10] as List<Offer>;
        _acquisitionStatus = results[11] as AcquisitionStatus?;
        _pendingWelcomeReward = results[12] as Coupon?;
        _minOrderValueEnabled = storeSettings.minOrderValueEnabled;
        _minOrderValue = storeSettings.minOrderValue;
        _deliveryCharges = storeSettings.deliveryCharges;
        _maxFreebieQuantityPerOrder = storeSettings.maxFreebieQuantityPerOrder;
        _paymentMethods = storeSettings.paymentMethods;
        _noticeEnabled = storeSettings.noticeEnabled;
        _noticeMessage = storeSettings.noticeMessage;
        if (_selectedPincode.isEmpty && pincodes.isNotEmpty) {
          _selectedPincode = pincodes.first.pincode;
        }
      });
      _checkFreebieUnlocks();
      _checkAcquisitionReward();
      _checkWelcomeReward();
      await _resolveMissingCartProducts();
    } catch (error) {
      if (!mounted) return;
      // A cached catalog is already on screen — a background refresh
      // failure (e.g. offline) shouldn't blank it out behind an error page;
      // only surface the error when there was nothing to show yet.
      if (!hasCachedCatalog) {
        setState(() => _error = error.toString());
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Shows the "freebie unlocked" bottom sheet for whichever freebie
  /// products just crossed their own threshold and haven't already been
  /// offered — called after every cart mutation. Never shows a second sheet
  /// on top of one already open; a product whose threshold is no longer met
  /// is un-marked so crossing it again later re-triggers the sheet.
  void _checkFreebieUnlocks() {
    if (_freebieSheetOpen) return;

    final productsById = _productMap();
    final subtotal = FreebiePricing.regularSubtotal(cart: _cart, productsById: productsById);
    final freebieUnitsInCart =
        FreebiePricing.freebieUnitsInCart(cart: _cart, productsById: productsById);
    final remainingCap = _maxFreebieQuantityPerOrder - freebieUnitsInCart;

    final eligibleProducts = <Product>[];
    for (final product in _freebieProducts) {
      final met = subtotal >= product.freebieMinOrderValue;

      if (!met) {
        _freebieSheetShownForProductIds.remove(product.id);
        continue;
      }
      if (_freebieSheetShownForProductIds.contains(product.id)) continue;

      final alreadyInCart =
          _cart.items.any((item) => item.productId == product.id);
      if (alreadyInCart || remainingCap <= 0) continue;

      eligibleProducts.add(product);
    }
    if (eligibleProducts.isEmpty) return;

    for (final product in eligibleProducts) {
      _freebieSheetShownForProductIds.add(product.id);
    }
    _freebieSheetOpen = true;
    showFreebieUnlockedSheet(
      context,
      products: eligibleProducts,
      maxFreebieQuantityPerOrder: _maxFreebieQuantityPerOrder,
      alreadyInCartCount: freebieUnitsInCart,
      onAddToCart: _addToCart,
    ).whenComplete(() => _freebieSheetOpen = false);
  }

  /// Pushes the scratch-card reveal screen once a milestone reward is
  /// waiting and hasn't been revealed yet (see AcquisitionStatus — fully
  /// derived server-side). Guarded the same way _checkFreebieUnlocks()
  /// guards its sheet, so repeated _loadData() calls (pull-to-refresh)
  /// can't stack a second screen on top of one already open. Dismissing
  /// without tapping the card leaves the reward unrevealed, so it's offered
  /// again on the next load — only a real reveal tap marks it seen.
  void _checkAcquisitionReward() {
    if (_rewardRevealOpen) return;
    final reward = _acquisitionStatus?.unrevealedReward;
    if (reward == null) return;

    _rewardRevealOpen = true;
    Navigator.of(context)
        .push(MaterialPageRoute(builder: (_) => RewardRevealScreen(reward: reward)))
        .whenComplete(() => _rewardRevealOpen = false);
  }

  /// Same guard/reveal-once shape as _checkAcquisitionReward(), for the
  /// admin-created WELCOME coupon — see WelcomeRewardScreen.
  void _checkWelcomeReward() {
    if (_welcomeRevealOpen) return;
    final coupon = _pendingWelcomeReward;
    if (coupon == null) return;

    _welcomeRevealOpen = true;
    Navigator.of(context)
        .push(MaterialPageRoute(builder: (_) => WelcomeRewardScreen(coupon: coupon)))
        .whenComplete(() => _welcomeRevealOpen = false);
  }

  Future<void> _refreshCart() async {
    final cart = await ApiService.instance.fetchCart();
    if (!mounted) return;
    setState(() => _cart = cart);
    _checkFreebieUnlocks();
    await _resolveMissingCartProducts();
  }

  Future<void> _refreshOrders() async {
    final orders = await ApiService.instance.fetchOrders();
    if (!mounted) return;
    setState(() => _orders = orders);
  }

  /// Prompts login when the caller is about to do something that needs an
  /// account (cart, checkout, orders, profile). Returns true once the user
  /// is authenticated (already was, or just logged in); false if they
  /// dismissed the login screen, in which case the caller should just do
  /// nothing and let them keep browsing.
  Future<bool> _ensureLoggedIn({required String message}) async {
    if (ApiService.instance.isAuthenticated) return true;
    if (!mounted) return false;
    final loggedIn = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => LoginScreen(
          message: message,
          onLoginSuccess: () {},
        ),
      ),
    );
    if (loggedIn != true) return false;
    if (mounted) await _loadData();
    return true;
  }

  Future<void> _addToCart(Product product) async {
    final ok = await _ensureLoggedIn(
      message: 'Login to add items to your cart.',
    );
    if (!ok) return;

    final existingItem =
        _cart.items.where((item) => item.productId == product.id).toList();
    if (existingItem.isNotEmpty) {
      final item = existingItem.first;
      await ApiService.instance.updateCartItem(
        itemId: item.id,
        quantity: item.quantity + 1,
      );
    } else {
      await ApiService.instance.addCartItem(productId: product.id, quantity: 1);
    }
    await _refreshCart();
    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text('${product.name} added to cart'),
          duration: const Duration(seconds: 2),
          backgroundColor: Theme.of(context).colorScheme.primary,
        ),
      );
    }
  }

  /// A catalog tile's quick "add" tap. A tile has no way to say which pack
  /// size the customer wants, so if the product has others (see
  /// [Product.hasVariants]) this opens its detail page's picker instead of
  /// guessing — otherwise it adds this exact product straight away.
  Future<void> _removeCartItem(String itemId) async {
    await ApiService.instance.removeCartItem(itemId);
    await _refreshCart();
  }

  Future<void> _updateCartItemQuantity({
    required String itemId,
    required int quantity,
  }) async {
    if (quantity <= 0) {
      await _removeCartItem(itemId);
      return;
    }
    await ApiService.instance
        .updateCartItem(itemId: itemId, quantity: quantity);
    await _refreshCart();
  }

  /// Fetches a catalog page under the current category/search/sort combo
  /// (see ProductController::index). `reset: true` (a filter/sort change,
  /// or pull-to-refresh via _loadData) replaces `_products` with page 1;
  /// otherwise this is a scroll-triggered "load the next page" that appends.
  Future<void> _loadProducts({bool reset = false}) async {
    if (reset) {
      setState(() {
        _productsPage = 1;
        _productsHasMore = true;
        _loadingProducts = true;
      });
    } else {
      if (_loadingMoreProducts || !_productsHasMore) return;
      setState(() => _loadingMoreProducts = true);
    }

    final page = reset ? 1 : _productsPage + 1;
    try {
      final fetched = await ApiService.instance.fetchProducts(
        page: page,
        category: _selectedCategoryId == 'all' ? null : _selectedCategoryId,
        search: _searchText.trim().isEmpty ? null : _searchText.trim(),
        sort: _sortOption.name,
      );
      if (!mounted) return;
      setState(() {
        _products = reset ? fetched : [..._products, ...fetched];
        _productsPage = page;
        _productsHasMore = fetched.length >= _productsPerPage;
      });
    } finally {
      if (mounted) {
        setState(() {
          _loadingProducts = false;
          _loadingMoreProducts = false;
        });
      }
    }
  }

  Future<void> _pickSortOption() async {
    final selected = await showModalBottomSheet<ProductSortOption>(
      context: context,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(18)),
      ),
      builder: (sheetContext) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Padding(
              padding: EdgeInsets.fromLTRB(16, 16, 16, 4),
              child: Align(
                alignment: Alignment.centerLeft,
                child: Text('Sort by',
                    style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
              ),
            ),
            for (final option in ProductSortOption.values)
              ListTile(
                title: Text(option.label),
                trailing: option == _sortOption
                    ? Icon(Icons.check,
                        color: Theme.of(sheetContext).colorScheme.primary)
                    : null,
                onTap: () => Navigator.of(sheetContext).pop(option),
              ),
            const SizedBox(height: 8),
          ],
        ),
      ),
    );
    if (selected != null && mounted) {
      setState(() => _sortOption = selected);
      _loadProducts(reset: true);
    }
  }

  Map<String, Product> _productMap() => {
        for (final product in _variantProductsById.values) product.id: product,
        for (final product in _freebieProducts) product.id: product,
        for (final product in _products) product.id: product,
      };

  /// Fetches full details for any cart item whose product isn't in the
  /// catalog listing — i.e. a pack-size/weight variant (see _products'
  /// doc comment above) — so the cart screen can show its real name/price
  /// instead of falling back to a raw id with ₹0.
  Future<void> _resolveMissingCartProducts() async {
    final knownIds = _productMap().keys.toSet();
    final missingIds = _cart.items
        .map((item) => item.productId)
        .where((id) => id.isNotEmpty && !knownIds.contains(id))
        .toSet();
    if (missingIds.isEmpty) return;

    final fetched = await Future.wait(
      missingIds.map((id) => ApiService.instance.fetchProduct(id)),
    );
    if (!mounted) return;
    setState(() {
      for (final product in fetched) {
        if (product != null) _variantProductsById[product.id] = product;
      }
    });
  }

  int get _cartItemCount =>
      _cart.items.fold<int>(0, (sum, item) => sum + item.quantity);

  String get _addressLine {
    if (_addresses.isEmpty) return 'Address not available';
    final primary = _addresses.firstWhere((a) => a.isDefault,
        orElse: () => _addresses.first);
    return primary.displayLine;
  }

  IconData _iconForCategory(String name) {
    final key = name.toLowerCase();
    if (key.contains('dairy')) return Icons.egg_alt_outlined;
    if (key.contains('bakery')) return Icons.bakery_dining_outlined;
    if (key.contains('fruit')) return Icons.apple_outlined;
    if (key.contains('vegetable')) return Icons.eco_outlined;
    if (key.contains('drink')) return Icons.local_drink_outlined;
    if (key.contains('beauty')) return Icons.face_retouching_natural_outlined;
    return Icons.category_outlined;
  }

  Future<void> _openProduct(Product product) async {
    final isServiceable = ApiService.instance
        .isPincodeServiceable(_selectedPincode, _serviceablePincodes);
    // The catalog listing doesn't embed sibling pack sizes — only the
    // single-product endpoint does (see ProductController::show()) — so
    // re-fetch before opening the detail screen. Falls back to the list's
    // copy if the product can't be refetched (e.g. offline).
    final detailed = await ApiService.instance.fetchProduct(product.id);
    if (!mounted) return;
    if (detailed != null && detailed.variants.isNotEmpty) {
      setState(() {
        for (final variant in detailed.variants) {
          _variantProductsById[variant.id] = variant;
        }
      });
    }
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => ProductDetailScreen(
          product: detailed ?? product,
          onFetchSimilarProducts: (productId) =>
              ApiService.instance.fetchSimilarProducts(productId),
          onAddToCart: _addToCart,
          onOpenProduct: _openProduct,
          onGoToCart: _goToCart,
          isServiceable: isServiceable,
          cartItemCount: _cartItemCount,
        ),
      ),
    );
  }

  Future<void> _openOfferProducts(Offer offer) async {
    if (offer.tag.isEmpty) return;
    final isServiceable = ApiService.instance
        .isPincodeServiceable(_selectedPincode, _serviceablePincodes);
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => TaggedProductsScreen(
          tag: offer.tag,
          title: offer.title,
          onLoadPage: (tag, page) =>
              ApiService.instance.fetchProducts(tag: tag, page: page),
          onAddToCart: _addToCart,
          onOpenProduct: _openProduct,
          isServiceable: isServiceable,
        ),
      ),
    );
  }

  Future<void> _goToCart() async {
    final ok = await _ensureLoggedIn(message: 'Login to view your cart.');
    if (!ok || !mounted) return;
    Navigator.of(context).popUntil((route) => route.isFirst);
    setState(() => _selectedIndex = 2);
  }

  Future<void> _goToCheckout() async {
    final ok = await _ensureLoggedIn(message: 'Login to checkout.');
    if (!ok || !mounted) return;
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => CheckoutScreen(
          cart: _cart,
          productsById: _productMap(),
          addresses: _addresses,
          coupons: _coupons,
          hasPriorOrders: _orders.isNotEmpty,
          minOrderValueEnabled: _minOrderValueEnabled,
          minOrderValue: _minOrderValue,
          deliveryCharges: _deliveryCharges,
          maxFreebieQuantityPerOrder: _maxFreebieQuantityPerOrder,
          paymentMethods: _paymentMethods,
          onAddAddress: _addAddressFromCheckout,
          onOrderPlaced: () async {
            await _refreshCart();
            await _refreshOrders();
            if (!mounted) return;
            setState(() => _selectedIndex = 3);
          },
        ),
      ),
    );
  }

  Widget _buildHeaderStrip() {
    final isServiceable = ApiService.instance
        .isPincodeServiceable(_selectedPincode, _serviceablePincodes);
    return Material(
      elevation: 1,
      color: Theme.of(context).colorScheme.surface,
      child: SafeArea(
        bottom: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(8, 8, 12, 8),
          child: Column(
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.center,
                children: [
                  Image.asset('assets/branding/Dailzu_logo.png',
                      width: 70, height: 34, fit: BoxFit.contain),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        InkWell(
                          onTap: _showPincodePicker,
                          borderRadius: BorderRadius.circular(6),
                          child: Padding(
                            padding: const EdgeInsets.symmetric(vertical: 4),
                            child: Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                const Icon(Icons.location_on_outlined,
                                    size: 15, color: AppColors.primary),
                                const SizedBox(width: 2),
                                Flexible(
                                  child: Text(
                                    _selectedPincode.isEmpty
                                        ? 'Select pincode'
                                        : _selectedPincode,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(
                                        fontSize: 13,
                                        fontWeight: FontWeight.w700,
                                        color: AppColors.ink),
                                  ),
                                ),
                                const Icon(Icons.keyboard_arrow_down,
                                    size: 16, color: AppColors.ink),
                              ],
                            ),
                          ),
                        ),
                        if (!isServiceable)
                          Text('Not serviceable',
                              style: TextStyle(
                                  fontSize: 10,
                                  color: Theme.of(context).colorScheme.error)),
                      ],
                    ),
                  ),
                  IconButton(
                    tooltip: 'Cart',
                    onPressed: () => _selectTab(2),
                    icon: Badge.count(
                      count: _cartItemCount,
                      isLabelVisible: _cartItemCount > 0,
                      backgroundColor: AppColors.primary,
                      child: const Icon(Icons.shopping_cart_outlined,
                          size: 21, color: AppColors.ink),
                    ),
                  ),
                  Padding(
                    padding: const EdgeInsets.all(4),
                    child: PopupMenuButton<String>(
                      tooltip: 'Account',
                      onSelected: (value) {
                        switch (value) {
                          case 'profile':
                            _openProfile(section: ProfileSection.profile);
                            break;
                          case 'addresses':
                            _openProfile(section: ProfileSection.addresses);
                            break;
                          case 'rewards':
                            _openRewards();
                            break;
                          case 'orders':
                            _selectTab(3);
                            break;
                          case 'logout':
                            _handleLogoutMenuTap();
                            break;
                        }
                      },
                      itemBuilder: (context) => const [
                        PopupMenuItem(
                          value: 'profile',
                          child: ListTile(
                            leading: Icon(Icons.person_outline),
                            title: Text('Update profile'),
                            contentPadding: EdgeInsets.zero,
                          ),
                        ),
                        PopupMenuItem(
                          value: 'addresses',
                          child: ListTile(
                            leading: Icon(Icons.location_on_outlined),
                            title: Text('My addresses'),
                            contentPadding: EdgeInsets.zero,
                          ),
                        ),
                        PopupMenuItem(
                          value: 'rewards',
                          child: ListTile(
                            leading: Icon(Icons.card_giftcard_outlined),
                            title: Text('Rewards'),
                            contentPadding: EdgeInsets.zero,
                          ),
                        ),
                        PopupMenuItem(
                          value: 'orders',
                          child: ListTile(
                            leading: Icon(Icons.receipt_long_outlined),
                            title: Text('My orders'),
                            contentPadding: EdgeInsets.zero,
                          ),
                        ),
                        PopupMenuItem(
                          value: 'logout',
                          child: ListTile(
                            leading: Icon(Icons.logout),
                            title: Text('Logout'),
                            contentPadding: EdgeInsets.zero,
                          ),
                        ),
                      ],
                      child: const CircleAvatar(
                          radius: 13, child: Icon(Icons.person, size: 16)),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 2),
              Align(
                alignment: Alignment.centerLeft,
                child: Text(
                  _addressLine,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontSize: 10.5,
                    color: Colors.grey.shade800,
                    fontWeight: FontWeight.w500,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _showPincodePicker() async {
    final controller = TextEditingController(text: _selectedPincode);
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(16)),
      ),
      builder: (sheetContext) {
        return StatefulBuilder(
          builder: (context, setSheetState) {
            final query = controller.text.trim();
            final filtered = _serviceablePincodes
                .where((p) => query.isEmpty || p.pincode.contains(query))
                .toList();
            final exactMatchExists = filtered.any((p) => p.pincode == query);
            return Padding(
              padding: EdgeInsets.only(
                left: 16,
                right: 16,
                top: 16,
                bottom: MediaQuery.of(context).viewInsets.bottom + 16,
              ),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Select delivery pincode',
                    style: Theme.of(context)
                        .textTheme
                        .titleMedium
                        ?.copyWith(fontWeight: FontWeight.w700),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: controller,
                    autofocus: true,
                    keyboardType: TextInputType.number,
                    maxLength: 6,
                    decoration: const InputDecoration(
                      hintText: 'Search pincode e.g. 560001',
                      prefixIcon: Icon(Icons.search),
                      border: OutlineInputBorder(),
                      counterText: '',
                    ),
                    onChanged: (_) => setSheetState(() {}),
                  ),
                  const SizedBox(height: 4),
                  if (filtered.isEmpty)
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 12),
                      child: Text(
                        _serviceablePincodes.isEmpty
                            ? 'No serviceable pincodes are available from the server yet.'
                            : 'No matching serviceable pincode found.',
                        style: TextStyle(color: Colors.grey.shade700),
                      ),
                    )
                  else
                    ConstrainedBox(
                      constraints: const BoxConstraints(maxHeight: 260),
                      child: ListView.separated(
                        shrinkWrap: true,
                        itemCount: filtered.length,
                        separatorBuilder: (_, __) => const Divider(height: 1),
                        itemBuilder: (_, index) {
                          final item = filtered[index];
                          final selected = item.pincode == _selectedPincode;
                          return ListTile(
                            dense: true,
                            leading: const Icon(Icons.location_on_outlined),
                            title: Text(item.pincode),
                            trailing: selected
                                ? Icon(Icons.check,
                                    color:
                                        Theme.of(context).colorScheme.primary)
                                : null,
                            onTap: () {
                              setState(() => _selectedPincode = item.pincode);
                              Navigator.of(sheetContext).pop();
                            },
                          );
                        },
                      ),
                    ),
                  if (query.length == 6 && !exactMatchExists)
                    Padding(
                      padding: const EdgeInsets.only(top: 4, bottom: 8),
                      child: SizedBox(
                        width: double.infinity,
                        child: OutlinedButton(
                          onPressed: () {
                            setState(() => _selectedPincode = query);
                            Navigator.of(sheetContext).pop();
                          },
                          child: Text('Use pincode $query'),
                        ),
                      ),
                    ),
                ],
              ),
            );
          },
        );
      },
    );
  }

  Widget _buildCategoryVisual(Category category,
      {required double size, Color? color}) {
    if (category.iconUrl.isEmpty) {
      return Icon(_iconForCategory(category.name), size: size, color: color);
    }
    return ClipRRect(
      borderRadius: BorderRadius.circular(5),
      child: CachedNetworkImage(
        imageUrl: category.iconUrl,
        width: size,
        height: size,
        fit: BoxFit.cover,
        errorWidget: (_, __, ___) =>
            Icon(_iconForCategory(category.name), size: size, color: color),
      ),
    );
  }

  Widget _buildCategoryRail() {
    final categories = <Category>[
      Category(id: 'all', name: 'All', slug: 'all'),
      ..._categories
    ];
    return ColoredBox(
      color: AppColors.searchBarBackground,
      child: ListView.builder(
        padding: const EdgeInsets.symmetric(vertical: 10),
        itemCount: categories.length,
        itemBuilder: (context, index) {
          final category = categories[index];
          final selected = _selectedCategoryId == category.id;
          final color = selected ? AppColors.primary : Colors.grey.shade600;
          return GestureDetector(
            onTap: () {
              setState(() => _selectedCategoryId = category.id);
              _loadProducts(reset: true);
            },
            child: Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(vertical: 10, horizontal: 8),
              // The active-tab stripe on the left edge — matches the
              // selected-category indicator in the reference design.
              decoration: BoxDecoration(
                border: Border(
                  left: BorderSide(
                    color: selected ? AppColors.primary : Colors.transparent,
                    width: 3,
                  ),
                ),
              ),
              child: Column(
                children: [
                  Container(
                    width: 44,
                    height: 44,
                    alignment: Alignment.center,
                    decoration: BoxDecoration(
                      borderRadius: BorderRadius.circular(12),
                      color: Colors.white,
                      // No border once selected — the left-edge stripe +
                      // colored icon/label already carry the selected state,
                      // and an orange ring around the icon box read as messy.
                      border: selected
                          ? null
                          : Border.all(color: Colors.grey.shade300),
                    ),
                    child: _buildCategoryVisual(category,
                        size: category.iconUrl.isEmpty ? 20 : 44, color: color),
                  ),
                  const SizedBox(height: 5),
                  Text(
                    category.name,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    textAlign: TextAlign.center,
                    style: TextStyle(
                        fontSize: 10,
                        color: color,
                        fontWeight:
                            selected ? FontWeight.w700 : FontWeight.w500),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  Widget _buildOffersSection() {
    return SizedBox(
      height: 120,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        itemCount: _offers.length,
        separatorBuilder: (_, __) => const SizedBox(width: 10),
        itemBuilder: (context, index) {
          final offer = _offers[index];
          return ClipRRect(
            borderRadius: BorderRadius.circular(14),
            child: Material(
              color: Theme.of(context).colorScheme.primaryContainer,
              child: InkWell(
                onTap:
                    offer.tag.isEmpty ? null : () => _openOfferProducts(offer),
                child: SizedBox(
                  width: 260,
                  child: Stack(
                    fit: StackFit.expand,
                    children: [
                      if (offer.imageUrl.isNotEmpty)
                        CachedNetworkImage(
                          imageUrl: offer.imageUrl,
                          fit: BoxFit.cover,
                          placeholder: (_, __) => const ShimmerImagePlaceholder(),
                          errorWidget: (_, __, ___) => const SizedBox.shrink(),
                        ),
                      Positioned(
                        left: 0,
                        right: 0,
                        bottom: 0,
                        child: Container(
                          padding: const EdgeInsets.fromLTRB(12, 20, 12, 10),
                          decoration: BoxDecoration(
                            gradient: LinearGradient(
                              begin: Alignment.topCenter,
                              end: Alignment.bottomCenter,
                              colors: [
                                Colors.black.withValues(alpha: 0),
                                Colors.black.withValues(alpha: 0.55),
                              ],
                            ),
                          ),
                          child: Text(
                            offer.title,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              color: Colors.white,
                              fontWeight: FontWeight.w700,
                              fontSize: 15,
                            ),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          );
        },
      ),
    );
  }

  Widget _buildHomePage() {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SizedBox(width: 76, child: _buildCategoryRail()),
        Expanded(
          child: RefreshIndicator(
            onRefresh: _loadData,
            child: ListView(
              controller: _homeScrollController,
              padding: const EdgeInsets.fromLTRB(12, 10, 12, 12),
              children: [
                Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: _searchController,
                        decoration: InputDecoration(
                          hintText: _isListening
                              ? 'Listening...'
                              : 'Search "Healthy snacks"',
                          hintStyle: TextStyle(color: AppColors.ink.withValues(alpha: 0.45)),
                          prefixIcon: const Icon(Icons.search, color: AppColors.primary),
                          filled: true,
                          fillColor: AppColors.searchBarBackground,
                          contentPadding: const EdgeInsets.symmetric(vertical: 14),
                          border: OutlineInputBorder(
                              borderRadius: BorderRadius.circular(28),
                              borderSide: BorderSide.none),
                        ),
                        onChanged: _onSearchChanged,
                      ),
                    ),
                    const SizedBox(width: 8),
                    Container(
                      decoration: BoxDecoration(
                        shape: BoxShape.circle,
                        border: Border.all(color: AppColors.primary, width: 1.4),
                      ),
                      child: IconButton(
                        icon: Icon(
                          _isListening ? Icons.mic : Icons.mic_none,
                          color: AppColors.primary,
                        ),
                        tooltip: 'Voice search',
                        onPressed: _toggleVoiceSearch,
                      ),
                    ),
                  ],
                ),
                if (_noticeEnabled && _noticeMessage.isNotEmpty) ...[
                  const SizedBox(height: 10),
                  NoticeBanner(message: _noticeMessage),
                ],
                if (_acquisitionStatus?.bannerMessage != null) ...[
                  const SizedBox(height: 10),
                  AcquisitionBanner(message: _acquisitionStatus!.bannerMessage!),
                ],
                if (_offers.isNotEmpty) ...[
                  const SizedBox(height: 10),
                  _buildOffersSection(),
                ],
                const SizedBox(height: 10),
                Align(
                  alignment: Alignment.centerRight,
                  child: TextButton.icon(
                    onPressed: _pickSortOption,
                    icon: const Icon(Icons.sort, size: 18),
                    label: Text('Sort: ${_sortOption.label}'),
                  ),
                ),
                if (_products.isEmpty)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 40),
                    child: Center(
                      child: _loadingProducts
                          ? const CircularProgressIndicator()
                          : const Text('No products found.'),
                    ),
                  )
                else
                  GridView.builder(
                    shrinkWrap: true,
                    physics: const NeverScrollableScrollPhysics(),
                    itemCount: _products.length,
                    gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                      crossAxisCount: 2,
                      mainAxisSpacing: 10,
                      crossAxisSpacing: 10,
                      // Tall enough for a 2-line product name without the
                      // price/Add row overflowing below the Add button.
                      childAspectRatio: 0.56,
                    ),
                    itemBuilder: (_, index) {
                      final product = _products[index];
                      final isServiceable = ApiService.instance
                          .isPincodeServiceable(
                              _selectedPincode, _serviceablePincodes);
                      return ProductTile(
                        product: product,
                        onTap: () async => _openProduct(product),
                        onAddToCart: () async => _addToCart(product),
                        isServiceable: isServiceable,
                      );
                    },
                  ),
                if (_loadingMoreProducts)
                  const Padding(
                    padding: EdgeInsets.symmetric(vertical: 16),
                    child: Center(
                      child: SizedBox(
                        width: 22,
                        height: 22,
                        child: CircularProgressIndicator(strokeWidth: 2),
                      ),
                    ),
                  ),
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildCategoriesPage() {
    final categories = <Category>[
      Category(id: 'all', name: 'All', slug: 'all'),
      ..._categories
    ];
    return GridView.builder(
      padding: const EdgeInsets.all(16),
      gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
        crossAxisCount: 3,
        mainAxisSpacing: 12,
        crossAxisSpacing: 12,
        childAspectRatio: 0.95,
      ),
      itemCount: categories.length,
      itemBuilder: (_, index) {
        final category = categories[index];
        final selected = category.id == _selectedCategoryId;
        return InkWell(
          onTap: () {
            setState(() {
              _selectedCategoryId = category.id;
              _selectedIndex = 0;
            });
            _loadProducts(reset: true);
          },
          child: Card(
            margin: EdgeInsets.zero,
            color: selected
                ? Theme.of(context).colorScheme.primaryContainer
                : null,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 6),
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  _buildCategoryVisual(category,
                      size: 60,
                      color: selected
                          ? Theme.of(context).colorScheme.primary
                          : null),
                  const SizedBox(height: 6),
                  Text(
                    category.name,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    textAlign: TextAlign.center,
                    style: TextStyle(
                      fontSize: 10.5,
                      fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
                    ),
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }

  /// Cart (2) and My Orders (3) need an account; Home (0) and Categories (1)
  /// are open to guests.
  Future<void> _selectTab(int index) async {
    if (index == 2 || index == 3) {
      final ok = await _ensureLoggedIn(
        message: index == 2
            ? 'Login to view your cart.'
            : 'Login to view your orders.',
      );
      if (!ok) return;
    }
    if (!mounted) return;
    setState(() => _selectedIndex = index);
  }

  Widget _buildBottomNav() {
    return Theme(
      data: Theme.of(context).copyWith(
        navigationBarTheme: NavigationBarThemeData(
          height: 56,
          // Flat active/inactive color change, no pill behind the icon —
          // matches the rest of the app's "primary = orange" CTA color.
          indicatorColor: Colors.transparent,
          iconTheme: WidgetStateProperty.resolveWith<IconThemeData>(
              (states) => IconThemeData(
                    size: 16,
                    color: states.contains(WidgetState.selected)
                        ? AppColors.primary
                        : Colors.grey.shade500,
                  )),
          labelTextStyle: WidgetStateProperty.resolveWith<TextStyle>(
              (states) => TextStyle(
                    fontSize: 10,
                    fontWeight: states.contains(WidgetState.selected)
                        ? FontWeight.w700
                        : FontWeight.w500,
                    color: states.contains(WidgetState.selected)
                        ? AppColors.primary
                        : Colors.grey.shade500,
                  )),
        ),
      ),
      child: NavigationBar(
        selectedIndex: _selectedIndex,
        onDestinationSelected: _selectTab,
        destinations: const [
          NavigationDestination(icon: Icon(Icons.home_outlined), label: 'Home'),
          NavigationDestination(
              icon: Icon(Icons.category_outlined), label: 'Categories'),
          NavigationDestination(
              icon: Icon(Icons.shopping_cart_outlined), label: 'Cart'),
          NavigationDestination(
              icon: Icon(Icons.receipt_long_outlined), label: 'My Orders'),
        ],
      ),
    );
  }

  Widget _buildCurrentPage() {
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_error != null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(_error!, textAlign: TextAlign.center),
              const SizedBox(height: 12),
              ElevatedButton(onPressed: _loadData, child: const Text('Retry')),
            ],
          ),
        ),
      );
    }

    switch (_selectedIndex) {
      case 0:
        return _buildHomePage();
      case 1:
        return _buildCategoriesPage();
      case 2:
        return CartScreen(
          cart: _cart,
          productsById: _productMap(),
          isServiceable: ApiService.instance
              .isPincodeServiceable(_selectedPincode, _serviceablePincodes),
          minOrderValueEnabled: _minOrderValueEnabled,
          minOrderValue: _minOrderValue,
          deliveryCharges: _deliveryCharges,
          maxFreebieQuantityPerOrder: _maxFreebieQuantityPerOrder,
          onRefresh: _refreshCart,
          onRemoveItem: _removeCartItem,
          onUpdateQuantity: _updateCartItemQuantity,
          onCheckout: _goToCheckout,
          onBrowseProducts: () => setState(() => _selectedIndex = 0),
        );
      default:
        return OrdersScreen(
          orders: _orders,
          onRefresh: _refreshOrders,
          onLoadMore: (page) => ApiService.instance.fetchOrders(page: page),
          onOpenOrder: (orderId) async {
            await Navigator.of(context).push(
              MaterialPageRoute(
                  builder: (_) => OrderDetailScreen(orderId: orderId)),
            );
            await _refreshOrders();
          },
          onBrowseProducts: () => setState(() => _selectedIndex = 0),
        );
    }
  }

  Widget _buildProfileScreen({ProfileSection section = ProfileSection.profile}) {
    return ProfileScreen(
      profile: _profile,
      addresses: _addresses,
      initialSection: section,
      onReload: _loadData,
      onSaveProfile: ({
        required String name,
        required String phone,
        required String gender,
        String? email,
      }) async {
        final updated = await ApiService.instance.updateProfile(
          name: name,
          phone: phone,
          gender: gender,
          email: email,
        );
        if (mounted) setState(() => _profile = updated);
        await _loadData();
        return updated;
      },
      onAddAddress: ({
        required String label,
        required String line1,
        required String city,
        required String pincode,
        required bool isDefault,
        double? latitude,
        double? longitude,
        String? mapsLink,
      }) async {
        final address = await ApiService.instance.createAddress(
          label: label,
          line1: line1,
          city: city,
          pincode: pincode,
          isDefault: isDefault,
          latitude: latitude,
          longitude: longitude,
          mapsLink: mapsLink,
        );
        await _loadData();
        return address;
      },
      onUpdateAddress: ({
        required String id,
        required String label,
        required String line1,
        required String city,
        required String pincode,
        required bool isDefault,
        double? latitude,
        double? longitude,
        String? mapsLink,
      }) async {
        final address = await ApiService.instance.updateAddress(
          id: id,
          label: label,
          line1: line1,
          city: city,
          pincode: pincode,
          isDefault: isDefault,
          latitude: latitude,
          longitude: longitude,
          mapsLink: mapsLink,
        );
        await _loadData();
        return address;
      },
      onDeleteAddress: (String id) async {
        await ApiService.instance.deleteAddress(id);
        await _loadData();
      },
      onLogout: () async => widget.onLogout(),
    );
  }

  Future<void> _openProfile({ProfileSection section = ProfileSection.profile}) async {
    final ok = await _ensureLoggedIn(message: 'Login to view your profile.');
    if (!ok || !mounted) return;
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => _buildProfileScreen(section: section)),
    );
    if (!mounted) return;
    await _loadData();
  }

  Future<void> _openRewards() async {
    final ok = await _ensureLoggedIn(message: 'Login to view your rewards.');
    if (!ok || !mounted) return;
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => RewardsScreen(coupons: _coupons, hasPriorOrders: _orders.isNotEmpty),
      ),
    );
  }

  Future<void> _handleLogoutMenuTap() async {
    await widget.onLogout();
    if (!mounted) return;
    setState(() => _selectedIndex = 0);
    await _loadData();
  }

  /// Opens the profile screen's address section (same screen/dialogs as
  /// "Profile > Addresses" — nothing new to build or keep in sync) and
  /// refreshes the caller's data once the user comes back, so a freshly
  /// added address is available immediately.
  Future<void> _addAddressFromCheckout() async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => _buildProfileScreen()),
    );
    if (!mounted) return;
    await _loadData();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Column(
        children: [
          _buildHeaderStrip(),
          Expanded(child: _buildCurrentPage()),
        ],
      ),
      bottomNavigationBar: _buildBottomNav(),
    );
  }
}
