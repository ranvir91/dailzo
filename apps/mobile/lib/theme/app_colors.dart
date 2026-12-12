import 'package:flutter/material.dart';

/// Every brand-tied color the app uses, named by what it's *for* rather
/// than what it looks like. To re-skin the app for a new color scheme,
/// change the values here — everything that references these constants
/// (and everything built from [AppTheme] in `app_theme.dart`) follows
/// automatically. Nothing outside this file should hardcode a brand hex.
class AppColors {
  AppColors._();

  // --- Primary actions ------------------------------------------------
  // Add-to-cart / checkout / "Save" / "Login" buttons, selected category
  // and tab states, the active bottom-nav item, links like "See all".
  // Currently orange — the motion/energy color in the dailzu logo.
  static const Color primary = Color(0xFFFF790A);

  // Text/icons drawn on top of a [primary]-colored surface (e.g. the
  // label on a filled orange button).
  static const Color onPrimary = Color(0xFFFFFFFF);

  // --- Headings & brand ink --------------------------------------------
  // Section headings, product prices, the cart icon, the location pin's
  // address text — anywhere text needs to read as "brand", not just body
  // copy. Currently navy — the dailzu wordmark's color.
  static const Color ink = Color(0xFF001F44);

  // --- Search bar ------------------------------------------------------
  // The soft peach-tinted pill behind the home page's search field.
  static const Color searchBarBackground = Color(0xFFFCEEE3);

  // --- Discount badges --------------------------------------------------
  // The "25% OFF" chip next to the price on a product tile/detail page.
  // Deliberately green, not [primary] or [ink] — a savings callout, not a
  // brand-color surface.
  static const Color discountBadgeBackground = Color(0xFF14A44D);
  static const Color discountBadgeText = Color(0xFFFFFFFF);

  // --- Rating stars -------------------------------------------------
  // The star + "4.5" on product tiles/detail. Kept separate from
  // [primary] on purpose — a star rating reads as gold/amber almost
  // everywhere, independent of brand color.
  static const Color rating = Color(0xFFF9A825);

  // --- Order status (Order.statusColor) --------------------------------
  // Each order list/detail status pill.
  static const Color orderStatusDelivered = Color(0xFF2E7D32);
  static const Color orderStatusOutForDelivery = Color(0xFFF9A825);
  static const Color orderStatusProcessing = Color(0xFFFFA000);
  // Fallback for anything else (placed/pending, cancelled, ...).
  static const Color orderStatusDefault = Color(0xFFC62828);

  // --- Errors / destructive ------------------------------------------
  // "Not available" / "Not serviceable" labels, delete confirmations.
  // Also wired into ColorScheme.error (see app_theme.dart) so
  // Theme.of(context).colorScheme.error matches this exactly.
  static const Color error = Color(0xFFC62828);
}
