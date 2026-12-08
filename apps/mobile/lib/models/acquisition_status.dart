import '../config/app_env.dart';

/// A customer's milestone reward that hasn't been revealed in the app yet —
/// either a goodie (orders 1/2) or an auto-issued coupon (order 3).
class AcquisitionReward {
  AcquisitionReward({
    required this.id,
    required this.milestoneOrderNumber,
    required this.type,
    this.goodieName,
    this.goodieImageUrl,
    this.couponCode,
    this.couponAmount,
  });

  final String id;
  final int milestoneOrderNumber;

  /// Either `'goodie'` or `'coupon'`.
  final String type;
  final String? goodieName;
  final String? goodieImageUrl;
  final String? couponCode;
  final double? couponAmount;

  bool get isCoupon => type == 'coupon';

  factory AcquisitionReward.fromJson(Map<String, dynamic> json) {
    final image = json['goodieImage']?.toString() ?? '';
    return AcquisitionReward(
      id: json['id']?.toString() ?? '',
      milestoneOrderNumber:
          int.tryParse(json['milestoneOrderNumber']?.toString() ?? '') ?? 0,
      type: json['type']?.toString() ?? 'goodie',
      goodieName: json['goodieName']?.toString(),
      goodieImageUrl: image.isEmpty ? null : AppEnv.resolveAssetUrl(image),
      couponCode: json['couponCode']?.toString(),
      couponAmount: json['couponAmount'] == null
          ? null
          : double.tryParse(json['couponAmount'].toString()),
    );
  }
}

/// Where a signed-in customer stands in the acquisition/retention funnel —
/// fully derived server-side from their order history, see
/// `AcquisitionService::statusFor()` on the backend.
class AcquisitionStatus {
  AcquisitionStatus({
    required this.inAcquisitionWindow,
    required this.completedOrders,
    this.currentMilestone,
    this.nextMilestoneDeadline,
    this.daysRemaining,
    this.unrevealedReward,
    this.bannerMessage,
  });

  final bool inAcquisitionWindow;
  final int completedOrders;
  final int? currentMilestone;
  final DateTime? nextMilestoneDeadline;
  final int? daysRemaining;
  final AcquisitionReward? unrevealedReward;
  final String? bannerMessage;

  factory AcquisitionStatus.fromJson(Map<String, dynamic> json) {
    final reward = json['unrevealedReward'];
    return AcquisitionStatus(
      inAcquisitionWindow: json['inAcquisitionWindow'] == true,
      completedOrders:
          int.tryParse(json['completedOrders']?.toString() ?? '0') ?? 0,
      currentMilestone:
          int.tryParse(json['currentMilestone']?.toString() ?? ''),
      nextMilestoneDeadline: DateTime.tryParse(
          json['nextMilestoneDeadline']?.toString() ?? ''),
      daysRemaining: int.tryParse(json['daysRemaining']?.toString() ?? ''),
      unrevealedReward: reward is Map<String, dynamic>
          ? AcquisitionReward.fromJson(reward)
          : null,
      bannerMessage: json['bannerMessage']?.toString(),
    );
  }
}
