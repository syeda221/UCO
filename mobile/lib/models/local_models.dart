double ucoKgFromLiters(double liters, [double density = 0.92]) => liters * density;
double ucoLitersFromKg(double kg, [double density = 0.92]) => kg / (density > 0 ? density : 0.92);

double? parseLocalizedDouble(String raw) {
  final normalized = raw.trim().replaceAll(',', '.');
  if (normalized.isEmpty) return null;
  return double.tryParse(normalized);
}

class LocalVendor {
  final int id;
  final String vendorCode;
  final String name;
  final String tier;
  final String? address;
  final String? areaZone;
  final int? assignedCollectorId;
  final double gpsLat;
  final double gpsLng;
  final String mouStatus;
  final String? mouExpiryDate;
  final String? qualiplastTier;
  final double? expectedMonthlyVolume;
  final String expectedVolumeUnit;
  final bool produces10PlusTonnesMonthly;
  final bool hasAnimalOrigin;
  final String isccDeclarationStatus;
  final String? isccExpiryDate;
  final String? primaryPhone;

  const LocalVendor({
    required this.id,
    required this.vendorCode,
    required this.name,
    required this.tier,
    this.address,
    this.areaZone,
    this.assignedCollectorId,
    required this.gpsLat,
    required this.gpsLng,
    required this.mouStatus,
    this.mouExpiryDate,
    this.qualiplastTier,
    this.expectedMonthlyVolume,
    this.expectedVolumeUnit = 'liters',
    this.produces10PlusTonnesMonthly = false,
    this.hasAnimalOrigin = false,
    this.isccDeclarationStatus = 'none',
    this.isccExpiryDate,
    this.primaryPhone,
  });

  bool get isMouExpired =>
      mouStatus == 'expired' || _isDatePast(mouExpiryDate);

  bool get isIsccExpired =>
      isccDeclarationStatus == 'expired' || _isDatePast(isccExpiryDate);

  bool get isComplianceExpired => isMouExpired || isIsccExpired;

  static bool _isDatePast(String? rawDate) {
    if (rawDate == null || rawDate.trim().isEmpty) return false;
    final parsed = DateTime.tryParse(rawDate.trim());
    if (parsed == null) return false;
    final today = DateTime.now().toUtc();
    final todayDate = DateTime.utc(today.year, today.month, today.day);
    final expDate = DateTime.utc(parsed.year, parsed.month, parsed.day);
    return expDate.isBefore(todayDate);
  }

  static bool _parseBool(dynamic val) => val == true || val == 1 || val == '1';

  factory LocalVendor.fromApi(Map<String, dynamic> json) => LocalVendor(
        id: json['id'] as int,
        vendorCode: json['vendor_code'] as String,
        name: json['name'] as String,
        tier: json['tier'] as String,
        address: json['address'] as String?,
        areaZone: json['area_zone'] as String?,
        assignedCollectorId: (json['assigned_collector_id'] as num?)?.toInt(),
        gpsLat: (json['gps_lat'] as num).toDouble(),
        gpsLng: (json['gps_lng'] as num).toDouble(),
        mouStatus: (json['mou_status'] as String?) ?? 'none',
        mouExpiryDate: json['mou_expiry_date']?.toString(),
        qualiplastTier: json['qualiplast_tier'] as String?,
        expectedMonthlyVolume: (json['expected_monthly_volume'] as num?)?.toDouble(),
        expectedVolumeUnit: (json['expected_volume_unit'] as String?) ?? 'liters',
        produces10PlusTonnesMonthly: _parseBool(json['produces_10_plus_tonnes_monthly']),
        hasAnimalOrigin: _parseBool(json['has_animal_origin']),
        isccDeclarationStatus: (json['iscc_declaration_status'] as String?) ?? 'none',
        isccExpiryDate: json['iscc_expiry_date']?.toString(),
        primaryPhone: json['primary_phone']?.toString(),
      );

