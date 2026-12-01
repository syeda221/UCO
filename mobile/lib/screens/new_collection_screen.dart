import 'dart:io';
import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:uuid/uuid.dart';
import '../core/config.dart';
import '../core/theme.dart';
import '../models/local_models.dart';
import '../services/local_database.dart';
import '../services/photo_service.dart';
import '../services/sync_engine.dart';
import 'qr_scanner_screen.dart';

class NewCollectionScreen extends StatefulWidget {
  final LocalContainer? preScannedContainer;
  final String? preScanMethod;
  final String? preFallbackReason;
  final LocalVendor? preSelectedVendor;

  const NewCollectionScreen({
    super.key,
    this.preScannedContainer,
    this.preScanMethod,
    this.preFallbackReason,
    this.preSelectedVendor,
  });

  @override
  State<NewCollectionScreen> createState() => _NewCollectionScreenState();
}

class _NewCollectionScreenState extends State<NewCollectionScreen> {
  final _formKey = GlobalKey<FormState>();
  final _volumeCtrl = TextEditingController();
  final _weighbridgeKgCtrl = TextEditingController();
  final _ffaCtrl = TextEditingController();
  final _miuCtrl = TextEditingController();
  final _paymentAmountCtrl = TextEditingController(text: '0');
  final _paymentRefCtrl = TextEditingController();
  final _distanceCtrl = TextEditingController();
  final _fuelCostCtrl = TextEditingController();
  final _collectorPayCtrl = TextEditingController();

  final _photoService = PhotoService();
  final String _clientEventUuid = const Uuid().v4();

  LocalVendor? _selectedVendor;
  LocalContainer? _selectedContainer;
  int? _collectorId;
  String? _collectorArea;
  double _density = 0.92;
  String _scanMethod = 'qr_scan';
  String _handlingMode = 'swap';
  String? _fallbackReason;

  bool _volumeInKg = false;
  String _deviceType = 'colorimetric_kit';
  String _paymentMethod = 'cash';
  String _receiptChannel = 'whatsapp';

  Position? _gpsPosition;
  String? _gpsError;
  bool _capturingGps = true;

  CapturedPhoto? _pickupPhoto;
  CapturedPhoto? _ffaPhoto;
  CapturedPhoto? _weighbridgePhoto;
  bool _saving = false;
  bool _submitting = false;

  @override
  void initState() {
    super.initState();
    _selectedVendor = widget.preSelectedVendor;
    if (widget.preScannedContainer != null) {
      _selectedContainer = widget.preScannedContainer;
      _scanMethod = widget.preScanMethod ?? 'qr_scan';
      _fallbackReason = widget.preFallbackReason;
      _autoMatchAssignedVendor(widget.preScannedContainer!.assignedVendorId);
    }
    _loadCollectorArea();
    _captureGps();
  }

  Future<void> _loadCollectorArea() async {
    final area = await AppConfig.getCollectorArea();
    final id = await AppConfig.getCollectorId();
    final density = await LocalDatabase.instance.getConfiguredDensity();
    if (mounted) {
      setState(() {
        _collectorArea = area;
        _collectorId = id;
        _density = density;
      });
    }
  }

  Future<void> _autoMatchAssignedVendor(int? assignedVendorId) async {
    if (assignedVendorId == null || _selectedVendor != null) return;
    final vendors = await LocalDatabase.instance.getVendors();
    for (final v in vendors) {
      if (v.id == assignedVendorId && mounted) {
        setState(() => _selectedVendor = v);
        break;
      }
    }
  }

  @override
  void dispose() {
    _volumeCtrl.dispose();
    _weighbridgeKgCtrl.dispose();
    _ffaCtrl.dispose();
    _miuCtrl.dispose();
    _paymentAmountCtrl.dispose();
    _paymentRefCtrl.dispose();
    _distanceCtrl.dispose();
    _fuelCostCtrl.dispose();
    _collectorPayCtrl.dispose();
    super.dispose();
  }

  double? _parsedLiters() {
    final raw = parseLocalizedDouble(_volumeCtrl.text);
    if (raw == null || raw <= 0) return null;
    return _volumeInKg ? ucoLitersFromKg(raw, _density) : raw;
  }

  String _conversionPreview() {
    final dLabel = _density.toStringAsFixed(2);
    final raw = parseLocalizedDouble(_volumeCtrl.text);
    if (raw == null || raw <= 0) {
      return _volumeInKg
          ? 'Density factor $dLabel kg/L (auto-converts to Liters)'
          : 'Density factor $dLabel kg/L (auto-converts to kg)';
    }
    return _volumeInKg
        ? '≈ ${ucoLitersFromKg(raw, _density).toStringAsFixed(1)} Liters (stored & synced at $dLabel kg/L)'
        : '≈ ${ucoKgFromLiters(raw, _density).toStringAsFixed(1)} kg net weight (at $dLabel kg/L)';
  }

