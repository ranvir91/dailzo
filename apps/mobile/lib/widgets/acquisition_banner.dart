import 'package:flutter/material.dart';

/// Shown in the home feed while a customer is one order away from their
/// final acquisition-funnel reward (see AcquisitionStatus.bannerMessage,
/// fully derived server-side) — a light nudge, not a blocking dialog.
class AcquisitionBanner extends StatelessWidget {
  const AcquisitionBanner({
    super.key,
    required this.message,
    this.onTap,
  });

  final String message;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final colorScheme = Theme.of(context).colorScheme;
    return Material(
      color: colorScheme.primary.withValues(alpha: 0.08),
      borderRadius: BorderRadius.circular(14),
      child: InkWell(
        borderRadius: BorderRadius.circular(14),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
          child: Row(
            children: [
              Icon(Icons.celebration_outlined, color: colorScheme.primary),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  message,
                  style: Theme.of(context)
                      .textTheme
                      .bodyMedium
                      ?.copyWith(fontWeight: FontWeight.w600, color: colorScheme.primary),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
