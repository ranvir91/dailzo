import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../models/coupon.dart';
import '../theme/app_colors.dart';

/// Shows the signed-in user's coupons split into what they can still use
/// and what they've already redeemed — reuses the same coupon list already
/// fetched for checkout (ApiService.fetchCoupons via main.dart's _coupons),
/// no dedicated list endpoint needed.
class RewardsScreen extends StatelessWidget {
  const RewardsScreen({
    super.key,
    required this.coupons,
    required this.hasPriorOrders,
  });

  final List<Coupon> coupons;
  final bool hasPriorOrders;

  String _describeDiscount(Coupon coupon) {
    if (coupon.isPercentage) {
      final cap = coupon.maxDiscountAmount > 0
          ? ' (up to ₹${coupon.maxDiscountAmount.toStringAsFixed(0)})'
          : '';
      return '${coupon.discount.toStringAsFixed(0)}% off$cap';
    }
    return '₹${coupon.discount.toStringAsFixed(0)} off';
  }

  @override
  Widget build(BuildContext context) {
    final available = coupons
        .where((c) => c.isUsableForUser(hasPriorOrders: hasPriorOrders))
        .toList();
    final used = coupons.where((c) => c.isExhaustedByUser).toList();

    return Scaffold(
      appBar: AppBar(title: const Text('Rewards')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Text('Available', style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
          const SizedBox(height: 8),
          if (available.isEmpty)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 8),
              child: Text('No rewards available right now.'),
            )
          else
            ...available.map((c) => _CouponCard(
                  coupon: c,
                  subtitle: _describeDiscount(c),
                  used: false,
                )),
          const SizedBox(height: 20),
          Text('Used', style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
          const SizedBox(height: 8),
          if (used.isEmpty)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 8),
              child: Text('You haven\'t used any rewards yet.'),
            )
          else
            ...used.map((c) => _CouponCard(
                  coupon: c,
                  subtitle: _describeDiscount(c),
                  used: true,
                )),
        ],
      ),
    );
  }
}

class _CouponCard extends StatelessWidget {
  const _CouponCard({required this.coupon, required this.subtitle, required this.used});

  final Coupon coupon;
  final String subtitle;
  final bool used;

  @override
  Widget build(BuildContext context) {
    return Opacity(
      opacity: used ? 0.55 : 1,
      child: Container(
        margin: const EdgeInsets.only(bottom: 10),
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: Colors.grey.shade200),
        ),
        child: Row(
          children: [
            Container(
              width: 42,
              height: 42,
              alignment: Alignment.center,
              decoration: BoxDecoration(
                color: AppColors.primary.withValues(alpha: 0.12),
                borderRadius: BorderRadius.circular(10),
              ),
              child: Icon(Icons.local_offer_outlined, color: AppColors.primary, size: 20),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(coupon.code, style: const TextStyle(fontWeight: FontWeight.w700)),
                  const SizedBox(height: 2),
                  Text(subtitle, style: TextStyle(color: Colors.grey.shade700, fontSize: 12.5)),
                  if (coupon.minOrderValue > 0)
                    Text(
                      'Min order ₹${coupon.minOrderValue.toStringAsFixed(0)}',
                      style: TextStyle(color: Colors.grey.shade500, fontSize: 11),
                    ),
                  if (coupon.expiresAt != null)
                    Text(
                      used
                          ? 'Redeemed'
                          : 'Expires ${coupon.expiresAt!.toLocal().toString().split(' ').first}',
                      style: TextStyle(color: Colors.grey.shade500, fontSize: 11),
                    ),
                ],
              ),
            ),
            if (!used)
              IconButton(
                tooltip: 'Copy code',
                icon: const Icon(Icons.copy_outlined, size: 18),
                onPressed: () {
                  Clipboard.setData(ClipboardData(text: coupon.code));
                  ScaffoldMessenger.of(context).showSnackBar(
                    SnackBar(content: Text('Copied "${coupon.code}"')),
                  );
                },
              ),
          ],
        ),
      ),
    );
  }
}
