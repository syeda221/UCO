import 'package:path/path.dart' as p;
import 'package:sqflite/sqflite.dart';
import '../models/local_models.dart';

class LocalDatabase {
  LocalDatabase({this.dbFactory, this.dbPath});

  static final LocalDatabase instance = LocalDatabase();

  final DatabaseFactory? dbFactory;
  final String? dbPath;
  Database? _db;

  Future<Database> get database async {
    if (_db != null && _db!.isOpen) {
      return _db!;
    }
    _db = await _open();
    return _db!;
  }

  Future<Database> _open() async {
    final factory = dbFactory ?? databaseFactory;
    final path = dbPath ?? p.join(await getDatabasesPath(), 'uco_collector_v1.db');

    return factory.openDatabase(
      path,
      options: OpenDatabaseOptions(
        version: 4,
        onCreate: (db, version) async {
          await db.execute('''
            CREATE TABLE local_vendors (
              id INTEGER PRIMARY KEY,
              vendor_code TEXT NOT NULL,
              name TEXT NOT NULL,
              tier TEXT NOT NULL,
              address TEXT,
              area_zone TEXT,
              assigned_collector_id INTEGER,
              gps_lat REAL NOT NULL,
              gps_lng REAL NOT NULL,
              mou_status TEXT NOT NULL,
              mou_expiry_date TEXT,
              qualiplast_tier TEXT,
              expected_monthly_volume REAL,
              expected_volume_unit TEXT NOT NULL DEFAULT 'liters',
              produces_10_plus_tonnes_monthly INTEGER NOT NULL DEFAULT 0,
              has_animal_origin INTEGER NOT NULL DEFAULT 0,
              iscc_declaration_status TEXT NOT NULL DEFAULT 'none'
            )
          ''');

          await db.execute('''
            CREATE TABLE local_containers (
              id INTEGER PRIMARY KEY,
              qr_code TEXT NOT NULL UNIQUE,
              qualiplast_tier TEXT NOT NULL,
              capacity_liters REAL NOT NULL,
              assigned_vendor_id INTEGER,
              status TEXT NOT NULL
            )
          ''');

          await db.execute('''
            CREATE TABLE offline_collections (
              client_event_uuid TEXT PRIMARY KEY,
              collector_id INTEGER,
              vendor_id INTEGER NOT NULL,
              vendor_name TEXT NOT NULL,
              vendor_tier TEXT NOT NULL,
              container_id INTEGER NOT NULL,
              container_qr_code TEXT NOT NULL,
              container_tier TEXT NOT NULL,
              scan_method TEXT NOT NULL,
              fallback_reason TEXT,
              collected_at TEXT NOT NULL,
              gps_lat REAL NOT NULL,
              gps_lng REAL NOT NULL,
              gps_accuracy_meters REAL,
              gps_is_mocked INTEGER NOT NULL DEFAULT 0,
              volume_liters REAL NOT NULL,
              field_ffa_percent REAL,
              field_miu_percent REAL,
              field_device_type TEXT NOT NULL,
              payment_amount REAL NOT NULL,
              payment_method TEXT NOT NULL,
              payment_reference TEXT,
              collector_pay REAL,
              fuel_trip_cost REAL,
              trip_distance_km REAL,
              receipt_channel TEXT,
              sync_status TEXT NOT NULL DEFAULT 'pending_event',
              sync_error TEXT,
              synced_at TEXT,
              server_event_id INTEGER,
              gps_mismatch_flag INTEGER NOT NULL DEFAULT 0,
              container_mismatch_flag INTEGER NOT NULL DEFAULT 0,
              container_overload_flag INTEGER NOT NULL DEFAULT 0,
              inactive_container_flag INTEGER NOT NULL DEFAULT 0,
              volume_above_expected_flag INTEGER NOT NULL DEFAULT 0
            )
          ''');

          await db.execute('''
            CREATE TABLE offline_photos (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              client_event_uuid TEXT NOT NULL,
              photo_type TEXT NOT NULL,
              local_file_path TEXT NOT NULL,
              sha256_hash TEXT NOT NULL,
              captured_at TEXT NOT NULL,
              upload_status TEXT NOT NULL DEFAULT 'pending',
              error_message TEXT
            )
          ''');

          await db.execute('''
            CREATE TABLE sync_meta (
              key TEXT PRIMARY KEY,
              value TEXT
            )
          ''');
        },
        onUpgrade: (db, oldVersion, newVersion) async {
          if (oldVersion < 2) {
            const alters = [
              'ALTER TABLE local_vendors ADD COLUMN area_zone TEXT',
              'ALTER TABLE local_vendors ADD COLUMN mou_expiry_date TEXT',
              'ALTER TABLE local_vendors ADD COLUMN expected_monthly_volume REAL',
              "ALTER TABLE local_vendors ADD COLUMN expected_volume_unit TEXT NOT NULL DEFAULT 'liters'",
              'ALTER TABLE local_vendors ADD COLUMN produces_10_plus_tonnes_monthly INTEGER NOT NULL DEFAULT 0',
              'ALTER TABLE local_vendors ADD COLUMN has_animal_origin INTEGER NOT NULL DEFAULT 0',
              "ALTER TABLE local_vendors ADD COLUMN iscc_declaration_status TEXT NOT NULL DEFAULT 'none'",
            ];
            for (final sql in alters) {
              try {
                await db.execute(sql);
              } catch (_) {}
            }
          }
          if (oldVersion < 3) {
            const altersV3 = [
              'ALTER TABLE offline_collections ADD COLUMN collector_pay REAL',
              'ALTER TABLE offline_collections ADD COLUMN fuel_trip_cost REAL',
              'ALTER TABLE offline_collections ADD COLUMN trip_distance_km REAL',
              'ALTER TABLE offline_collections ADD COLUMN receipt_channel TEXT',
              'ALTER TABLE offline_collections ADD COLUMN volume_above_expected_flag INTEGER NOT NULL DEFAULT 0',
            ];
            for (final sql in altersV3) {
              try {
                await db.execute(sql);
              } catch (_) {}
            }
          }
          if (oldVersion < 4) {
            const altersV4 = [
              'ALTER TABLE local_vendors ADD COLUMN assigned_collector_id INTEGER',
              'ALTER TABLE offline_collections ADD COLUMN collector_id INTEGER',
              'ALTER TABLE offline_collections ADD COLUMN container_overload_flag INTEGER NOT NULL DEFAULT 0',
              'ALTER TABLE offline_collections ADD COLUMN inactive_container_flag INTEGER NOT NULL DEFAULT 0',
            ];
            for (final sql in altersV4) {
              try {
                await db.execute(sql);
              } catch (_) {}
            }
          }
        },
      ),
    );
  }