  factory LocalVendor.fromDb(Map<String, dynamic> row) => LocalVendor(
        id: row['id'] as int,
        vendorCode: row['vendor_code'] as String,
        name: row['name'] as String,
        tier: row['tier'] as String,
        address: row['address'] as String?,
        areaZone: row['area_zone'] as String?,
        assignedCollectorId: (row['assigned_collector_id'] as num?)?.toInt(),
        gpsLat: (row['gps_lat'] as num).toDouble(),
        gpsLng: (row['gps_lng'] as num).toDouble(),
        mouStatus: (row['mou_status'] as String?) ?? 'none',
        mouExpiryDate: row['mou_expiry_date'] as String?,
        qualiplastTier: row['qualiplast_tier'] as String?,
        expectedMonthlyVolume: (row['expected_monthly_volume'] as num?)?.toDouble(),
        expectedVolumeUnit: (row['expected_volume_unit'] as String?) ?? 'liters',
        produces10PlusTonnesMonthly: _parseBool(row['produces_10_plus_tonnes_monthly']),
        hasAnimalOrigin: _parseBool(row['has_animal_origin']),
        isccDeclarationStatus: (row['iscc_declaration_status'] as String?) ?? 'none',
        isccExpiryDate: row['iscc_expiry_date'] as String?,
        primaryPhone: row['primary_phone'] as String?,
      );

  Map<String, dynamic> toDb() => {
        'id': id,
        'vendor_code': vendorCode,
        'name': name,
        'tier': tier,
        'address': address,
        'area_zone': areaZone,
        'assigned_collector_id': assignedCollectorId,
        'gps_lat': gpsLat,
        'gps_lng': gpsLng,
        'mou_status': mouStatus,
        'mou_expiry_date': mouExpiryDate,
        'qualiplast_tier': qualiplastTier,
        'expected_monthly_volume': expectedMonthlyVolume,
        'expected_volume_unit': expectedVolumeUnit,
        'produces_10_plus_tonnes_monthly': produces10PlusTonnesMonthly ? 1 : 0,
        'has_animal_origin': hasAnimalOrigin ? 1 : 0,
        'iscc_declaration_status': isccDeclarationStatus,
        'iscc_expiry_date': isccExpiryDate,
        'primary_phone': primaryPhone,
      };
}

class ServerCollectionSummary {
  final int id;
  final String clientEventUuid;
  final String vendorName;
  final String vendorTier;
  final String containerQrCode;
  final String containerTier;
  final String scanMethod;
  final String handlingMode;
  final String? fallbackReason;
  final String collectedAt;
  final String? syncedAt;
  final double gpsLat;
  final double gpsLng;
  final double? gpsAccuracyMeters;
  final double volumeLiters;
  final double densityUsed;
  final double volumeKg;
  final double? weighbridgeKg;
  final double? fieldFfaPercent;
  final double? fieldMiuPercent;
  final String fieldDeviceType;
  final double paymentAmount;
  final String paymentMethod;
  final String? paymentReference;
  final double? collectorPay;
  final double? fuelTripCost;
  final double? tripDistanceKm;
  final String? receiptChannel;
  final bool gpsMismatchFlag;
  final bool gpsLowAccuracyFlag;
  final bool containerMismatchFlag;
  final bool containerOverloadFlag;
  final bool inactiveContainerFlag;
  final bool inactiveVendorFlag;
  final bool volumeAboveExpectedFlag;
  final bool weighbridgeMismatchFlag;
  final String? confirmationStatus;
  final String? confirmationUrl;
  final int photosCount;

  const ServerCollectionSummary({
    required this.id,
    required this.clientEventUuid,
    required this.vendorName,
    required this.vendorTier,
    required this.containerQrCode,
    this.containerTier = '',
    this.scanMethod = 'qr_scan',
    this.handlingMode = 'swap',
    this.fallbackReason,
    required this.collectedAt,
    this.syncedAt,
    this.gpsLat = 0.0,
    this.gpsLng = 0.0,
    this.gpsAccuracyMeters,
    required this.volumeLiters,
    this.densityUsed = 0.92,
    required this.volumeKg,
    this.weighbridgeKg,
    this.fieldFfaPercent,
    this.fieldMiuPercent,
    required this.fieldDeviceType,
    required this.paymentAmount,
    required this.paymentMethod,
    this.paymentReference,
    this.collectorPay,
    this.fuelTripCost,
    this.tripDistanceKm,
    this.receiptChannel,
    this.gpsMismatchFlag = false,
    this.gpsLowAccuracyFlag = false,
    this.containerMismatchFlag = false,
    this.containerOverloadFlag = false,
    this.inactiveContainerFlag = false,
    this.inactiveVendorFlag = false,
    this.volumeAboveExpectedFlag = false,
    this.weighbridgeMismatchFlag = false,
    this.confirmationStatus,
    this.confirmationUrl,
    required this.photosCount,
  });

