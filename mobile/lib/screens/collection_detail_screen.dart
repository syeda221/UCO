import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../core/theme.dart';
import '../models/local_models.dart';

class CollectionDetailScreen extends StatelessWidget {
  final OfflineCollection collection;

  const CollectionDetailScreen({super.key, required this.collection});

  String _receiptText() {
    final kg = ucoKgFromLiters(collection.volumeLiters, collection.densityUsed).toStringAsFixed(1);
    final ffa = collection.fieldFfaPercent != null ? '${collection.fieldFfaPercent}%' : 'N/A';
    final shortRef = collection.clientEventUuid.length >= 8
        ? collection.clientEventUuid.substring(0, 8).toUpperCase()
        : collection.clientEventUuid;
    return [
      'UCO Trace — Collection Receipt',
      'Ref: #$shortRef${collection.serverEventId != null ? ' (Server #${collection.serverEventId})' : ''}',
      'Vendor: ${collection.vendorName}',
      'Container QR: ${collection.containerQrCode} (${collection.handlingMode.toUpperCase()})',
      'Volume: ${collection.volumeLiters.toStringAsFixed(1)} L (~$kg kg)',
      if (collection.weighbridgeKg != null)
        'Weighbridge: ${collection.weighbridgeKg!.toStringAsFixed(1)} kg',
      'Field FFA: $ffa (${collection.fieldDeviceType.replaceAll('_', ' ')})',
      'Payment: ${collection.paymentAmount.toStringAsFixed(2)} (${collection.paymentMethod.toUpperCase()})',
      'GPS: ${collection.gpsLat.toStringAsFixed(5)}, ${collection.gpsLng.toStringAsFixed(5)}',
      'Time: ${collection.collectedAt}',
      if (collection.confirmationUrl != null && collection.confirmationUrl!.isNotEmpty)
        'Confirm / Report incorrect details: ${collection.confirmationUrl}',
    ].join('\n');
  }

  Future<void> _copyReceipt(BuildContext context) async {
    await Clipboard.setData(ClipboardData(text: _receiptText()));
    if (!context.mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(content: Text('Vendor receipt copied — paste in WhatsApp or SMS to send.')),
    );
  }

  @override
  Widget build(BuildContext context) {
    final isSynced = collection.syncStatus == 'completed';

    return Scaffold(
      backgroundColor: UcoColors.canvas,
      appBar: AppBar(
        title: const Text('Collection Detail', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 18)),
        actions: [
          Container(
            margin: const EdgeInsets.only(right: 14),
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
            decoration: BoxDecoration(
              color: UcoColors.charcoal,
              borderRadius: BorderRadius.circular(999),
            ),
            child: const Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(Icons.verified_user, color: UcoColors.lime, size: 14),
                SizedBox(width: 5),
                Text('Read-Only', style: TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w600)),
              ],
            ),
          ),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.all(18),
        children: [
          // Locked GPS Hero Card
          Container(
            padding: const EdgeInsets.all(18),
            decoration: BoxDecoration(
              gradient: UcoColors.heroGradient,
              borderRadius: BorderRadius.circular(24),
              boxShadow: UcoColors.softCardShadow,
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Text('LOCKED GPS COORDINATES', style: TextStyle(color: Color(0xFFA3A6A0), fontSize: 11, fontWeight: FontWeight.w700)),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                      decoration: BoxDecoration(
                        color: isSynced ? UcoColors.lime : UcoColors.amber,
                        borderRadius: BorderRadius.circular(999),
                      ),
                      child: Text(
                        isSynced ? 'Synced' : 'Pending Sync',
                        style: const TextStyle(color: UcoColors.ink, fontSize: 11, fontWeight: FontWeight.w700),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                Text(
                  '${collection.gpsLat.toStringAsFixed(6)}, ${collection.gpsLng.toStringAsFixed(6)}',
                  style: const TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.w700),
                ),
                const SizedBox(height: 6),
                Text(
                  'Accuracy: ±${collection.gpsAccuracyMeters?.toStringAsFixed(1) ?? '?'}m • Captured: ${collection.collectedAt}',
                  style: const TextStyle(color: Color(0xFFA3A6A0), fontSize: 11),
                ),
              ],
            ),
          ),
          const SizedBox(height: 14),

          if (collection.serverEventId != null ||
              collection.gpsMismatchFlag ||
              collection.gpsLowAccuracyFlag ||
              collection.containerMismatchFlag ||
              collection.containerOverloadFlag ||
              collection.inactiveContainerFlag ||
              collection.inactiveVendorFlag ||
              collection.weighbridgeMismatchFlag ||
              collection.volumeAboveExpectedFlag)
            Padding(
              padding: const EdgeInsets.only(bottom: 14),
              child: _InfoCard(
                title: 'Audit & Verification',
                children: [
                  if (collection.serverEventId != null)
                    _kv('Server Record', '#${collection.serverEventId}'),
                  if (collection.confirmationStatus != null)
                    _kv('Vendor Reply', collection.confirmationStatus!.toUpperCase()),
                  _kv(
                    'GPS Proximity',
                    collection.gpsMismatchFlag ? 'Flagged (outside radius)' : 'Verified within range',
                  ),
                  if (collection.gpsLowAccuracyFlag)
                    _kv('GPS Accuracy', 'Flagged (low accuracy >100m)'),
                  _kv(
                    'Container Check',
                    collection.containerMismatchFlag ? 'Flagged (assigned elsewhere)' : 'Verified match',
                  ),
                  if (collection.containerOverloadFlag)
                    _kv('Container Cap.', 'Flagged (volume exceeds container capacity)'),
                  if (collection.inactiveContainerFlag)
                    _kv('Container Status', 'Flagged (damaged / retired QR)'),
                  if (collection.inactiveVendorFlag)
                    _kv('Vendor Status', 'Flagged (vendor deactivated offline)'),
                  if (collection.weighbridgeMismatchFlag)
                    _kv('Weighbridge', 'Flagged (>5% variance vs liters)'),
                  if (collection.volumeAboveExpectedFlag)
                    _kv('Monthly Volume', 'Flagged (exceeds vendor expected volume)'),
                ],
              ),
            ),

          // Vendor & Container
          _InfoCard(
            title: 'Vendor & Container',
            children: [
              _kv('Vendor', '${collection.vendorName} (${collection.vendorTier})'),
              _kv('Container QR', '${collection.containerQrCode} • ${collection.containerTier}'),
              _kv('Handling Mode', collection.handlingMode.toUpperCase()),
              _kv(
                'Scan Method',
                collection.scanMethod == 'manual_fallback'
                    ? 'Manual Fallback (${collection.fallbackReason ?? ''})'
                    : 'QR Scanned',
              ),
            ],
          ),
          const SizedBox(height: 14),

          // Volume & Quality
          _InfoCard(
            title: 'Volume & Field Quality',
            children: [
              _kv(
                'Volume',
                '${collection.volumeLiters.toStringAsFixed(1)} L (≈ ${ucoKgFromLiters(collection.volumeLiters, collection.densityUsed).toStringAsFixed(1)} kg @ ${collection.densityUsed.toStringAsFixed(2)})',
              ),
              if (collection.weighbridgeKg != null)
                _kv('Weighbridge', '${collection.weighbridgeKg!.toStringAsFixed(1)} kg'),
              _kv('Device Used', collection.fieldDeviceType.replaceAll('_', ' ').toUpperCase()),
              _kv('Field FFA %', collection.fieldFfaPercent != null ? '${collection.fieldFfaPercent}%' : 'N/A'),
              _kv('Field MIU %', collection.fieldMiuPercent != null ? '${collection.fieldMiuPercent}%' : 'N/A'),
            ],
          ),
          const SizedBox(height: 14),

          // Payment & Trip Cost
          _InfoCard(
            title: 'Payment, Cost Inputs & Receipt',
            children: [
              _kv('Amount Paid', collection.paymentAmount.toStringAsFixed(2)),
              _kv('Method', collection.paymentMethod == 'momo' ? 'Mobile Pay' : collection.paymentMethod.toUpperCase()),
              if (collection.paymentReference != null && collection.paymentReference!.isNotEmpty)
                _kv('Reference', collection.paymentReference!),
              if (collection.tripDistanceKm != null || collection.fuelTripCost != null || collection.collectorPay != null) ...[
                if (collection.tripDistanceKm != null)
                  _kv('Trip Distance', '${collection.tripDistanceKm!.toStringAsFixed(1)} km'),
                if (collection.fuelTripCost != null)
                  _kv('Fuel / Trip Cost', collection.fuelTripCost!.toStringAsFixed(2)),
                if (collection.collectorPay != null)
                  _kv('Collector Pay', collection.collectorPay!.toStringAsFixed(2)),
              ],
              _kv('Receipt Channel', (collection.receiptChannel ?? 'digital').toUpperCase()),
              const SizedBox(height: 8),
              SizedBox(
                width: double.infinity,
                child: ElevatedButton.icon(
                  style: ElevatedButton.styleFrom(
                    backgroundColor: UcoColors.lime,
                    foregroundColor: UcoColors.ink,
                    elevation: 0,
                    shape: const StadiumBorder(),
                    padding: const EdgeInsets.symmetric(vertical: 11),
                  ),
                  onPressed: () => _copyReceipt(context),
                  icon: const Icon(Icons.receipt_long_outlined, size: 18),
                  label: const Text('Copy Vendor Receipt (SMS / WhatsApp)', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 12)),
                ),
              ),
            ],
          ),
          const SizedBox(height: 14),