  Future<void> close() async {
    await _db?.close();
    _db = null;
  }

  Future<void> saveMasterData({
    required List<LocalVendor> vendors,
    required List<LocalContainer> containers,
    required String serverTime,
  }) async {
    final db = await database;
    await db.transaction((txn) async {
      await txn.delete('local_vendors');
      for (final v in vendors) {
        await txn.insert('local_vendors', v.toDb(), conflictAlgorithm: ConflictAlgorithm.replace);
      }

      await txn.delete('local_containers');
      for (final c in containers) {
        await txn.insert('local_containers', c.toDb(), conflictAlgorithm: ConflictAlgorithm.replace);
      }

      await txn.insert(
        'sync_meta',
        {'key': 'last_master_sync', 'value': serverTime},
        conflictAlgorithm: ConflictAlgorithm.replace,
      );
    });
  }

  Future<String?> getLastMasterSync() async {
    final db = await database;
    final rows = await db.query('sync_meta', where: 'key = ?', whereArgs: ['last_master_sync']);
    if (rows.isEmpty) return null;
    return rows.first['value'] as String?;
  }

  Future<List<LocalVendor>> getVendors({String search = '', String? areaZone}) async {
    final db = await database;
    final whereParts = <String>[];
    final args = <Object?>[];

    if (search.trim().isNotEmpty) {
      whereParts.add('(name LIKE ? OR vendor_code LIKE ? OR COALESCE(area_zone, \'\') LIKE ?)');
      final q = '%${search.trim()}%';
      args.addAll([q, q, q]);
    }
    if (areaZone != null && areaZone.trim().isNotEmpty) {
      whereParts.add('area_zone = ?');
      args.add(areaZone.trim());
    }

    final rows = await db.query(
      'local_vendors',
      where: whereParts.isEmpty ? null : whereParts.join(' AND '),
      whereArgs: args.isEmpty ? null : args,
      orderBy: 'assigned_collector_id DESC, name ASC',
    );
    return rows.map(LocalVendor.fromDb).toList();
  }