  Future<void> _captureGps() async {
    setState(() {
      _capturingGps = true;
      _gpsError = null;
    });

    try {
      final serviceEnabled = await Geolocator.isLocationServiceEnabled();
      if (!serviceEnabled) {
        setState(() {
          _gpsError = 'Turn on device GPS/Location service.';
          _capturingGps = false;
        });
        return;
      }

      var permission = await Geolocator.checkPermission();
      if (permission == LocationPermission.denied) {
        permission = await Geolocator.requestPermission();
      }
      if (permission == LocationPermission.denied || permission == LocationPermission.deniedForever) {
        setState(() {
          _gpsError = 'Location permission is required.';
          _capturingGps = false;
        });
        return;
      }

      final pos = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(
          accuracy: LocationAccuracy.high,
          timeLimit: Duration(seconds: 20),
        ),
      );

      if (pos.isMocked) {
        setState(() {
          _gpsPosition = pos;
          _gpsError = 'Mock GPS detected. Disable fake GPS apps to continue.';
          _capturingGps = false;
        });
        return;
      }

      setState(() {
        _gpsPosition = pos;
        _capturingGps = false;
      });
    } catch (e) {
      setState(() {
        _gpsError = 'Could not lock GPS. Move outside and retry.';
        _capturingGps = false;
      });
    }
  }

  /// Strict vendor picker from synced local SQLite list (no free text allowed).
  Future<void> _pickVendor() async {
    final allVendors = await LocalDatabase.instance.getVendors();
    final areas = await LocalDatabase.instance.getVendorAreas();
    if (!mounted) return;

    if (allVendors.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('No synced vendors found. Connect & refresh master data.')),
      );
      return;
    }

    String search = '';
    String? selectedArea = (_collectorArea != null && areas.contains(_collectorArea)) ? _collectorArea : null;
    final chosen = await showModalBottomSheet<LocalVendor>(
      context: context,
      isScrollControlled: true,
      backgroundColor: UcoColors.card,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModalState) {
          final filtered = allVendors.where((v) {
            if (selectedArea != null && v.areaZone != selectedArea) return false;
            final q = search.trim().toLowerCase();
            if (q.isEmpty) return true;
            return v.name.toLowerCase().contains(q) ||
                v.vendorCode.toLowerCase().contains(q) ||
                (v.areaZone ?? '').toLowerCase().contains(q);
          }).toList();

          return SizedBox(
            height: MediaQuery.of(ctx).size.height * 0.78,
            child: Column(
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(20, 18, 20, 10),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text(
                        'Select Synced Vendor',
                        style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800),
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        onChanged: (v) => setModalState(() => search = v),
                        decoration: const InputDecoration(
                          hintText: 'Search vendor name, code, or area...',
                          prefixIcon: Icon(Icons.search),
                        ),
                      ),
                      if (areas.isNotEmpty) ...[
                        const SizedBox(height: 10),
                        SizedBox(
                          height: 36,
                          child: ListView(
                            scrollDirection: Axis.horizontal,
                            children: [
                              Padding(
                                padding: const EdgeInsets.only(right: 8),
                                child: ChoiceChip(
                                  label: const Text('All Areas'),
                                  selected: selectedArea == null,
                                  selectedColor: UcoColors.charcoal,
                                  labelStyle: TextStyle(
                                    color: selectedArea == null ? UcoColors.lime : UcoColors.ink,
                                    fontSize: 12,
                                    fontWeight: FontWeight.w600,
                                  ),
                                  onSelected: (_) => setModalState(() => selectedArea = null),
                                ),
                              ),
                              ...areas.map((a) {
                                final active = selectedArea == a;
                                final isMine = _collectorArea != null && a == _collectorArea;
                                return Padding(
                                  padding: const EdgeInsets.only(right: 8),
                                  child: ChoiceChip(
                                    label: Text(isMine ? 'My Route: $a' : a),
                                    selected: active,
                                    selectedColor: UcoColors.charcoal,
                                    labelStyle: TextStyle(
                                      color: active ? UcoColors.lime : UcoColors.ink,
                                      fontSize: 12,
                                      fontWeight: FontWeight.w600,
                                    ),
                                    onSelected: (_) => setModalState(() => selectedArea = active ? null : a),
                                  ),
                                );
                              }),
                            ],
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
                Expanded(
                  child: ListView.separated(
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
                    itemCount: filtered.length,
                    separatorBuilder: (_, _) => const SizedBox(height: 8),
                    itemBuilder: (_, i) {
                      final v = filtered[i];
                      return ListTile(
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
                        tileColor: UcoColors.surfaceLow,
                        leading: CircleAvatar(
                          backgroundColor: UcoColors.lime,
                          child: Icon(_tierIcon(v.tier), color: UcoColors.ink, size: 20),
                        ),
                        title: Text(v.name, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
                        subtitle: Text(
                          '${v.vendorCode}${_collectorId != null && v.assignedCollectorId == _collectorId ? ' • Assigned to You' : ''} • ${v.areaZone ?? v.address ?? 'Assigned Route'}',
                          style: const TextStyle(fontSize: 12, color: UcoColors.mutedInk),
                        ),
                        trailing: Container(
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                          decoration: BoxDecoration(
                            color: UcoColors.charcoal,
                            borderRadius: BorderRadius.circular(999),
                          ),
                          child: Text(
                            v.tier.toUpperCase(),
                            style: const TextStyle(color: UcoColors.lime, fontSize: 10, fontWeight: FontWeight.w700),
                          ),
                        ),
                        onTap: () => Navigator.of(ctx).pop(v),
                      );
                    },
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );

    if (chosen != null) {
      setState(() => _selectedVendor = chosen);
    }
  }

  IconData _tierIcon(String tier) {
    switch (tier.toLowerCase()) {
      case 'hotel':
        return Icons.hotel_outlined;
      case 'restaurant':
        return Icons.restaurant_outlined;
      default:
        return Icons.storefront_outlined;
    }
  }

  Future<void> _scanContainer() async {
    final result = await Navigator.of(context).push<QrScanResult>(
      MaterialPageRoute(
        builder: (_) => QrScannerScreen(selectedVendorId: _selectedVendor?.id),
      ),
    );
    if (result != null) {
      setState(() {
        _selectedContainer = result.container;
        _scanMethod = result.scanMethod;
        _fallbackReason = result.fallbackReason;
      });
    }
  }

  Future<void> _capturePhoto(String photoType) async {
    final photo = await _photoService.captureLivePhoto(
      clientEventUuid: _clientEventUuid,
      photoType: photoType,
    );
    if (photo == null) return;
    setState(() {
      if (photoType == 'pickup_evidence') {
        _pickupPhoto = photo;
      } else if (photoType == 'ffa_reading') {
        _ffaPhoto = photo;
      } else {
        _weighbridgePhoto = photo;
      }
    });
  }

  Future<void> _saveCollection() async {
    if (_saving || _submitting) return;
    _submitting = true;
    try {
      if (_selectedVendor == null) {
        _showMsg('Please select a vendor from the list.');
        return;
      }
      if (_selectedContainer == null) {
        _showMsg('Please scan a container QR (or use manual fallback).');
        return;
      }
      if (_handlingMode == 'swap' && _selectedContainer!.custodyState == 'collected') {
        _showMsg(
          'Container ${_selectedContainer!.qrCode} is already Collected (In Transit). Use Pour mode or scan an active container at vendor.',
        );
        return;
      }
      if (_gpsPosition == null || _gpsPosition!.isMocked) {
        _showMsg(_gpsError ?? 'Waiting for valid GPS lock.');
        return;
      }
      if (_pickupPhoto == null && _ffaPhoto == null && _weighbridgePhoto == null) {
        _showMsg('At least 1 live camera photo is required.');
        return;
      }
      if (!_formKey.currentState!.validate()) return;

      final liters = _parsedLiters();
      if (liters == null || liters < 0.1) {
        _showMsg('Enter a valid volume of at least 0.1 L.');
        return;
      }

      if (_selectedContainer!.capacityLiters > 0 &&
          liters > _selectedContainer!.capacityLiters) {
        _showMsg(
          'Blocked: ${liters.toStringAsFixed(1)} L exceeds ${_selectedContainer!.qrCode} capacity (${_selectedContainer!.capacityLiters.toStringAsFixed(0)} L).',
        );
        return;
      }

      // CLN-017: Hard block FFA entry without FFA meter/kit reading photo.
      if (_ffaCtrl.text.trim().isNotEmpty && _ffaPhoto == null) {
        final captureNow = await showDialog<bool>(
          context: context,
          builder: (ctx) => AlertDialog(
            title: const Text('FFA Reading Photo Required'),
            content: const Text(
              'You entered a Field FFA % reading. You must capture a live camera photo of the FFA kit/meter before saving.',
            ),
            actions: [
              TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
              FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Capture FFA Photo')),
            ],
          ),
        );
        if (captureNow == true && mounted) {
          await _capturePhoto('ffa_reading');
        }
        return;
      }

      // CLN-038: Require weighbridge kg when weighbridge ticket photo is attached.
      final wbKg = parseLocalizedDouble(_weighbridgeKgCtrl.text);
      if (_weighbridgePhoto != null && (wbKg == null || wbKg <= 0)) {
        _showMsg('Enter the Weighbridge Ticket weight (kg) matching the ticket photo.');
        return;
      }

      setState(() => _saving = true);

      try {
        final collectorId = _collectorId ?? await AppConfig.getCollectorId();
        final nowIso = DateTime.now().toUtc().toIso8601String();
        final gpsLowAccuracyFlag = _gpsPosition!.accuracy > 100.0;
        final photos = <OfflinePhoto>[
          if (_pickupPhoto != null)
            OfflinePhoto(
              clientEventUuid: _clientEventUuid,
              photoType: 'pickup_evidence',
              localFilePath: _pickupPhoto!.localPath,
              sha256Hash: _pickupPhoto!.sha256Hash,
              capturedAt: _pickupPhoto!.capturedAtIso,
            ),
          if (_ffaPhoto != null)
            OfflinePhoto(
              clientEventUuid: _clientEventUuid,
              photoType: 'ffa_reading',
              localFilePath: _ffaPhoto!.localPath,
              sha256Hash: _ffaPhoto!.sha256Hash,
              capturedAt: _ffaPhoto!.capturedAtIso,
            ),
          if (_weighbridgePhoto != null)
            OfflinePhoto(
              clientEventUuid: _clientEventUuid,
              photoType: 'weighbridge_ticket',
              localFilePath: _weighbridgePhoto!.localPath,
              sha256Hash: _weighbridgePhoto!.sha256Hash,
              capturedAt: _weighbridgePhoto!.capturedAtIso,
            ),
        ];

        final collection = OfflineCollection(
          clientEventUuid: _clientEventUuid,
          collectorId: collectorId,
          vendorId: _selectedVendor!.id,
          vendorName: _selectedVendor!.name,
          vendorTier: _selectedVendor!.tier,
          containerId: _selectedContainer!.id,
          containerQrCode: _selectedContainer!.qrCode,
          containerTier: _selectedContainer!.qualiplastTier,
          scanMethod: _scanMethod,
          handlingMode: _handlingMode,
          fallbackReason: _fallbackReason,
          collectedAt: nowIso,
          gpsLat: _gpsPosition!.latitude,
          gpsLng: _gpsPosition!.longitude,
          gpsAccuracyMeters: _gpsPosition!.accuracy,
          gpsIsMocked: _gpsPosition!.isMocked,
          volumeLiters: double.parse(liters.toStringAsFixed(2)),
          densityUsed: _density,
          weighbridgeKg: wbKg,
          fieldFfaPercent: parseLocalizedDouble(_ffaCtrl.text),
          fieldMiuPercent: parseLocalizedDouble(_miuCtrl.text),
          fieldDeviceType: _deviceType,
          paymentAmount: parseLocalizedDouble(_paymentAmountCtrl.text) ?? 0.0,
          paymentMethod: _paymentMethod,
          paymentReference: _paymentRefCtrl.text.trim().isEmpty ? null : _paymentRefCtrl.text.trim(),
          tripDistanceKm: parseLocalizedDouble(_distanceCtrl.text),
          fuelTripCost: parseLocalizedDouble(_fuelCostCtrl.text),
          collectorPay: parseLocalizedDouble(_collectorPayCtrl.text),
          receiptChannel: _receiptChannel,
          gpsLowAccuracyFlag: gpsLowAccuracyFlag,
          containerOverloadFlag: false,
          photos: photos,
        );

        await LocalDatabase.instance.insertCollectionWithPhotos(collection, photos);
        if (_handlingMode == 'swap') {
          await LocalDatabase.instance.markContainerCollectedLocally(_selectedContainer!.id);
        }

        if (SyncEngine.instance.isOnline) {
          SyncEngine.instance.syncAllPending();
        }

        if (!mounted) return;
        _showMsg('Collection saved to offline queue.');
        Navigator.of(context).pop(true);
      } catch (e) {
        _showMsg('Failed to save: $e');
      } finally {
        if (mounted) setState(() => _saving = false);
      }
    } finally {
      _submitting = false;
    }
  }

  void _showMsg(String msg) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  @override
  Widget build(BuildContext context) {
    final parsedLiters = _parsedLiters();
    final containerOverload = _selectedContainer != null &&
        parsedLiters != null &&
        _selectedContainer!.capacityLiters > 0 &&
        parsedLiters > _selectedContainer!.capacityLiters;
    final swapBlocked = _selectedContainer != null &&
        _handlingMode == 'swap' &&
        _selectedContainer!.custodyState == 'collected';
    final lowGpsAccuracy = _gpsPosition != null && _gpsPosition!.accuracy > 100.0;
    final containerMismatch = _selectedVendor != null &&
        _selectedContainer != null &&
        _selectedContainer!.assignedVendorId != null &&
        _selectedContainer!.assignedVendorId != _selectedVendor!.id;

    return Scaffold(
      backgroundColor: UcoColors.canvas,
      appBar: AppBar(
        title: const Text('New Collection Form', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 18)),
        actions: [
          GestureDetector(
            onTap: _captureGps,
            child: Container(
              margin: const EdgeInsets.only(right: 14),
              padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 6),
              decoration: BoxDecoration(
                gradient: UcoColors.heroGradient,
                borderRadius: BorderRadius.circular(999),
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(
                    _gpsError != null ? Icons.gps_off : Icons.lock,
                    size: 13,
                    color: _gpsError != null ? UcoColors.amber : UcoColors.lime,
                  ),
                  const SizedBox(width: 5),
                  Text(
                    _capturingGps
                        ? 'Locking GPS...'
                        : (_gpsPosition != null
                            ? '${_gpsPosition!.latitude.toStringAsFixed(4)}, ${_gpsPosition!.longitude.toStringAsFixed(4)}'
                            : 'Tap GPS Retry'),
                    style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w600),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
      body: Form(
        key: _formKey,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(18, 8, 18, 110),
          children: [
            if (_gpsError != null)
              Container(
                margin: const EdgeInsets.only(bottom: 12),
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: const Color(0xFFFFDAD6),
                  borderRadius: BorderRadius.circular(16),
                ),
                child: Row(
                  children: [
                    const Icon(Icons.warning_amber_rounded, color: UcoColors.danger, size: 18),
                    const SizedBox(width: 8),
                    Expanded(child: Text(_gpsError!, style: const TextStyle(fontSize: 12))),
                    TextButton(onPressed: _captureGps, child: const Text('Retry')),
                  ],
                ),
              ),

            // Section 1: Vendor & Container
            _SectionCard(
              title: 'Vendor & Container',
              trailing: Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                decoration: BoxDecoration(
                  color: UcoColors.surfaceLow,
                  borderRadius: BorderRadius.circular(999),
                ),
                child: const Text('Synced', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: UcoColors.mutedInk)),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const Text('Select Vendor', style: TextStyle(fontSize: 12, color: UcoColors.mutedInk, fontWeight: FontWeight.w600)),
                  const SizedBox(height: 6),
                  InkWell(
                    onTap: _pickVendor,
                    borderRadius: BorderRadius.circular(18),
                    child: Container(
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: UcoColors.surfaceLow,
                        borderRadius: BorderRadius.circular(18),
                      ),
                      child: Row(
                        children: [
                          Container(
                            width: 38,
                            height: 38,
                            decoration: const BoxDecoration(color: UcoColors.lime, shape: BoxShape.circle),
                            child: Icon(
                              _selectedVendor != null ? _tierIcon(_selectedVendor!.tier) : Icons.storefront_outlined,
                              color: UcoColors.ink,
                              size: 20,
                            ),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  _selectedVendor?.name ?? 'Select Vendor (Synced List)',
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(
                                    fontWeight: FontWeight.w700,
                                    fontSize: 14,
                                    color: _selectedVendor == null ? UcoColors.mutedInk : UcoColors.ink,
                                  ),
                                ),
                                if (_selectedVendor != null)
                                  Text(
                                    '${_selectedVendor!.vendorCode} • ${_selectedVendor!.areaZone ?? _selectedVendor!.address ?? 'Assigned Route'}',
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(fontSize: 11, color: UcoColors.mutedInk),
                                  ),
                              ],
                            ),
                          ),
                          if (_selectedVendor != null) ...[
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                              decoration: BoxDecoration(
                                color: UcoColors.charcoal,
                                borderRadius: BorderRadius.circular(999),
                              ),
                              child: Text(
                                _selectedVendor!.tier.toUpperCase(),
                                style: const TextStyle(color: UcoColors.lime, fontSize: 10, fontWeight: FontWeight.w700),
                              ),
                            ),
                            const SizedBox(width: 4),
                          ],
                          const Icon(Icons.expand_more, color: UcoColors.mutedInk),
                        ],
                      ),
                    ),
                  ),
                  if (_selectedVendor != null) ...[
                    const SizedBox(height: 8),
                    Wrap(
                      spacing: 6,
                      runSpacing: 6,
                      children: [
                        _complianceChip(
                          'MOU: ${_selectedVendor!.mouStatus.replaceAll('_', ' ').toUpperCase()}',
                          _selectedVendor!.mouStatus == 'mou_active' ? UcoColors.softLimeBg : const Color(0xFFFEF3C7),
                        ),
                        _complianceChip(
                          'ISCC: ${_selectedVendor!.isccDeclarationStatus.toUpperCase()}',
                          _selectedVendor!.isccDeclarationStatus == 'active' ? UcoColors.softLimeBg : UcoColors.surfaceLow,
                        ),
                        if (_selectedVendor!.produces10PlusTonnesMonthly)
                          _complianceChip('10+ t/mo', UcoColors.softLimeBg),
                        if (_selectedVendor!.hasAnimalOrigin)
                          _complianceChip('Animal Origin Flag', const Color(0xFFFFDAD6)),
                      ],
                    ),
                    if (_selectedVendor!.isComplianceExpired) ...[
                      const SizedBox(height: 8),
                      Container(
                        padding: const EdgeInsets.all(10),
                        decoration: BoxDecoration(
                          color: const Color(0xFFFEF3C7),
                          borderRadius: BorderRadius.circular(12),
                        ),
                        child: const Text(
                          'Notice: Vendor MOU or ISCC declaration is expired — notify Supervisor.',
                          style: TextStyle(fontSize: 11, color: Color(0xFF92400E), fontWeight: FontWeight.w600),
                        ),
                      ),
                    ],
                  ],
                  const SizedBox(height: 12),
                  const Text('Container Tag', style: TextStyle(fontSize: 12, color: UcoColors.mutedInk, fontWeight: FontWeight.w600)),
                  const SizedBox(height: 6),
                  InkWell(
                    onTap: _scanContainer,
                    borderRadius: BorderRadius.circular(18),
                    child: Container(
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: _selectedContainer != null ? UcoColors.charcoal : UcoColors.surfaceLow,
                        borderRadius: BorderRadius.circular(18),
                      ),
                      child: Row(
                        children: [
                          Container(
                            width: 38,
                            height: 38,
                            decoration: const BoxDecoration(color: UcoColors.lime, shape: BoxShape.circle),
                            child: const Icon(Icons.qr_code_scanner, color: UcoColors.ink, size: 20),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  _selectedContainer != null
                                      ? '${_selectedContainer!.qrCode} • ${_selectedContainer!.qualiplastTier}'
                                      : 'Scan Container QR (or Fallback)',
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(
                                    fontWeight: FontWeight.w700,
                                    fontSize: 14,
                                    color: _selectedContainer != null ? Colors.white : UcoColors.mutedInk,
                                  ),
                                ),
                                if (_scanMethod == 'manual_fallback')
                                  Text(
                                    'Manual Fallback: ${_fallbackReason ?? ''}',
                                    style: const TextStyle(fontSize: 11, color: UcoColors.amber),
                                  ),
                              ],
                            ),
                          ),
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                            decoration: BoxDecoration(
                              color: _selectedContainer != null ? UcoColors.charcoalSurface : UcoColors.card,
                              borderRadius: BorderRadius.circular(999),
                            ),
                            child: Text(
                              _selectedContainer != null ? 'Rescan' : 'Scan',
                              style: TextStyle(
                                fontSize: 11,
                                fontWeight: FontWeight.w700,
                                color: _selectedContainer != null ? UcoColors.lime : UcoColors.ink,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                  if (lowGpsAccuracy) ...[
                    const SizedBox(height: 8),
                    Container(
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: const Color(0xFFFEF3C7),
                        borderRadius: BorderRadius.circular(12),
                      ),
                      child: Text(
                        'Low GPS Accuracy (±${_gpsPosition!.accuracy.toStringAsFixed(0)}m > 100m). Pickup will be flagged for review.',
                        style: const TextStyle(fontSize: 11, color: Color(0xFF92400E), fontWeight: FontWeight.w600),
                      ),
                    ),
                  ],
                  const SizedBox(height: 12),
                  const Text('Handling Mode *', style: TextStyle(fontSize: 12, color: UcoColors.mutedInk, fontWeight: FontWeight.w600)),
                  const SizedBox(height: 6),
                  Wrap(
                    spacing: 8,
                    children: [
                      _choiceChip('Swap Full Can', 'swap', _handlingMode, (v) => setState(() => _handlingMode = v)),
                      _choiceChip('Pour Into Tank', 'pour', _handlingMode, (v) => setState(() => _handlingMode = v)),
                    ],
                  ),
                  if (swapBlocked) ...[
                    const SizedBox(height: 8),
                    Container(
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: const Color(0xFFFFDAD6),
                        borderRadius: BorderRadius.circular(12),
                      ),
                      child: Text(
                        'Blocked: ${_selectedContainer!.qrCode} is already Collected (In Transit). Switch to Pour mode or scan a different container.',
                        style: const TextStyle(fontSize: 11, color: UcoColors.danger, fontWeight: FontWeight.w700),
                      ),
                    ),
                  ],
                  if (containerMismatch) ...[
                    const SizedBox(height: 8),
                    Container(
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: const Color(0xFFFEF3C7),
                        borderRadius: BorderRadius.circular(12),
                      ),
                      child: const Text(
                        'Warning: This container QR is assigned to a different vendor. Saving will flag for admin review.',
                        style: TextStyle(fontSize: 11, color: Color(0xFF92400E), fontWeight: FontWeight.w600),
                      ),
                    ),
                  ],
                ],
              ),
            ),
            const SizedBox(height: 14),

            // Section 2: Volume & Field Quality
            _SectionCard(
              title: 'Volume & Field Quality',
              trailing: const CircleAvatar(radius: 4, backgroundColor: UcoColors.lime),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text(
                        _volumeInKg ? 'Weight (kg) *' : 'Volume (Liters) *',
                        style: const TextStyle(fontSize: 12, color: UcoColors.mutedInk, fontWeight: FontWeight.w600),
                      ),
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          _unitToggle('Liters', !_volumeInKg, () => setState(() => _volumeInKg = false)),
                          const SizedBox(width: 6),
                          _unitToggle('kg', _volumeInKg, () => setState(() => _volumeInKg = true)),
                        ],
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),
                  TextFormField(
                    controller: _volumeCtrl,
                    onChanged: (_) => setState(() {}),
                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                    style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800),
                    decoration: InputDecoration(
                      hintText: _volumeInKg ? '0.0 kg' : '0.0 L',
                      suffixText: _volumeInKg ? 'kg' : 'Liters',
                    ),
                    validator: (v) {
                      final raw = parseLocalizedDouble(v ?? '');
                      if (raw == null) return 'Enter valid value >= 0.1';
                      final l = _volumeInKg ? ucoLitersFromKg(raw, _density) : raw;
                      if (l < 0.1) return 'Minimum volume is 0.1 L';
                      if (_selectedContainer != null &&
                          _selectedContainer!.capacityLiters > 0 &&
                          l > _selectedContainer!.capacityLiters) {
                        return 'Exceeds ${_selectedContainer!.capacityLiters.toStringAsFixed(0)}L cap';
                      }
                      return null;
                    },
                  ),
                  const SizedBox(height: 6),
                  Text(
                    _conversionPreview(),
                    style: const TextStyle(fontSize: 11, color: UcoColors.limeDeep, fontWeight: FontWeight.w600),
                  ),
                  if (containerOverload) ...[
                    const SizedBox(height: 8),
                    Container(
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: const Color(0xFFFFDAD6),
                        borderRadius: BorderRadius.circular(12),
                      ),
                      child: Text(
                        'Blocked: ${parsedLiters.toStringAsFixed(1)} L exceeds ${_selectedContainer!.qrCode} capacity (${_selectedContainer!.capacityLiters.toStringAsFixed(0)} L). Split across containers.',
                        style: const TextStyle(fontSize: 11, color: UcoColors.danger, fontWeight: FontWeight.w700),
                      ),
                    ),
                  ],
                  const SizedBox(height: 14),
                  const Text('Testing Device *', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
                  const SizedBox(height: 8),
                  Wrap(
                    spacing: 8,
                    children: [
                      _choiceChip('Colorimetric Kit', 'colorimetric_kit', _deviceType, (v) => setState(() => _deviceType = v)),
                      _choiceChip('Testo', 'testo', _deviceType, (v) => setState(() => _deviceType = v)),
                      _choiceChip('Ebro', 'ebro', _deviceType, (v) => setState(() => _deviceType = v)),
                    ],
                  ),
                  const SizedBox(height: 14),
                  Row(
                    children: [
                      Expanded(
                        child: TextFormField(
                          controller: _ffaCtrl,
                          keyboardType: const TextInputType.numberWithOptions(decimal: true),
                          decoration: const InputDecoration(labelText: 'Field FFA %', suffixText: '%'),
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: TextFormField(
                          controller: _miuCtrl,
                          keyboardType: const TextInputType.numberWithOptions(decimal: true),
                          decoration: const InputDecoration(labelText: 'MIU % (Opt.)', suffixText: '%'),
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(height: 14),

            // Section 3: Live Camera Only Photos (including Weighbridge Ticket)
            _SectionCard(
              title: 'Live Camera Evidence',
              trailing: Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                decoration: BoxDecoration(
                  color: UcoColors.lime,
                  borderRadius: BorderRadius.circular(999),
                ),
                child: const Text('Min 1 Required', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: UcoColors.ink)),
              ),
              child: Column(
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: _PhotoCaptureTile(
                          label: 'Pickup Photo',
                          photo: _pickupPhoto,
                          onTap: () => _capturePhoto('pickup_evidence'),
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: _PhotoCaptureTile(
                          label: 'FFA Reading',
                          photo: _ffaPhoto,
                          onTap: () => _capturePhoto('ffa_reading'),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 10),
                  _PhotoCaptureTile(
                    label: 'Weighbridge Ticket (Optional)',
                    photo: _weighbridgePhoto,
                    height: 92,
                    onTap: () => _capturePhoto('weighbridge_ticket'),
                  ),
                  const SizedBox(height: 10),
                  TextFormField(
                    controller: _weighbridgeKgCtrl,
                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                    decoration: InputDecoration(
                      labelText: _weighbridgePhoto != null
                          ? 'Weighbridge Ticket Weight (kg) *'
                          : 'Weighbridge Weight (kg - Opt.)',
                      suffixText: 'kg',
                    ),
                    validator: (v) {
                      final txt = (v ?? '').trim();
                      if (_weighbridgePhoto != null && txt.isEmpty) {
                        return 'Required when weighbridge ticket photo is attached';
                      }
                      if (txt.isNotEmpty) {
                        final parsed = parseLocalizedDouble(txt);
                        if (parsed == null || parsed <= 0) {
                          return 'Enter valid kg > 0';
                        }
                      }
                      return null;
                    },
                  ),
                ],
              ),
            ),
            const SizedBox(height: 14),

            // Section 4: Payment & Vendor Receipt
            _SectionCard(
              title: 'Payment & Vendor Receipt',
              trailing: const Text('Vendor Receipt', style: TextStyle(fontSize: 11, color: UcoColors.mutedInk, fontWeight: FontWeight.w600)),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  TextFormField(
                    controller: _paymentAmountCtrl,
                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                    decoration: const InputDecoration(
                      labelText: 'Amount Paid to Vendor',
                      prefixIcon: Icon(Icons.payments_outlined, color: UcoColors.mutedInk),
                    ),
                  ),
                  const SizedBox(height: 12),
                  Wrap(
                    spacing: 8,
                    children: [
                      _choiceChip('Cash', 'cash', _paymentMethod, (v) => setState(() => _paymentMethod = v)),
                      _choiceChip('Mobile Pay', 'momo', _paymentMethod, (v) => setState(() => _paymentMethod = v)),
                      _choiceChip('Credit', 'credit', _paymentMethod, (v) => setState(() => _paymentMethod = v)),
                      _choiceChip('Bank', 'bank', _paymentMethod, (v) => setState(() => _paymentMethod = v)),
                    ],
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _paymentRefCtrl,
                    decoration: const InputDecoration(labelText: 'Payment Reference (Optional)'),
                  ),
                  const SizedBox(height: 12),
                  const Text('Confirmation Receipt Channel', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
                  const SizedBox(height: 6),
                  Wrap(
                    spacing: 8,
                    children: [
                      _choiceChip('WhatsApp', 'whatsapp', _receiptChannel, (v) => setState(() => _receiptChannel = v)),
                      _choiceChip('SMS', 'sms', _receiptChannel, (v) => setState(() => _receiptChannel = v)),
                      _choiceChip('Digital', 'digital', _receiptChannel, (v) => setState(() => _receiptChannel = v)),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(height: 14),

            // Section 5: Trip Cost Inputs (Optional Phase 1 Unit Economics)
            _SectionCard(
              title: 'Trip & Cost Inputs (Optional)',
              trailing: const Text('Economics', style: TextStyle(fontSize: 11, color: UcoColors.mutedInk, fontWeight: FontWeight.w600)),
              child: Row(
                children: [
                  Expanded(
                    child: TextFormField(
                      controller: _distanceCtrl,
                      keyboardType: const TextInputType.numberWithOptions(decimal: true),
                      decoration: const InputDecoration(labelText: 'Dist (km)'),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: TextFormField(
                      controller: _fuelCostCtrl,
                      keyboardType: const TextInputType.numberWithOptions(decimal: true),
                      decoration: const InputDecoration(labelText: 'Fuel Cost'),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: TextFormField(
                      controller: _collectorPayCtrl,
                      keyboardType: const TextInputType.numberWithOptions(decimal: true),
                      decoration: const InputDecoration(labelText: 'Collector Pay'),
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(18, 8, 18, 14),
          child: InkWell(
            onTap: _saving ? null : _saveCollection,
            borderRadius: BorderRadius.circular(999),
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 22, vertical: 12),
              decoration: BoxDecoration(
                gradient: UcoColors.heroGradient,
                borderRadius: BorderRadius.circular(999),
                boxShadow: UcoColors.softCardShadow,
              ),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    _saving ? 'Saving Offline...' : 'Save Collection (Offline Ready)',
                    style: const TextStyle(color: Colors.white, fontSize: 15, fontWeight: FontWeight.w700),
                  ),
                  Container(
                    width: 36,
                    height: 36,
                    decoration: const BoxDecoration(color: UcoColors.lime, shape: BoxShape.circle),
                    child: const Icon(Icons.check, color: UcoColors.ink),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _complianceChip(String text, Color bg) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(999)),
      child: Text(text, style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w700, color: UcoColors.ink)),
    );
  }

  Widget _unitToggle(String label, bool active, VoidCallback onTap) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(999),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
        decoration: BoxDecoration(
          color: active ? UcoColors.charcoal : UcoColors.surfaceLow,
          borderRadius: BorderRadius.circular(999),
        ),
        child: Text(
          label,
          style: TextStyle(
            fontSize: 11,
            fontWeight: FontWeight.w700,
            color: active ? UcoColors.lime : UcoColors.mutedInk,
          ),
        ),
      ),
    );
  }

  Widget _choiceChip(String label, String value, String current, ValueChanged<String> onSelect) {
    final active = value == current;
    return ChoiceChip(
      label: Text(label),
      selected: active,
      selectedColor: UcoColors.charcoal,
      backgroundColor: UcoColors.surfaceLow,
      labelStyle: TextStyle(
        color: active ? UcoColors.lime : UcoColors.ink,
        fontWeight: FontWeight.w600,
        fontSize: 12,
      ),
      shape: const StadiumBorder(),
      side: BorderSide.none,
      onSelected: (_) => onSelect(value),
    );
  }
}

class _SectionCard extends StatelessWidget {
  final String title;
  final Widget child;
  final Widget? trailing;

  const _SectionCard({required this.title, required this.child, this.trailing});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        color: UcoColors.card,
        borderRadius: BorderRadius.circular(24),
        boxShadow: UcoColors.softCardShadow,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(title, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w800)),
              ?trailing,
            ],
          ),
          const SizedBox(height: 12),
          child,
        ],
      ),
    );
  }
}

