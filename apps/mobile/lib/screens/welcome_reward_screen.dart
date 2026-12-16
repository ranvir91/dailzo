import 'package:flutter/material.dart';

import '../models/coupon.dart';
import '../services/api_service.dart';

/// A one-shot "tap to reveal" moment for the admin-created welcome coupon,
/// shown once after login (see main.dart's _checkWelcomeReward). Visually
/// mirrors RewardRevealScreen's scratch-card idiom but is built directly on
/// Coupon rather than the acquisition-funnel's AcquisitionReward — a
/// different trigger (login, not an order milestone) and a different
/// underlying model, so kept as its own small screen rather than forcing a
/// shared abstraction between the two.
class WelcomeRewardScreen extends StatefulWidget {
  const WelcomeRewardScreen({super.key, required this.coupon});

  final Coupon coupon;

  @override
  State<WelcomeRewardScreen> createState() => _WelcomeRewardScreenState();
}

class _WelcomeRewardScreenState extends State<WelcomeRewardScreen> {
  bool _revealed = false;
  bool _revealing = false;

  Future<void> _reveal() async {
    if (_revealed || _revealing) return;
    setState(() => _revealing = true);
    try {
      await ApiService.instance.revealWelcomeReward();
    } catch (_) {
      // Cosmetic one-time flourish — show the reward even if this call
      // fails (e.g. offline); nothing blocks on it.
    }
    if (!mounted) return;
    setState(() {
      _revealed = true;
      _revealing = false;
    });
  }

  String _discountLabel(Coupon coupon) {
    return coupon.isPercentage
        ? '${coupon.discount.toStringAsFixed(0)}% OFF'
        : '₹${coupon.discount.toStringAsFixed(0)} OFF';
  }

  @override
  Widget build(BuildContext context) {
    final colorScheme = Theme.of(context).colorScheme;
    final coupon = widget.coupon;

    return Scaffold(
      backgroundColor: colorScheme.primary,
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Align(
                alignment: Alignment.topRight,
                child: IconButton(
                  icon: const Icon(Icons.close, color: Colors.white),
                  onPressed: () => Navigator.of(context).pop(),
                ),
              ),
              const Spacer(),
              if (!_revealed)
                Text(
                  'Welcome! A gift is waiting for you 🎁',
                  textAlign: TextAlign.center,
                  style: Theme.of(context).textTheme.titleMedium?.copyWith(
                        color: Colors.white,
                        fontWeight: FontWeight.w700,
                      ),
                ),
              const SizedBox(height: 20),
              GestureDetector(
                onTap: _reveal,
                child: AnimatedSwitcher(
                  duration: const Duration(milliseconds: 400),
                  child: _revealed
                      ? _RevealedCouponCard(
                          coupon: coupon, discountLabel: _discountLabel(coupon))
                      : _ScratchCard(revealing: _revealing),
                ),
              ),
              const Spacer(),
              if (!_revealed)
                Text(
                  'Tap the card to reveal your reward',
                  style: Theme.of(context)
                      .textTheme
                      .bodyMedium
                      ?.copyWith(color: Colors.white70),
                ),
              if (_revealed)
                FilledButton(
                  onPressed: () => Navigator.of(context).pop(),
                  style: FilledButton.styleFrom(
                    backgroundColor: Colors.white,
                    foregroundColor: colorScheme.primary,
                  ),
                  child: const Text('Awesome!'),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class _ScratchCard extends StatelessWidget {
  const _ScratchCard({required this.revealing});

  final bool revealing;

  @override
  Widget build(BuildContext context) {
    return Container(
      key: const ValueKey('scratch'),
      width: 220,
      height: 220,
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(20),
        boxShadow: const [BoxShadow(color: Colors.black26, blurRadius: 16)],
      ),
      alignment: Alignment.center,
      child: revealing
          ? const CircularProgressIndicator()
          : Icon(Icons.card_giftcard, size: 72, color: Theme.of(context).colorScheme.primary),
    );
  }
}

class _RevealedCouponCard extends StatelessWidget {
  const _RevealedCouponCard({required this.coupon, required this.discountLabel});

  final Coupon coupon;
  final String discountLabel;

  @override
  Widget build(BuildContext context) {
    final colorScheme = Theme.of(context).colorScheme;
    return Container(
      key: const ValueKey('revealed'),
      width: 260,
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(20),
        boxShadow: const [BoxShadow(color: Colors.black26, blurRadius: 16)],
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.local_offer, size: 56, color: colorScheme.primary),
          const SizedBox(height: 12),
          Text(
            discountLabel,
            style: Theme.of(context)
                .textTheme
                .headlineSmall
                ?.copyWith(fontWeight: FontWeight.w800, color: colorScheme.primary),
          ),
          const SizedBox(height: 8),
          Text(
            coupon.code,
            style: Theme.of(context)
                .textTheme
                .titleMedium
                ?.copyWith(fontWeight: FontWeight.w700, letterSpacing: 1.2),
          ),
          if (coupon.description.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(
              coupon.description,
              textAlign: TextAlign.center,
              style: TextStyle(color: Colors.grey.shade600, fontSize: 12.5),
            ),
          ],
        ],
      ),
    );
  }
}