  Future<List<String>> getVendorAreas() async {
    final db = await database;
    final rows = await db.rawQuery(
      "SELECT DISTINCT area_zone FROM local_vendors WHERE area_zone IS NOT NULL AND TRIM(area_zone) != '' ORDER BY area_zone ASC",
    );
    return rows.map((r) => r['area_zone'] as String).toList();
  }

  Future<List<LocalContainer>> getContainers({int? vendorId}) async {
    final db = await database;
    final rows = vendorId == null
        ? await db.query('local_containers', orderBy: 'qr_code ASC')
        : await db.query(
            'local_containers',
            where: 'assigned_vendor_id = ? OR assigned_vendor_id IS NULL',
            whereArgs: [vendorId],
            orderBy: 'assigned_vendor_id DESC, qr_code ASC',
          );
    return rows.map(LocalContainer.fromDb).toList();
  }

  Future<LocalContainer?> findContainerByQr(String qrCode) async {
    final db = await database;
    final rows = await db.query(
      'local_containers',
      where: 'UPPER(qr_code) = ?',
      whereArgs: [qrCode.trim().toUpperCase()],
      limit: 1,
    );
    if (rows.isEmpty) return null;
    return LocalContainer.fromDb(rows.first);
  }

  Future<void> insertCollectionWithPhotos(
    OfflineCollection collection,
    List<OfflinePhoto> photos,
  ) async {
    if (photos.isEmpty) {
      throw ArgumentError('At least 1 photo is required.');
    }
    final db = await database;
    await db.transaction((txn) async {
      await txn.insert(
        'offline_collections',
        collection.toDb(),
        conflictAlgorithm: ConflictAlgorithm.abort,
      );
      for (final photo in photos) {
        await txn.insert('offline_photos', photo.toDb());
      }
    });
  }

  Future<List<OfflineCollection>> getCollections({
    bool onlyPending = false,
    int? collectorId,
  }) async {
    final db = await database;
    final whereParts = <String>[];
    final args = <Object?>[];

    if (onlyPending) {
      whereParts.add("sync_status != 'completed'");
    }
    if (collectorId != null) {
      whereParts.add('(collector_id = ? OR collector_id IS NULL)');
      args.add(collectorId);
    }

    final rows = await db.query(
      'offline_collections',
      where: whereParts.isEmpty ? null : whereParts.join(' AND '),
      whereArgs: args.isEmpty ? null : args,
      orderBy: onlyPending ? 'collected_at ASC' : 'collected_at DESC',
    );

    final List<OfflineCollection> result = [];
    for (final row in rows) {
      final uuid = row['client_event_uuid'] as String;
      final photoRows = await db.query(
        'offline_photos',
        where: 'client_event_uuid = ?',
        whereArgs: [uuid],
        orderBy: 'id ASC',
      );
      result.add(
        OfflineCollection.fromDb(
          row,
          photos: photoRows.map(OfflinePhoto.fromDb).toList(),
        ),
      );
    }
    return result;
  }

  Future<OfflineCollection?> getCollection(String clientEventUuid) async {
    final db = await database;
    final rows = await db.query(
      'offline_collections',
      where: 'client_event_uuid = ?',
      whereArgs: [clientEventUuid],
      limit: 1,
    );
    if (rows.isEmpty) return null;

    final photoRows = await db.query(
      'offline_photos',
      where: 'client_event_uuid = ?',
      whereArgs: [clientEventUuid],
      orderBy: 'id ASC',
    );
    return OfflineCollection.fromDb(
      rows.first,
      photos: photoRows.map(OfflinePhoto.fromDb).toList(),
    );
  }

  Future<void> markEventSynced({
    required String clientEventUuid,
    required int serverEventId,
    required String syncedAt,
    required bool gpsMismatchFlag,
    required bool containerMismatchFlag,
    bool containerOverloadFlag = false,
    bool inactiveContainerFlag = false,
    bool volumeAboveExpectedFlag = false,
  }) async {
    final db = await database;
    await db.update(
      'offline_collections',
      {
        'sync_status': 'event_synced',
        'sync_error': null,
        'server_event_id': serverEventId,
        'synced_at': syncedAt,
        'gps_mismatch_flag': gpsMismatchFlag ? 1 : 0,
        'container_mismatch_flag': containerMismatchFlag ? 1 : 0,
        'container_overload_flag': containerOverloadFlag ? 1 : 0,
        'inactive_container_flag': inactiveContainerFlag ? 1 : 0,
        'volume_above_expected_flag': volumeAboveExpectedFlag ? 1 : 0,
      },
      where: 'client_event_uuid = ?',
      whereArgs: [clientEventUuid],
    );
  }

