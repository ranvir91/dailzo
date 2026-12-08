import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';

import '../models/acquisition_status.dart';
import '../services/api_service.dart';
import '../widgets/image_placeholder.dart';

/// A one-shot "tap to reveal" moment for a just-earned acquisition-funnel
/// reward — a goodie for orders 1/2, or the auto-issued coupon for order 3.
/// Pushed once after login/refresh when AcquisitionStatus.unrevealedReward
/// is present (see HomeScreen); marks the reward revealed on the backend as
/// soon as the user taps, so it won't be offered again.
class RewardRevealScreen extends StatefulWidget {
  const RewardRevealScreen({super.key, required this.reward});

  final AcquisitionReward reward;

  @override
  State<RewardRevealScreen> createState() => _RewardRevealScreenState();
}

class _RewardRevealScreenState extends State<RewardRevealScreen> {
  bool _revealed = false;
  bool _revealing = false;

  Future<void> _reveal() async {
    if (_revealed || _revealing) return;
    setState(() => _revealing = true);
    try {
      await ApiService.instance.revealAcquisitionReward(widget.reward.id);
    } catch (_) {
      // The reveal is a cosmetic one-time flourish — if the call fails
      // (e.g. offline), still show the reward rather than blocking the
      // customer from seeing what they earned.
    }
    if (!mounted) return;
    setState(() {
      _revealed = true;
      _revealing = false;
    });
  }

  @override
  Widget build(BuildContext context) {
    final colorScheme = Theme.of(context).colorScheme;
    final reward = widget.reward;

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
              GestureDetector(
                onTap: _reveal,
                child: AnimatedSwitcher(
                  duration: const Duration(milliseconds: 400),
                  child: _revealed
                      ? _RevealedCard(reward: reward)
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

class _RevealedCard extends StatelessWidget {
  const _RevealedCard({required this.reward});

  final AcquisitionReward reward;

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
          if (reward.isCoupon) ...[
            Icon(Icons.local_offer, size: 56, color: colorScheme.primary),
            const SizedBox(height: 12),
            Text(
              '₹${reward.couponAmount?.toStringAsFixed(0) ?? ''} OFF',
              style: Theme.of(context)
                  .textTheme
                  .headlineSmall
                  ?.copyWith(fontWeight: FontWeight.w800, color: colorScheme.primary),
            ),
            const SizedBox(height: 8),
            Text(
              reward.couponCode ?? '',
              style: Theme.of(context)
                  .textTheme
                  .titleMedium
                  ?.copyWith(fontWeight: FontWeight.w700, letterSpacing: 1.2),
            ),
          ] else ...[
            if ((reward.goodieImageUrl ?? '').isNotEmpty)
              ClipRRect(
                borderRadius: BorderRadius.circular(12),
                child: CachedNetworkImage(
                  imageUrl: reward.goodieImageUrl!,
                  height: 100,
                  fit: BoxFit.cover,
                  placeholder: (_, __) => const SizedBox(
                    height: 100,
                    child: ShimmerImagePlaceholder(),
                  ),
                  errorWidget: (_, __, ___) => Icon(
                    Icons.card_giftcard,
                    size: 56,
                    color: colorScheme.primary,
                  ),
                ),
              )
            else
              Icon(Icons.card_giftcard, size: 56, color: colorScheme.primary),
            const SizedBox(height: 12),
            Text(
              reward.goodieName ?? 'Your surprise gift',
              textAlign: TextAlign.center,
              style: Theme.of(context)
                  .textTheme
                  .titleMedium
                  ?.copyWith(fontWeight: FontWeight.w700),
            ),
          ],
        ],
      ),
    );
  }
}
