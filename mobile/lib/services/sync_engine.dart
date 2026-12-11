import 'dart:async';
import 'dart:io';
import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:dio/dio.dart';
import 'package:flutter/widgets.dart';
import 'package:workmanager/workmanager.dart';
import '../core/config.dart';
import 'api_client.dart';
import 'local_database.dart';
import 'photo_service.dart';

const String ucoBackgroundSyncTask = 'uco_periodic_offline_sync';

@pragma('vm:entry-point')
void callbackDispatcher() {
  Workmanager().executeTask((task, inputData) async {
    WidgetsFlutterBinding.ensureInitialized();
    if (task == ucoBackgroundSyncTask) {
      try {
        final token = await AppConfig.getToken();
        if (token == null || token.isEmpty) return true;
        final res = await SyncEngine.instance.syncAllPending();
        if (res.authError != null) return true;
        return res.failedEvents == 0;
      } catch (_) {
        return false;
      }
    }
    return true;
  });
}

class SyncResult {
  final int syncedEvents;
  final int failedEvents;
  final String? authError;

  const SyncResult({
    required this.syncedEvents,
    required this.failedEvents,
    this.authError,
  });
}

class SyncEngine extends ChangeNotifier {
  SyncEngine({
    LocalDatabase? db,
    ApiClient? api,
    Future<int?> Function()? collectorIdProvider,
  })  : _db = db ?? LocalDatabase.instance,
        _api = api ?? ApiClient(),
        _collectorIdProvider = collectorIdProvider ?? AppConfig.getCollectorId;

  static final SyncEngine instance = SyncEngine();

  final LocalDatabase _db;
  final ApiClient _api;
  final Future<int?> Function() _collectorIdProvider;

  bool _isSyncing = false;
  bool _isOnline = true;
  String? _authBlockedMessage;
  StreamSubscription<List<ConnectivityResult>>? _connSub;

  bool get isSyncing => _isSyncing;
  bool get isOnline => _isOnline;
  String? get authBlockedMessage => _authBlockedMessage;

  Future<void> initMonitoring() async {
    await checkConnectivityAndSync();

    _connSub?.cancel();
    _connSub = Connectivity().onConnectivityChanged.listen((results) {
      final online = results.any((r) => r != ConnectivityResult.none);
      final cameBackOnline = !_isOnline && online;
      _isOnline = online;
      notifyListeners();

      if (cameBackOnline) {
        Future.delayed(const Duration(seconds: 1), () {
          if (_isOnline) {
            syncAllPending();
          }
        });
      } else if (online) {
        syncIfPending();
      }
    });
  }

  Future<void> checkConnectivityAndSync() async {
    try {
      final initial = await Connectivity().checkConnectivity();
      final online = initial.any((r) => r != ConnectivityResult.none);
      final changed = _isOnline != online;
      _isOnline = online;
      if (changed) notifyListeners();
      if (online) {
        await syncIfPending();
      }
    } catch (_) {}
  }

  Future<void> syncIfPending() async {
    if (_isSyncing || !_isOnline) return;
    try {
      final collectorId = await _collectorIdProvider();
      final pending = await _db.getCollections(onlyPending: true, collectorId: collectorId);
      final pendingTrips = await _db.getPendingTrips(collectorId: collectorId);
      if (pending.isNotEmpty || pendingTrips.isNotEmpty) {
        await syncAllPending();
      }
    } catch (_) {}
  }

  Future<void> enqueueImmediateSync() async {
    try {
      await Workmanager().registerOneOffTask(
        'uco_immediate_sync',
        ucoBackgroundSyncTask,
        constraints: Constraints(networkType: NetworkType.connected),
        existingWorkPolicy: ExistingWorkPolicy.replace,
        backoffPolicy: BackoffPolicy.exponential,
        backoffPolicyDelay: const Duration(seconds: 30),
        expedited: true,
        outOfQuotaPolicy: OutOfQuotaPolicy.runAsNonExpeditedWorkRequest,
      );
    } catch (_) {
      // Safe no-op in unit tests where Workmanager plugin isn't registered.
    }
  }

  Future<void> registerBackgroundWorker() async {
    try {
      await Workmanager().initialize(callbackDispatcher);
      await Workmanager().registerPeriodicTask(
        'uco_sync_worker_15m',
        ucoBackgroundSyncTask,
        frequency: const Duration(minutes: 15),
        constraints: Constraints(networkType: NetworkType.connected),
        backoffPolicy: BackoffPolicy.exponential,
        backoffPolicyDelay: const Duration(seconds: 30),
        existingWorkPolicy: ExistingPeriodicWorkPolicy.keep,
      );
    } catch (_) {
      // Safe fallback on iOS/sideloaded builds where background task entitlements may be restricted.
    }
  }

  Future<bool> refreshMasterData() async {
    try {
      final master = await _api.fetchMasterData();
      if (master.collectorProfile != null) {
        final p = master.collectorProfile!;
        await AppConfig.saveCollectorProfile(
          name: p['name'] as String?,
          collectorIdNumber: p['collector_id_number'] as String?,
          assignedArea: p['assigned_area'] as String?,
          vehicleDetails: p['vehicle_details'] as String?,
        );
      }
      await _db.saveMasterData(
        vendors: master.vendors,
        containers: master.containers,
        serverTime: master.serverTime,
        densityKgPerLiter: master.densityKgPerLiter,
        gpsThresholdMeters: master.gpsThresholdMeters,
      );
      _authBlockedMessage = null;
      notifyListeners();
      return true;
    } on ApiUnauthorizedException catch (e) {
      _authBlockedMessage = e.message;
      notifyListeners();
      return false;
    } catch (_) {
      return false;
    }
  }