  factory ServerCollectionSummary.fromApi(Map<String, dynamic> json) {
    final vendor = json['vendor'] is Map ? Map<String, dynamic>.from(json['vendor'] as Map) : <String, dynamic>{};
    final container = json['container'] is Map ? Map<String, dynamic>.from(json['container'] as Map) : <String, dynamic>{};
    final liters = ((json['volume_liters'] as num?) ?? 0).toDouble();
    final density = ((json['density_used'] as num?) ?? 0.92).toDouble();
    return ServerCollectionSummary(
      id: (json['id'] as num).toInt(),
      clientEventUuid: (json['client_event_uuid'] as String?) ?? '',
      vendorName: (vendor['name'] as String?) ?? 'Vendor',
      vendorTier: (vendor['tier'] as String?) ?? 'restaurant',
      containerQrCode: (container['qr_code'] as String?) ?? '-',
      containerTier: (container['qualiplast_tier'] as String?) ?? '',
      scanMethod: (json['scan_method'] as String?) ?? 'qr_scan',
      handlingMode: (json['handling_mode'] as String?) ?? 'swap',
      fallbackReason: json['fallback_reason'] as String?,
      collectedAt: (json['collected_at'] as String?) ?? '',
      syncedAt: json['synced_at'] as String?,
      gpsLat: ((json['gps_lat'] as num?) ?? 0).toDouble(),
      gpsLng: ((json['gps_lng'] as num?) ?? 0).toDouble(),
      gpsAccuracyMeters: (json['gps_accuracy_meters'] as num?)?.toDouble(),
      volumeLiters: liters,
      densityUsed: density,
      volumeKg: ((json['volume_kg'] as num?) ?? ucoKgFromLiters(liters, density)).toDouble(),
      weighbridgeKg: (json['weighbridge_kg'] as num?)?.toDouble(),
      fieldFfaPercent: (json['field_ffa_percent'] as num?)?.toDouble(),
      fieldMiuPercent: (json['field_miu_percent'] as num?)?.toDouble(),
      fieldDeviceType: (json['field_device_type'] as String?) ?? 'colorimetric_kit',
      paymentAmount: ((json['payment_amount'] as num?) ?? 0).toDouble(),
      paymentMethod: (json['payment_method'] as String?) ?? 'cash',
      paymentReference: json['payment_reference'] as String?,
      collectorPay: (json['collector_pay'] as num?)?.toDouble(),
      fuelTripCost: (json['fuel_trip_cost'] as num?)?.toDouble(),
      tripDistanceKm: (json['trip_distance_km'] as num?)?.toDouble(),
      receiptChannel: json['receipt_channel'] as String?,
      gpsMismatchFlag: json['gps_mismatch_flag'] == true || json['gps_mismatch_flag'] == 1,
      gpsLowAccuracyFlag: json['gps_low_accuracy_flag'] == true || json['gps_low_accuracy_flag'] == 1,
      containerMismatchFlag: json['container_mismatch_flag'] == true || json['container_mismatch_flag'] == 1,
      containerOverloadFlag: json['container_overload_flag'] == true || json['container_overload_flag'] == 1,
      inactiveContainerFlag: json['inactive_container_flag'] == true || json['inactive_container_flag'] == 1,
      inactiveVendorFlag: json['inactive_vendor_flag'] == true || json['inactive_vendor_flag'] == 1,
      volumeAboveExpectedFlag: json['volume_above_expected_flag'] == true || json['volume_above_expected_flag'] == 1,
      weighbridgeMismatchFlag: json['weighbridge_mismatch_flag'] == true || json['weighbridge_mismatch_flag'] == 1,
      confirmationStatus: json['confirmation_status'] as String?,
      confirmationUrl: json['confirmation_url'] as String?,
      photosCount: ((json['photos_count'] as num?) ?? 0).toInt(),
    );
  }

