import 'package:flutter/material.dart';

/// Shared loading spinner shown by `CachedNetworkImage.placeholder` while an
/// image fetches, so content around it can render immediately without
/// waiting on network images.
class ShimmerImagePlaceholder extends StatelessWidget {
  const ShimmerImagePlaceholder({super.key, this.size = 20});

  final double size;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: SizedBox(
        width: size,
        height: size,
        child: CircularProgressIndicator(
          strokeWidth: 2,
          color: Theme.of(context).colorScheme.primary,
        ),
      ),
    );
  }
}
