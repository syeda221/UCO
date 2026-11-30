import 'package:flutter_secure_storage/flutter_secure_storage.dart';

class AppConfig {
  static const String defaultBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'https://test.binsultansweet.com/api/v1',
  );

  static const _storage = FlutterSecureStorage();
  static const _keyBaseUrl = 'api_base_url';
  static const _keyToken = 'auth_token';
  static const _keyCollectorId = 'collector_id';
  static const _keyCollectorName = 'collector_name';
  static const _keyCollectorPhone = 'collector_phone';
  static const _keyCollectorIdNumber = 'collector_id_number';
  static const _keyCollectorArea = 'collector_area';
  static const _keyCollectorVehicle = 'collector_vehicle';

  static Future<String> getBaseUrl() async {
    return (await _storage.read(key: _keyBaseUrl)) ?? defaultBaseUrl;
  }

  static Future<void> setBaseUrl(String url) async {
    final normalized = url.trim().replaceAll(RegExp(r'/+$'), '');
    await _storage.write(key: _keyBaseUrl, value: normalized);
  }

  static Future<void> saveSession({
    required String token,
    required int collectorId,
    required String name,
    required String phone,
    String? collectorIdNumber,
    String? assignedArea,
    String? vehicleDetails,
  }) async {
    await _storage.write(key: _keyToken, value: token);
    await _storage.write(key: _keyCollectorId, value: collectorId.toString());
    await _storage.write(key: _keyCollectorName, value: name);
    await _storage.write(key: _keyCollectorPhone, value: phone);
    await saveCollectorProfile(
      name: name,
      collectorIdNumber: collectorIdNumber,
      assignedArea: assignedArea,
      vehicleDetails: vehicleDetails,
    );
  }

  static Future<void> saveCollectorProfile({
    String? name,
    String? collectorIdNumber,
    String? assignedArea,
    String? vehicleDetails,
  }) async {
    if (name != null && name.isNotEmpty) {
      await _storage.write(key: _keyCollectorName, value: name);
    }
    if (collectorIdNumber != null && collectorIdNumber.trim().isNotEmpty) {
      await _storage.write(key: _keyCollectorIdNumber, value: collectorIdNumber.trim());
    } else {
      await _storage.delete(key: _keyCollectorIdNumber);
    }
    if (assignedArea != null && assignedArea.trim().isNotEmpty) {
      await _storage.write(key: _keyCollectorArea, value: assignedArea.trim());
    } else {
      await _storage.delete(key: _keyCollectorArea);
    }
    if (vehicleDetails != null && vehicleDetails.trim().isNotEmpty) {
      await _storage.write(key: _keyCollectorVehicle, value: vehicleDetails.trim());
    } else {
      await _storage.delete(key: _keyCollectorVehicle);
    }
  }

  static Future<String?> getToken() => _storage.read(key: _keyToken);
  static Future<String?> getCollectorName() => _storage.read(key: _keyCollectorName);
  static Future<String?> getCollectorPhone() => _storage.read(key: _keyCollectorPhone);
  static Future<String?> getCollectorIdNumber() => _storage.read(key: _keyCollectorIdNumber);
  static Future<String?> getCollectorArea() => _storage.read(key: _keyCollectorArea);
  static Future<String?> getCollectorVehicle() => _storage.read(key: _keyCollectorVehicle);

  static Future<int?> getCollectorId() async {
    final raw = await _storage.read(key: _keyCollectorId);
    return raw != null ? int.tryParse(raw) : null;
  }

  static Future<void> clearSession() async {
    await _storage.delete(key: _keyToken);
    await _storage.delete(key: _keyCollectorId);
    await _storage.delete(key: _keyCollectorName);
    await _storage.delete(key: _keyCollectorPhone);
    await _storage.delete(key: _keyCollectorIdNumber);
    await _storage.delete(key: _keyCollectorArea);
    await _storage.delete(key: _keyCollectorVehicle);
  }
}