          // Photos
          _InfoCard(
            title: 'Photo Evidence (${collection.photos.length})',
            children: collection.photos.isEmpty
                ? [
                    const Text(
                      'Photo files are archived securely on the server (inspect via Admin Console).',
                      style: TextStyle(fontSize: 12, color: UcoColors.mutedInk),
                    ),
                  ]
                : collection.photos.map((photo) {
              final exists = File(photo.localFilePath).existsSync();
              return Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (exists)
                      ClipRRect(
                        borderRadius: BorderRadius.circular(14),
                        child: Image.file(
                          File(photo.localFilePath),
                          height: 160,
                          width: double.infinity,
                          fit: BoxFit.cover,
                        ),
                      ),
                    const SizedBox(height: 6),
                    Text(
                      '${photo.photoType.replaceAll('_', ' ').toUpperCase()} • ${photo.uploadStatus.toUpperCase()}',
                      style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
                    ),
                    Text(
                      'SHA-256: ${photo.sha256Hash}',
                      style: const TextStyle(fontSize: 10, color: UcoColors.mutedInk),
                    ),
                  ],
                ),
              );
            }).toList(),
          ),
        ],
      ),
    );
  }

  Widget _kv(String label, String value) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 118,
            child: Text(label, style: const TextStyle(fontSize: 12, color: UcoColors.mutedInk)),
          ),
          Expanded(
            child: Text(value, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600)),
          ),
        ],
      ),
    );
  }
}

class _InfoCard extends StatelessWidget {
  final String title;
  final List<Widget> children;

  const _InfoCard({required this.title, required this.children});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        color: UcoColors.card,
        borderRadius: BorderRadius.circular(22),
        border: Border.all(color: UcoColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(title, style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w800)),
          const SizedBox(height: 10),
          ...children,
        ],
      ),
    );
  }
}