  OfflineCollection toReadOnlyCollection() => OfflineCollection(
        clientEventUuid: clientEventUuid,
        vendorId: 0,
        vendorName: vendorName,
        vendorTier: vendorTier,
        containerId: 0,
        containerQrCode: containerQrCode,
        containerTier: containerTier,
        scanMethod: scanMethod,
        handlingMode: handlingMode,
        fallbackReason: fallbackReason,
        collectedAt: collectedAt,
        gpsLat: gpsLat,
        gpsLng: gpsLng,
        gpsAccuracyMeters: gpsAccuracyMeters,
        volumeLiters: volumeLiters,
        densityUsed: densityUsed,
        weighbridgeKg: weighbridgeKg,
        fieldFfaPercent: fieldFfaPercent,
        fieldMiuPercent: fieldMiuPercent,
        fieldDeviceType: fieldDeviceType,
        paymentAmount: paymentAmount,
        paymentMethod: paymentMethod,
        paymentReference: paymentReference,
        collectorPay: collectorPay,
        fuelTripCost: fuelTripCost,
        tripDistanceKm: tripDistanceKm,
        receiptChannel: receiptChannel,
        syncStatus: 'completed',
        syncedAt: syncedAt,
        serverEventId: id,
        gpsMismatchFlag: gpsMismatchFlag,
        gpsLowAccuracyFlag: gpsLowAccuracyFlag,
        containerMismatchFlag: containerMismatchFlag,
        containerOverloadFlag: containerOverloadFlag,
        inactiveContainerFlag: inactiveContainerFlag,
        inactiveVendorFlag: inactiveVendorFlag,
        volumeAboveExpectedFlag: volumeAboveExpectedFlag,
        weighbridgeMismatchFlag: weighbridgeMismatchFlag,
        confirmationStatus: confirmationStatus,
        confirmationUrl: confirmationUrl,
      );
}

class LocalContainer {
  final int id;
  final String qrCode;
  final String qualiplastTier;
  final double capacityLiters;
  final int? assignedVendorId;
  final String status;
  final String custodyState;

  const LocalContainer({
    required this.id,
    required this.qrCode,
    required this.qualiplastTier,
    required this.capacityLiters,
    this.assignedVendorId,
    required this.status,
    this.custodyState = 'at_vendor',
  });

  factory LocalContainer.fromApi(Map<String, dynamic> json) => LocalContainer(
        id: json['id'] as int,
        qrCode: json['qr_code'] as String,
        qualiplastTier: json['qualiplast_tier'] as String,
        capacityLiters: (json['capacity_liters'] as num).toDouble(),
        assignedVendorId: json['assigned_vendor_id'] as int?,
        status: (json['status'] as String?) ?? 'active',
        custodyState: (json['custody_state'] as String?) ?? 'at_vendor',
      );

  factory LocalContainer.fromDb(Map<String, dynamic> row) => LocalContainer(
        id: row['id'] as int,
        qrCode: row['qr_code'] as String,
        qualiplastTier: row['qualiplast_tier'] as String,
        capacityLiters: (row['capacity_liters'] as num).toDouble(),
        assignedVendorId: row['assigned_vendor_id'] as int?,
        status: (row['status'] as String?) ?? 'active',
        custodyState: (row['custody_state'] as String?) ?? 'at_vendor',
      );

  Map<String, dynamic> toDb() => {
        'id': id,
        'qr_code': qrCode,
        'qualiplast_tier': qualiplastTier,
        'capacity_liters': capacityLiters,
        'assigned_vendor_id': assignedVendorId,
        'status': status,
        'custody_state': custodyState,
      };
}

class LocalDailyTrip {
  final int? id;
  final int? collectorId;
  final String tripDate;
  final double totalDistanceKm;
  final double fuelTripCost;
  final double collectorPay;
  final String? notes;
  final String syncStatus;

  const LocalDailyTrip({
    this.id,
    this.collectorId,
    required this.tripDate,
    this.totalDistanceKm = 0,
    this.fuelTripCost = 0,
    this.collectorPay = 0,
    this.notes,
    this.syncStatus = 'pending',
  });

