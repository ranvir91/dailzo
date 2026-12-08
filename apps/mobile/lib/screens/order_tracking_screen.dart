import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';

import '../models/order_tracking.dart';
import '../services/api_service.dart';
import '../theme/app_colors.dart';

/// "Track order" screen — polls GET /orders/{id}/tracking (see
/// ApiService.fetchOrderTracking) every few seconds and moves a rider
/// marker on an OpenStreetMap tile layer. Not a route to the delivery
/// address — the app has no stored lat/lng for customer addresses, only
/// the rider's live position.
class OrderTrackingScreen extends StatefulWidget {
  const OrderTrackingScreen({super.key, required this.orderId});

  final String orderId;

  @override
  State<OrderTrackingScreen> createState() => _OrderTrackingScreenState();
}

class _OrderTrackingScreenState extends State<OrderTrackingScreen> {
  static const _pollInterval = Duration(seconds: 8);

  final MapController _mapController = MapController();
  Timer? _timer;
  OrderTracking? _tracking;
  String? _error;
  bool _initialLoad = true;

  @override
  void initState() {
    super.initState();
    _poll();
    _timer = Timer.periodic(_pollInterval, (_) => _poll());
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _poll() async {
    try {
      final tracking = await ApiService.instance.fetchOrderTracking(widget.orderId);
      if (!mounted) return;
      setState(() {
        _tracking = tracking;
        _error = null;
        _initialLoad = false;
      });
      if (tracking.isDelivered) {
        _timer?.cancel();
      } else if (tracking.latitude != null && tracking.longitude != null) {
        _mapController.move(LatLng(tracking.latitude!, tracking.longitude!), 16);
      }
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = '$error';
        _initialLoad = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Track order')),
      body: _buildBody(context),
    );
  }

  Widget _buildBody(BuildContext context) {
    if (_initialLoad) {
      return const Center(child: CircularProgressIndicator());
    }

    final tracking = _tracking;
    if (tracking != null && tracking.isDelivered) {
      return _DeliveredState(onBack: () => Navigator.of(context).pop());
    }

    if (tracking == null || !tracking.trackingEnabled || tracking.latitude == null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(Icons.location_searching, size: 42, color: Colors.grey),
              const SizedBox(height: 12),
              Text(
                _error ?? "Waiting for the rider's location…",
                textAlign: TextAlign.center,
                style: Theme.of(context).textTheme.bodyMedium,
              ),
            ],
          ),
        ),
      );
    }

    final point = LatLng(tracking.latitude!, tracking.longitude!);
    return FlutterMap(
      mapController: _mapController,
      options: MapOptions(initialCenter: point, initialZoom: 16),
      children: [
        TileLayer(
          urlTemplate: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
          userAgentPackageName: 'com.dailzo.mobile',
        ),
        MarkerLayer(markers: [
          Marker(
            point: point,
            width: 44,
            height: 44,
            child: const Icon(Icons.delivery_dining, color: AppColors.primary, size: 36),
          ),
        ]),
      ],
    );
  }
}

class _DeliveredState extends StatelessWidget {
  const _DeliveredState({required this.onBack});

  final VoidCallback onBack;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.check_circle, size: 48, color: AppColors.orderStatusDelivered),
            const SizedBox(height: 12),
            Text('Delivered!',
                style: Theme.of(context)
                    .textTheme
                    .titleLarge
                    ?.copyWith(fontWeight: FontWeight.w700)),
            const SizedBox(height: 16),
            FilledButton(onPressed: onBack, child: const Text('Back to order')),
          ],
        ),
      ),
    );
  }
}