  Future<SyncResult> syncAllPending() async {
    if (_isSyncing) {
      return const SyncResult(syncedEvents: 0, failedEvents: 0);
    }

    _isSyncing = true;
    notifyListeners();

    int synced = 0;
    int failed = 0;
    String? authError;

    try {
      final currentCollectorId = await _collectorIdProvider();
      final pending = await _db.getCollections(
        onlyPending: true,
        collectorId: currentCollectorId,
      );

      for (final item in pending) {
        try {
          // Step 1: Sync JSON payload only if not already synced to server.
          if (item.serverEventId == null &&
              (item.syncStatus == 'pending_event' || item.syncStatus == 'failed')) {
            final res = await _api.syncCollection(item);
            final eventData = Map<String, dynamic>.from(res['event'] as Map);
            await _db.markEventSynced(
              clientEventUuid: item.clientEventUuid,
              serverEventId: eventData['id'] as int,
              syncedAt: (eventData['synced_at'] as String?) ?? DateTime.now().toUtc().toIso8601String(),
              gpsMismatchFlag: (eventData['gps_mismatch_flag'] as bool?) ?? false,
              gpsLowAccuracyFlag: (eventData['gps_low_accuracy_flag'] as bool?) ?? false,
              containerMismatchFlag: (eventData['container_mismatch_flag'] as bool?) ?? false,
              containerOverloadFlag: (eventData['container_overload_flag'] as bool?) ?? false,
              inactiveContainerFlag: (eventData['inactive_container_flag'] as bool?) ?? false,
              inactiveVendorFlag: (eventData['inactive_vendor_flag'] as bool?) ?? false,
              volumeAboveExpectedFlag: (eventData['volume_above_expected_flag'] as bool?) ?? false,
              weighbridgeMismatchFlag: (eventData['weighbridge_mismatch_flag'] as bool?) ?? false,
              confirmationStatus: eventData['confirmation_status'] as String?,
              confirmationUrl: eventData['confirmation_url'] as String?,
            );
          }

          // Step 2: Upload pending/failed photos concurrently over Keep-Alive.
          final pendingPhotos = item.photos.where((p) => p.uploadStatus != 'uploaded').toList();
          bool allPhotosUploaded = true;
          ApiUnauthorizedException? photoAuthException;

          if (pendingPhotos.isNotEmpty) {
            await Future.wait(pendingPhotos.map((photo) async {
              final file = File(photo.localFilePath);
              if (!await file.exists()) {
                allPhotosUploaded = false;
                if (photo.id != null) {
                  await _db.markPhotoFailed(photo.id!, 'Local photo file missing.');
                }
                return;
              }

              try {
                await _api.uploadPhoto(item.clientEventUuid, photo);
                if (photo.id != null) {
                  await _db.markPhotoUploaded(photo.id!);
                }
              } on ApiUnauthorizedException catch (e) {
                photoAuthException ??= e;
              } catch (e) {
                allPhotosUploaded = false;
                if (photo.id != null) {
                  await _db.markPhotoFailed(photo.id!, _friendlyError(e));
                }
              }
            }));
          }

          if (photoAuthException != null) {
            throw photoAuthException!;
          }

          if (allPhotosUploaded) {
            await _db.markCollectionCompleted(item.clientEventUuid);
            synced++;
          } else {
            await _db.markCollectionFailed(item.clientEventUuid, 'One or more photos failed to upload.');
            failed++;
          }
        } on ApiUnauthorizedException catch (e) {
          // Pause queue safely without deleting local unsynced records.
          authError = e.message;
          _authBlockedMessage = e.message;
          break;
        } catch (e) {
          await _db.markCollectionFailed(item.clientEventUuid, _friendlyError(e));
          failed++;
        }
      }

      // Also sync any pending daily trip records.
      if (authError == null) {
        final pendingTrips = await _db.getPendingTrips(collectorId: currentCollectorId);
        for (final trip in pendingTrips) {
          try {
            await _api.syncDailyTrip(trip);
            if (trip.id != null) {
              await _db.markTripSynced(trip.id!);
            }
          } on ApiUnauthorizedException catch (e) {
            authError = e.message;
            _authBlockedMessage = e.message;
            break;
          } catch (_) {
            // Keep trip pending for next sync window.
          }
        }
      }

      if (synced > 0) {
        try {
          final oldPaths = await _db.getOldUploadedPhotoPaths(olderThanDays: 30);
          if (oldPaths.isNotEmpty) {
            await PhotoService().pruneUploadedPhotoFiles(oldPaths);
          }
        } catch (_) {}
      }
    } finally {
      _isSyncing = false;
      notifyListeners();
    }

    return SyncResult(syncedEvents: synced, failedEvents: failed, authError: authError);
  }

  String _friendlyError(Object e) {
    if (e is DioException) {
      final msg = e.response?.data is Map ? (e.response?.data['message']?.toString()) : null;
      return msg ?? e.message ?? 'Network error';
    }
    return e.toString();
  }

  @override
  void dispose() {
    _connSub?.cancel();
    super.dispose();
  }
}