class _PhotoCaptureTile extends StatelessWidget {
  final String label;
  final CapturedPhoto? photo;
  final VoidCallback onTap;
  final double height;

  const _PhotoCaptureTile({
    required this.label,
    required this.photo,
    required this.onTap,
    this.height = 120,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(18),
      child: Container(
        height: height,
        width: double.infinity,
        decoration: BoxDecoration(
          color: UcoColors.surfaceLow,
          borderRadius: BorderRadius.circular(18),
          border: Border.all(color: photo != null ? UcoColors.lime : UcoColors.border, width: 1.5),
        ),
        child: photo != null
            ? ClipRRect(
                borderRadius: BorderRadius.circular(16),
                child: Stack(
                  fit: StackFit.expand,
                  children: [
                    Image.file(File(photo!.localPath), fit: BoxFit.cover),
                    Positioned(
                      bottom: 6,
                      left: 6,
                      right: 6,
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                        decoration: BoxDecoration(
                          color: UcoColors.charcoal.withValues(alpha: 0.85),
                          borderRadius: BorderRadius.circular(999),
                        ),
                        child: Text(
                          '$label • Retake',
                          textAlign: TextAlign.center,
                          style: const TextStyle(color: UcoColors.lime, fontSize: 10, fontWeight: FontWeight.w700),
                        ),
                      ),
                    ),
                  ],
                ),
              )
            : Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  const CircleAvatar(
                    radius: 18,
                    backgroundColor: UcoColors.charcoal,
                    child: Icon(Icons.photo_camera, color: UcoColors.lime, size: 18),
                  ),
                  const SizedBox(height: 6),
                  Text(label, textAlign: TextAlign.center, style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700)),
                  const Text('Camera only', style: TextStyle(fontSize: 10, color: UcoColors.mutedInk)),
                ],
              ),
      ),
    );
  }
}
