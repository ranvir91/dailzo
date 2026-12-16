import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';

import '../models/order.dart';
import '../theme/app_colors.dart';
import '../widgets/image_placeholder.dart';

/// Fetches 20 orders per page (see ApiService.fetchOrders); scrolling near
/// the bottom calls [onLoadMore] for the next page. [orders] is only ever
/// read as the *first* page — once loaded, further pages are tracked
/// internally, except when the parent hands over a genuinely new first
/// page (pull-to-refresh / app reload), detected via list identity, which
/// resets pagination back to page 1.
class OrdersScreen extends StatefulWidget {
  const OrdersScreen({
    super.key,
    required this.orders,
    required this.onRefresh,
    required this.onLoadMore,
    required this.onOpenOrder,
    this.onBrowseProducts,
  });

  final List<Order> orders;
  final Future<void> Function() onRefresh;
  final Future<List<Order>> Function(int page) onLoadMore;
  final Future<void> Function(String orderId) onOpenOrder;

  /// Jumps back to the catalog (home tab) — only shown on the empty state
  /// when the caller wires it up; harmless to omit (e.g. in tests).
  final VoidCallback? onBrowseProducts;

  @override
  State<OrdersScreen> createState() => _OrdersScreenState();
}

class _OrdersScreenState extends State<OrdersScreen> {
  static const _pageSize = 20;

  final _scrollController = ScrollController();
  late List<Order> _orders;
  int _page = 1;
  bool _hasMore = true;
  bool _loadingMore = false;

  @override
  void initState() {
    super.initState();
    _orders = widget.orders;
    _hasMore = widget.orders.length >= _pageSize;
    _scrollController.addListener(_onScroll);
  }

  @override
  void didUpdateWidget(covariant OrdersScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (!identical(oldWidget.orders, widget.orders)) {
      setState(() {
        _orders = widget.orders;
        _page = 1;
        _hasMore = widget.orders.length >= _pageSize;
      });
    }
  }

  @override
  void dispose() {
    _scrollController.dispose();
    super.dispose();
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
      final more = await widget.onLoadMore(nextPage);
      if (!mounted) return;
      setState(() {
        _orders = [..._orders, ...more];
        _page = nextPage;
        _hasMore = more.length >= _pageSize;
      });
    } finally {
      if (mounted) setState(() => _loadingMore = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_orders.isEmpty) {
      return RefreshIndicator(
        onRefresh: widget.onRefresh,
        child: _buildEmptyState(context),
      );
    }

    return RefreshIndicator(
      onRefresh: widget.onRefresh,
      child: ListView.separated(
        controller: _scrollController,
        padding: const EdgeInsets.all(16),
        itemCount: _orders.length + (_hasMore ? 1 : 0),
        separatorBuilder: (_, __) => const SizedBox(height: 10),
        itemBuilder: (context, index) {
          if (index >= _orders.length) {
            return const Padding(
              padding: EdgeInsets.symmetric(vertical: 16),
              child: Center(
                child: SizedBox(
                  width: 22,
                  height: 22,
                  child: CircularProgressIndicator(strokeWidth: 2),
                ),
              ),
            );
          }

          final order = _orders[index];
          return _OrderCard(
            order: order,
            onTap: () => widget.onOpenOrder(order.id),
          );
        },
      ),
    );
  }

  Widget _buildEmptyState(BuildContext context) {
    return ListView(
      controller: _scrollController,
      children: [
        SizedBox(height: MediaQuery.of(context).size.height * 0.14),
        Center(
          child: Container(
            width: 96,
            height: 96,
            decoration: BoxDecoration(
              color: AppColors.primary.withValues(alpha: 0.1),
              shape: BoxShape.circle,
            ),
            child: Icon(Icons.receipt_long_outlined, size: 44, color: AppColors.primary),
          ),
        ),
        const SizedBox(height: 20),
        const Text(
          'No orders yet',
          textAlign: TextAlign.center,
          style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: AppColors.ink),
        ),
        const SizedBox(height: 8),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 32),
          child: Text(
            'Orders you place will show up here, so you can track them anytime.',
            textAlign: TextAlign.center,
            style: TextStyle(color: Colors.grey.shade600),
          ),
        ),
        if (widget.onBrowseProducts != null) ...[
          const SizedBox(height: 20),
          Center(
            child: ElevatedButton(
              onPressed: widget.onBrowseProducts,
              style: ElevatedButton.styleFrom(
                padding: const EdgeInsets.symmetric(horizontal: 28, vertical: 14),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
              ),
              child: const Text('Browse products'),
            ),
          ),
        ],
      ],
    );
  }
}

class _OrderCard extends StatelessWidget {
  const _OrderCard({required this.order, required this.onTap});

  final Order order;
  final VoidCallback onTap;

  static const _maxThumbnails = 3;

  @override
  Widget build(BuildContext context) {
    final thumbnails = order.items.take(_maxThumbnails).toList();
    final remaining = order.items.length - thumbnails.length;

    return GestureDetector(
      onTap: onTap,
      child: Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: Colors.grey.shade200),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    'Order ${order.displayNumber}',
                    style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14),
                  ),
                ),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                  decoration: BoxDecoration(
                    color: order.statusColor.withValues(alpha: 0.12),
                    borderRadius: BorderRadius.circular(20),
                  ),
                  child: Text(
                    order.displayStatus,
                    style: TextStyle(
                        color: order.statusColor, fontWeight: FontWeight.w700, fontSize: 11),
                  ),
                ),
              ],
            ),
            if (thumbnails.isNotEmpty) ...[
              const SizedBox(height: 12),
              Row(
                children: [
                  ...thumbnails.map((item) => Padding(
                        padding: const EdgeInsets.only(right: 6),
                        child: _ItemThumbnail(item: item),
                      )),
                  if (remaining > 0)
                    Container(
                      width: 40,
                      height: 40,
                      alignment: Alignment.center,
                      decoration: BoxDecoration(
                        color: Theme.of(context).colorScheme.surfaceContainerHighest,
                        borderRadius: BorderRadius.circular(8),
                      ),
                      child: Text('+$remaining',
                          style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 12)),
                    ),
                ],
              ),
            ],
            const SizedBox(height: 10),
            Text(
              order.shortSummary,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
            ),
            const Divider(height: 18),
            Row(
              children: [
                Text(
                  order.paymentMethod,
                  style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
                ),
                const Spacer(),
                Text(
                  '₹${order.total.toStringAsFixed(0)}',
                  style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 14, color: AppColors.ink),
                ),
                const SizedBox(width: 4),
                Icon(Icons.chevron_right, size: 18, color: Colors.grey.shade400),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _ItemThumbnail extends StatelessWidget {
  const _ItemThumbnail({required this.item});

  final OrderLineItem item;

  @override
  Widget build(BuildContext context) {
    return ClipRRect(
      borderRadius: BorderRadius.circular(8),
      child: Container(
        width: 40,
        height: 40,
        color: Theme.of(context).colorScheme.surfaceContainerHighest,
        child: item.imageUrl.isEmpty
            ? const Icon(Icons.image_outlined, size: 16)
            : CachedNetworkImage(
                imageUrl: item.imageUrl,
                fit: BoxFit.contain,
                placeholder: (_, __) => const ShimmerImagePlaceholder(),
                errorWidget: (_, __, ___) => const Icon(Icons.image_outlined, size: 16),
              ),
      ),
    );
  }
}