  factory LocalDailyTrip.fromDb(Map<String, dynamic> row) => LocalDailyTrip(
        id: row['id'] as int?,
        collectorId: (row['collector_id'] as num?)?.toInt(),
        tripDate: row['trip_date'] as String,
        totalDistanceKm: ((row['total_distance_km'] as num?) ?? 0).toDouble(),
        fuelTripCost: ((row['fuel_trip_cost'] as num?) ?? 0).toDouble(),
        collectorPay: ((row['collector_pay'] as num?) ?? 0).toDouble(),
        notes: row['notes'] as String?,
        syncStatus: (row['sync_status'] as String?) ?? 'pending',
      );

  Map<String, dynamic> toDb() => {
        if (id != null) 'id': id,
        'collector_id': collectorId,
        'trip_date': tripDate,
        'total_distance_km': totalDistanceKm,
        'fuel_trip_cost': fuelTripCost,
        'collector_pay': collectorPay,
        'notes': notes,
        'sync_status': syncStatus,
      };

  Map<String, dynamic> toSyncPayload() => {
        'trip_date': tripDate,
        'total_distance_km': totalDistanceKm,
        'fuel_trip_cost': fuelTripCost,
        'collector_pay': collectorPay,
        if (notes != null && notes!.isNotEmpty) 'notes': notes,
      };
}

class OfflinePhoto {
  final int? id;
  final String clientEventUuid;
  final String photoType; // pickup_evidence | ffa_reading | weighbridge_ticket
  final String localFilePath;
  final String sha256Hash;
  final String capturedAt;
  final String uploadStatus; // pending | uploaded | failed
  final String? errorMessage;

  const OfflinePhoto({
    this.id,
    required this.clientEventUuid,
    required this.photoType,
    required this.localFilePath,
    required this.sha256Hash,
    required this.capturedAt,
    this.uploadStatus = 'pending',
    this.errorMessage,
  });

  factory OfflinePhoto.fromDb(Map<String, dynamic> row) => OfflinePhoto(
        id: row['id'] as int?,
        clientEventUuid: row['client_event_uuid'] as String,
        photoType: row['photo_type'] as String,
        localFilePath: row['local_file_path'] as String,
        sha256Hash: row['sha256_hash'] as String,
        capturedAt: row['captured_at'] as String,
        uploadStatus: row['upload_status'] as String,
        errorMessage: row['error_message'] as String?,
      );

  Map<String, dynamic> toDb() => {
        if (id != null) 'id': id,
        'client_event_uuid': clientEventUuid,
        'photo_type': photoType,
        'local_file_path': localFilePath,
        'sha256_hash': sha256Hash,
        'captured_at': capturedAt,
        'upload_status': uploadStatus,
        'error_message': errorMessage,
      };
}

class OfflineCollection {
  final String clientEventUuid;
  final int? collectorId;
  final int vendorId;
  final String vendorName;
  final String vendorTier;
  final int containerId;
  final String containerQrCode;
  final String containerTier;
  final String scanMethod;
  final String handlingMode;
  final String? fallbackReason;
  final String collectedAt;
  final double gpsLat;
  final double gpsLng;
  final double? gpsAccuracyMeters;
  final bool gpsIsMocked;
  final double volumeLiters;
  final double densityUsed;
  final double? weighbridgeKg;
  final double? fieldFfaPercent;
  final double? fieldMiuPercent;
  final String fieldDeviceType;
  final double paymentAmount;
  final String paymentMethod;
  final String? paymentReference;
  final double? collectorPay;
  final double? fuelTripCost;
  final double? tripDistanceKm;
  final String? receiptChannel;
  final String syncStatus; // pending_event | event_synced | completed | failed
  final String? syncError;
  final String? syncedAt;
  final int? serverEventId;
  final bool gpsMismatchFlag;
  final bool gpsLowAccuracyFlag;
  final bool containerMismatchFlag;
  final bool containerOverloadFlag;
  final bool inactiveContainerFlag;
  final bool inactiveVendorFlag;
  final bool volumeAboveExpectedFlag;
  final bool weighbridgeMismatchFlag;
  final String? confirmationStatus;
  final String? confirmationUrl;
  final List<OfflinePhoto> photos;

