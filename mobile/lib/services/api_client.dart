import 'package:dio/dio.dart';
import '../core/config.dart';
import '../models/local_models.dart';

class ApiUnauthorizedException implements Exception {
  final String message;
  ApiUnauthorizedException(this.message);

  @override
  String toString() => message;
}

class ApiClient {
  static final Dio _sharedDio = Dio(
    BaseOptions(
      connectTimeout: const Duration(seconds: 15),
      receiveTimeout: const Duration(seconds: 30),
      sendTimeout: const Duration(seconds: 60),
      headers: const {'Accept': 'application/json'},
    ),
  );

  Options _requestOptions({String? token}) => Options(
        headers: {
          'Accept': 'application/json',
          if (token != null) 'Authorization': 'Bearer $token',
        },
      );

  Future<Map<String, dynamic>> login({
    required String identifier,
    required String password,
  }) async {
    final baseUrl = await AppConfig.getBaseUrl();
    final response = await _sharedDio.post(
      '$baseUrl/auth/login',
      data: {
        'identifier': identifier,
        'password': password,
        'device_name': 'flutter-collector-app',
      },
      options: _requestOptions(),
    );
    return Map<String, dynamic>.from(response.data as Map);
  }

  Future<void> logout() async {
    final token = await AppConfig.getToken();
    if (token == null) return;
    final baseUrl = await AppConfig.getBaseUrl();
    try {
      await _sharedDio.post('$baseUrl/auth/logout', options: _requestOptions(token: token));
    } catch (_) {
      // Ignore network errors when logging out locally.
    }
  }

  Future<({
    String serverTime,
    double densityKgPerLiter,
    double gpsThresholdMeters,
    Map<String, dynamic>? collectorProfile,
    List<LocalVendor> vendors,
    List<LocalContainer> containers,
  })> fetchMasterData() async {
    final token = await AppConfig.getToken();
    if (token == null) throw ApiUnauthorizedException('Missing auth token.');
    final baseUrl = await AppConfig.getBaseUrl();

    try {
      final res = await _sharedDio.get('$baseUrl/master-data', options: _requestOptions(token: token));
      final data = Map<String, dynamic>.from(res.data as Map);
      final settings = data['settings'] is Map
          ? Map<String, dynamic>.from(data['settings'] as Map)
          : <String, dynamic>{};
      final collectorProfile = data['collector_profile'] is Map
          ? Map<String, dynamic>.from(data['collector_profile'] as Map)
          : null;
      final vendors = (data['vendors'] as List)
          .map((e) => LocalVendor.fromApi(Map<String, dynamic>.from(e as Map)))
          .toList();
      final containers = (data['containers'] as List)
          .map((e) => LocalContainer.fromApi(Map<String, dynamic>.from(e as Map)))
          .toList();
      return (
        serverTime: data['server_time'] as String,
        densityKgPerLiter: ((settings['density_kg_per_liter'] as num?) ?? 0.92).toDouble(),
        gpsThresholdMeters: ((settings['gps_mismatch_threshold_meters'] as num?) ?? 200.0).toDouble(),
        collectorProfile: collectorProfile,
        vendors: vendors,
        containers: containers,
      );
    } on DioException catch (e) {
      if (e.response?.statusCode == 401 || e.response?.statusCode == 403) {
        throw ApiUnauthorizedException('Account inactive or session expired.');
      }
      rethrow;
    }
  }

  Future<Map<String, dynamic>> syncDailyTrip(LocalDailyTrip trip) async {
    final token = await AppConfig.getToken();
    if (token == null) throw ApiUnauthorizedException('Missing auth token.');
    final baseUrl = await AppConfig.getBaseUrl();

    try {
      final res = await _sharedDio.post(
        '$baseUrl/trips/sync',
        data: trip.toSyncPayload(),
        options: _requestOptions(token: token),
      );
      return Map<String, dynamic>.from(res.data as Map);
    } on DioException catch (e) {
      if (e.response?.statusCode == 401 || e.response?.statusCode == 403) {
        throw ApiUnauthorizedException('Collector access revoked or expired.');
      }
      rethrow;
    }
  }

  Future<Map<String, dynamic>> syncCollection(OfflineCollection collection) async {
    final token = await AppConfig.getToken();
    if (token == null) throw ApiUnauthorizedException('Missing auth token.');
    final baseUrl = await AppConfig.getBaseUrl();

    try {
      final res = await _sharedDio.post(
        '$baseUrl/collections/sync',
        data: collection.toSyncPayload(),
        options: _requestOptions(token: token),
      );
      return Map<String, dynamic>.from(res.data as Map);
    } on DioException catch (e) {
      if (e.response?.statusCode == 401 || e.response?.statusCode == 403) {
        throw ApiUnauthorizedException('Collector access revoked or expired.');
      }
      rethrow;
    }
  }

  Future<void> uploadPhoto(String clientEventUuid, OfflinePhoto photo) async {
    final token = await AppConfig.getToken();
    if (token == null) throw ApiUnauthorizedException('Missing auth token.');
    final baseUrl = await AppConfig.getBaseUrl();

    final formData = FormData.fromMap({
      'photo_type': photo.photoType,
      'sha256_hash': photo.sha256Hash,
      'captured_at': photo.capturedAt,
      'photo': await MultipartFile.fromFile(photo.localFilePath),
    });

    try {
      await _sharedDio.post(
        '$baseUrl/collections/$clientEventUuid/photos',
        data: formData,
        options: _requestOptions(token: token),
      );
    } on DioException catch (e) {
      if (e.response?.statusCode == 401 || e.response?.statusCode == 403) {
        throw ApiUnauthorizedException('Collector access revoked or expired.');
      }
      rethrow;
    }
  }

  Future<List<ServerCollectionSummary>> fetchMyHistory() async {
    final token = await AppConfig.getToken();
    if (token == null) throw ApiUnauthorizedException('Missing auth token.');
    final baseUrl = await AppConfig.getBaseUrl();

    try {
      final res = await _sharedDio.get('$baseUrl/collections/my-history', options: _requestOptions(token: token));
      final data = Map<String, dynamic>.from(res.data as Map);
      return (data['events'] as List? ?? [])
          .map((e) => ServerCollectionSummary.fromApi(Map<String, dynamic>.from(e as Map)))
          .toList();
    } on DioException catch (e) {
      if (e.response?.statusCode == 401 || e.response?.statusCode == 403) {
        throw ApiUnauthorizedException('Account inactive or session expired.');
      }
      rethrow;
    }
  }
}
