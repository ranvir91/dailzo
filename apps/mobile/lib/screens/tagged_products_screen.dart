import 'package:flutter/material.dart';

import '../models/product.dart';
import '../widgets/product_tile.dart';

/// Opened when an offer banner with a `tag` is tapped (see Offer.tag) —
/// shows every product carrying that tag, regardless of category. Fetches
/// 20 at a time from the server (see ProductController::index's `tag`
/// param) and loads more on scroll, same pattern as the home screen grid —
/// the full catalog isn't held in memory anymore, so this can't just filter
/// an already-loaded list.
class TaggedProductsScreen extends StatefulWidget {
  const TaggedProductsScreen({
    super.key,
    required this.tag,
    required this.title,
    required this.onLoadPage,
    required this.onAddToCart,
    required this.onOpenProduct,
    this.isServiceable = true,
  });

  final String tag;
  final String title;
  final Future<List<Product>> Function(String tag, int page) onLoadPage;
  final Future<void> Function(Product product) onAddToCart;
  final Future<void> Function(Product product) onOpenProduct;
  final bool isServiceable;

  @override
  State<TaggedProductsScreen> createState() => _TaggedProductsScreenState();
}

class _TaggedProductsScreenState extends State<TaggedProductsScreen> {
  static const _pageSize = 20;

  final _scrollController = ScrollController();
  List<Product> _products = const [];
  int _page = 1;
  bool _hasMore = true;
  bool _loading = true;
  bool _loadingMore = false;

  @override
  void initState() {
    super.initState();
    _scrollController.addListener(_onScroll);
    _loadFirstPage();
  }

  @override
  void dispose() {
    _scrollController.dispose();
    super.dispose();
  }

  Future<void> _loadFirstPage() async {
    final fetched = await widget.onLoadPage(widget.tag, 1);
    if (!mounted) return;
    setState(() {
      _products = fetched;
      _page = 1;
      _hasMore = fetched.length >= _pageSize;
      _loading = false;
    });
  }

  void _onScroll() {
    if (!_hasMore || _loadingMore || !_scrollController.hasClients) return;
    final position = _scrollController.position;
    if (position.pixels >= position.maxScrollExtent - 300) {
      _loadMore();
    }
  }

  Future<void> _loadMore() async {
    setState(() => _loadingMore = true);
    try {
      final nextPage = _page + 1;
      final more = await widget.onLoadPage(widget.tag, nextPage);
      if (!mounted) return;
      setState(() {
        _products = [..._products, ...more];
        _page = nextPage;
        _hasMore = more.length >= _pageSize;
      });
    } finally {
      if (mounted) setState(() => _loadingMore = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(widget.title)),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _products.isEmpty
              ? const Center(child: Text('No products found for this offer.'))
              : GridView.builder(
                  controller: _scrollController,
                  padding: const EdgeInsets.all(12),
                  itemCount: _products.length + (_hasMore ? 1 : 0),
                  gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: 2,
                    mainAxisSpacing: 10,
                    crossAxisSpacing: 10,
                    // Tall enough for a 2-line product name — see the same
                    // note on the home page's grid.
                    childAspectRatio: 0.56,
                  ),
                  itemBuilder: (_, index) {
                    if (index >= _products.length) {
                      return const Center(
                        child: Padding(
                          padding: EdgeInsets.all(8),
                          child: SizedBox(
                            width: 22,
                            height: 22,
                            child: CircularProgressIndicator(strokeWidth: 2),
                          ),
                        ),
                      );
                    }
                    final product = _products[index];
                    return ProductTile(
                      product: product,
                      onTap: () async => widget.onOpenProduct(product),
                      onAddToCart: () async => widget.onAddToCart(product),
                      isServiceable: widget.isServiceable,
                    );
                  },
                ),
    );
  }
}