  const OfflineCollection({
    required this.clientEventUuid,
    this.collectorId,
    required this.vendorId,
    required this.vendorName,
    required this.vendorTier,
    required this.containerId,
    required this.containerQrCode,
    required this.containerTier,
    required this.scanMethod,
    this.handlingMode = 'swap',
    this.fallbackReason,
    required this.collectedAt,
    required this.gpsLat,
    required this.gpsLng,
    this.gpsAccuracyMeters,
    this.gpsIsMocked = false,
    required this.volumeLiters,
    this.densityUsed = 0.92,
    this.weighbridgeKg,
    this.fieldFfaPercent,
    this.fieldMiuPercent,
    required this.fieldDeviceType,
    required this.paymentAmount,
    required this.paymentMethod,
    this.paymentReference,
    this.collectorPay,
    this.fuelTripCost,
    this.tripDistanceKm,
    this.receiptChannel,
    this.syncStatus = 'pending_event',
    this.syncError,
    this.syncedAt,
    this.serverEventId,
    this.gpsMismatchFlag = false,
    this.gpsLowAccuracyFlag = false,
    this.containerMismatchFlag = false,
    this.containerOverloadFlag = false,
    this.inactiveContainerFlag = false,
    this.inactiveVendorFlag = false,
    this.volumeAboveExpectedFlag = false,
    this.weighbridgeMismatchFlag = false,
    this.confirmationStatus,
    this.confirmationUrl,
    this.photos = const [],
  });

  factory OfflineCollection.fromDb(
    Map<String, dynamic> row, {
    List<OfflinePhoto> photos = const [],
  }) =>
      OfflineCollection(
        clientEventUuid: row['client_event_uuid'] as String,
        collectorId: (row['collector_id'] as num?)?.toInt(),
        vendorId: row['vendor_id'] as int,
        vendorName: row['vendor_name'] as String,
        vendorTier: row['vendor_tier'] as String,
        containerId: row['container_id'] as int,
        containerQrCode: row['container_qr_code'] as String,
        containerTier: row['container_tier'] as String,
        scanMethod: row['scan_method'] as String,
        handlingMode: (row['handling_mode'] as String?) ?? 'swap',
        fallbackReason: row['fallback_reason'] as String?,
        collectedAt: row['collected_at'] as String,
        gpsLat: (row['gps_lat'] as num).toDouble(),
        gpsLng: (row['gps_lng'] as num).toDouble(),
        gpsAccuracyMeters: (row['gps_accuracy_meters'] as num?)?.toDouble(),
        gpsIsMocked: (row['gps_is_mocked'] as int? ?? 0) == 1,
        volumeLiters: (row['volume_liters'] as num).toDouble(),
        densityUsed: ((row['density_used'] as num?) ?? 0.92).toDouble(),
        weighbridgeKg: (row['weighbridge_kg'] as num?)?.toDouble(),
        fieldFfaPercent: (row['field_ffa_percent'] as num?)?.toDouble(),
        fieldMiuPercent: (row['field_miu_percent'] as num?)?.toDouble(),
        fieldDeviceType: row['field_device_type'] as String,
        paymentAmount: (row['payment_amount'] as num).toDouble(),
        paymentMethod: row['payment_method'] as String,
        paymentReference: row['payment_reference'] as String?,
        collectorPay: (row['collector_pay'] as num?)?.toDouble(),
        fuelTripCost: (row['fuel_trip_cost'] as num?)?.toDouble(),
        tripDistanceKm: (row['trip_distance_km'] as num?)?.toDouble(),
        receiptChannel: row['receipt_channel'] as String?,
        syncStatus: row['sync_status'] as String,
        syncError: row['sync_error'] as String?,
        syncedAt: row['synced_at'] as String?,
        serverEventId: row['server_event_id'] as int?,
        gpsMismatchFlag: (row['gps_mismatch_flag'] as int? ?? 0) == 1,
        gpsLowAccuracyFlag: (row['gps_low_accuracy_flag'] as int? ?? 0) == 1,
        containerMismatchFlag: (row['container_mismatch_flag'] as int? ?? 0) == 1,
        containerOverloadFlag: (row['container_overload_flag'] as int? ?? 0) == 1,
        inactiveContainerFlag: (row['inactive_container_flag'] as int? ?? 0) == 1,
        inactiveVendorFlag: (row['inactive_vendor_flag'] as int? ?? 0) == 1,
        volumeAboveExpectedFlag: (row['volume_above_expected_flag'] as int? ?? 0) == 1,
        weighbridgeMismatchFlag: (row['weighbridge_mismatch_flag'] as int? ?? 0) == 1,
        confirmationStatus: row['confirmation_status'] as String?,
        confirmationUrl: row['confirmation_url'] as String?,
        photos: photos,
      );