  Future<void> markCollectionCompleted(String clientEventUuid) async {
    final db = await database;
    await db.update(
      'offline_collections',
      {'sync_status': 'completed', 'sync_error': null},
      where: 'client_event_uuid = ?',
      whereArgs: [clientEventUuid],
    );
  }

  Future<void> markCollectionFailed(String clientEventUuid, String error) async {
    final db = await database;
    await db.update(
      'offline_collections',
      {'sync_status': 'failed', 'sync_error': error},
      where: 'client_event_uuid = ?',
      whereArgs: [clientEventUuid],
    );
  }

  Future<void> markPhotoUploaded(int photoId) async {
    final db = await database;
    await db.update(
      'offline_photos',
      {'upload_status': 'uploaded', 'error_message': null},
      where: 'id = ?',
      whereArgs: [photoId],
    );
  }

  Future<void> markPhotoFailed(int photoId, String error) async {
    final db = await database;
    await db.update(
      'offline_photos',
      {'upload_status': 'failed', 'error_message': error},
      where: 'id = ?',
      whereArgs: [photoId],
    );
  }

  /// Discard ONLY rejected local drafts that never reached the server.
  Future<bool> discardFailedUnsyncedDraft(String clientEventUuid) async {
    final db = await database;
    return db.transaction((txn) async {
      final rows = await txn.query(
        'offline_collections',
        where: 'client_event_uuid = ? AND server_event_id IS NULL AND sync_status = ?',
        whereArgs: [clientEventUuid, 'failed'],
        limit: 1,
      );
      if (rows.isEmpty) return false;
      await txn.delete('offline_photos', where: 'client_event_uuid = ?', whereArgs: [clientEventUuid]);
      await txn.delete('offline_collections', where: 'client_event_uuid = ?', whereArgs: [clientEventUuid]);
      return true;
    });
  }

  Future<List<String>> getOldUploadedPhotoPaths({int olderThanDays = 30}) async {
    final db = await database;
    final cutoff = DateTime.now().toUtc().subtract(Duration(days: olderThanDays)).toIso8601String();
    final rows = await db.rawQuery('''
      SELECT p.local_file_path
      FROM offline_photos p
      INNER JOIN offline_collections c ON c.client_event_uuid = p.client_event_uuid
      WHERE p.upload_status = 'uploaded'
        AND c.sync_status = 'completed'
        AND p.captured_at < ?
    ''', [cutoff]);
    return rows.map((r) => r['local_file_path'] as String).toList();
  }

  Future<({int pendingEvents, int pendingPhotos, int todayCount, double todayLiters})> getDashboardStats({
    int? collectorId,
  }) async {
    final db = await database;
    final collectorFilter = collectorId != null ? ' AND (collector_id = ? OR collector_id IS NULL)' : '';
    final collectorArgs = collectorId != null ? <Object?>[collectorId] : <Object?>[];

    final pendingEventsRows = await db.rawQuery(
      "SELECT COUNT(*) AS cnt FROM offline_collections WHERE sync_status != 'completed'$collectorFilter",
      collectorArgs,
    );
    final pendingPhotoRows = await db.rawQuery(
      "SELECT COUNT(*) AS cnt FROM offline_photos p INNER JOIN offline_collections c ON c.client_event_uuid = p.client_event_uuid WHERE p.upload_status != 'uploaded'${collectorId != null ? ' AND (c.collector_id = ? OR c.collector_id IS NULL)' : ''}",
      collectorArgs,
    );

    final todayPrefix = DateTime.now().toUtc().toIso8601String().substring(0, 10);
    final todayRows = await db.rawQuery(
      "SELECT COUNT(*) AS cnt, COALESCE(SUM(volume_liters), 0) AS vol FROM offline_collections WHERE collected_at LIKE ?$collectorFilter",
      ['$todayPrefix%', ...collectorArgs],
    );

    return (
      pendingEvents: (pendingEventsRows.first['cnt'] as int?) ?? 0,
      pendingPhotos: (pendingPhotoRows.first['cnt'] as int?) ?? 0,
      todayCount: (todayRows.first['cnt'] as int?) ?? 0,
      todayLiters: ((todayRows.first['vol'] as num?) ?? 0).toDouble(),
    );
  }
}
