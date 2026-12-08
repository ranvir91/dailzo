/// Polled result of GET /orders/{id}/tracking — see
/// `OrderController::tracking()` on the backend. `trackingEnabled` already
/// folds in the Atlas kill switch and the delivery stage, so the app never
/// needs a second check before trusting the coordinates.
class OrderTracking {
  OrderTracking({
    required this.trackingEnabled,
    this.deliveryStatus,
    this.latitude,
    this.longitude,
    this.updatedAt,
  });

  final bool trackingEnabled;
  final String? deliveryStatus;
  final double? latitude;
  final double? longitude;
  final DateTime? updatedAt;

  bool get isDelivered => deliveryStatus == 'DELIVERED';

  factory OrderTracking.fromJson(Map<String, dynamic> json) {
    return OrderTracking(
      trackingEnabled: json['trackingEnabled'] == true,
      deliveryStatus: json['deliveryStatus']?.toString(),
      latitude: json['latitude'] == null
          ? null
          : double.tryParse(json['latitude'].toString()),
      longitude: json['longitude'] == null
          ? null
          : double.tryParse(json['longitude'].toString()),
      updatedAt: DateTime.tryParse(json['updatedAt']?.toString() ?? ''),
    );
  }
}