  Map<String, dynamic> toDb() => {
        'client_event_uuid': clientEventUuid,
        'collector_id': collectorId,
        'vendor_id': vendorId,
        'vendor_name': vendorName,
        'vendor_tier': vendorTier,
        'container_id': containerId,
        'container_qr_code': containerQrCode,
        'container_tier': containerTier,
        'scan_method': scanMethod,
        'handling_mode': handlingMode,
        'fallback_reason': fallbackReason,
        'collected_at': collectedAt,
        'gps_lat': gpsLat,
        'gps_lng': gpsLng,
        'gps_accuracy_meters': gpsAccuracyMeters,
        'gps_is_mocked': gpsIsMocked ? 1 : 0,
        'volume_liters': volumeLiters,
        'density_used': densityUsed,
        'weighbridge_kg': weighbridgeKg,
        'field_ffa_percent': fieldFfaPercent,
        'field_miu_percent': fieldMiuPercent,
        'field_device_type': fieldDeviceType,
        'payment_amount': paymentAmount,
        'payment_method': paymentMethod,
        'payment_reference': paymentReference,
        'collector_pay': collectorPay,
        'fuel_trip_cost': fuelTripCost,
        'trip_distance_km': tripDistanceKm,
        'receipt_channel': receiptChannel,
        'sync_status': syncStatus,
        'sync_error': syncError,
        'synced_at': syncedAt,
        'server_event_id': serverEventId,
        'gps_mismatch_flag': gpsMismatchFlag ? 1 : 0,
        'gps_low_accuracy_flag': gpsLowAccuracyFlag ? 1 : 0,
        'container_mismatch_flag': containerMismatchFlag ? 1 : 0,
        'container_overload_flag': containerOverloadFlag ? 1 : 0,
        'inactive_container_flag': inactiveContainerFlag ? 1 : 0,
        'inactive_vendor_flag': inactiveVendorFlag ? 1 : 0,
        'volume_above_expected_flag': volumeAboveExpectedFlag ? 1 : 0,
        'weighbridge_mismatch_flag': weighbridgeMismatchFlag ? 1 : 0,
        'confirmation_status': confirmationStatus,
        'confirmation_url': confirmationUrl,
      };

  Map<String, dynamic> toSyncPayload() => {
        'client_event_uuid': clientEventUuid,
        'vendor_id': vendorId,
        'container_id': containerId,
        'container_qr_code': containerQrCode,
        'scan_method': scanMethod,
        'handling_mode': handlingMode,
        'fallback_reason': fallbackReason,
        'collected_at': collectedAt,
        'gps_lat': gpsLat,
        'gps_lng': gpsLng,
        'gps_accuracy_meters': gpsAccuracyMeters,
        'gps_is_mocked': gpsIsMocked,
        'volume_liters': volumeLiters,
        if (weighbridgeKg != null) 'weighbridge_kg': weighbridgeKg,
        'field_ffa_percent': fieldFfaPercent,
        'field_miu_percent': fieldMiuPercent,
        'field_device_type': fieldDeviceType,
        'payment_amount': paymentAmount,
        'payment_method': paymentMethod,
        'payment_reference': paymentReference,
        if (collectorPay != null) 'collector_pay': collectorPay,
        if (fuelTripCost != null) 'fuel_trip_cost': fuelTripCost,
        if (tripDistanceKm != null) 'trip_distance_km': tripDistanceKm,
        if (receiptChannel != null) 'receipt_channel': receiptChannel,
      };
}
