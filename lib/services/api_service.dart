import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import '../config/app_config.dart';

class ApiException implements Exception {
  final int statusCode;
  final String message;
  const ApiException(this.statusCode, this.message);
  @override
  String toString() => message;
}

class ApiService {
  ApiService._();
  static final ApiService instance = ApiService._();

  Future<String?> get token async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getString('auth_token');
  }

  Future<http.Response> _send(
    String method,
    String path, {
    Map<String, dynamic>? body,
  }) async {
    final baseUrl = AppConfig.apiBaseUrl.trim();
    if (baseUrl.isEmpty) {
      throw const ApiException(
        0,
        'API is not configured. Run with --dart-define=API_BASE_URL=https://your-api-host.',
      );
    }
    final uri = Uri.parse('${baseUrl.replaceFirst(RegExp(r'/+$'), '')}/$path');
    final headers = <String, String>{'Content-Type': 'application/json'};
    final authToken = await token;
    if (authToken != null && authToken.isNotEmpty) {
      headers['Authorization'] = 'Bearer $authToken';
    }
    final payload = body == null ? null : jsonEncode(body);
    try {
      switch (method) {
        case 'POST':
          return await http.post(uri, headers: headers, body: payload);
        case 'PUT':
          return await http.put(uri, headers: headers, body: payload);
        case 'DELETE':
          return await http.delete(uri, headers: headers, body: payload);
        default:
          return await http.get(uri, headers: headers);
      }
    } on http.ClientException {
      throw ApiException(
        0,
        'Could not reach the API at $baseUrl. Check the URL and network connection.',
      );
    }
  }

  Future<Map<String, dynamic>> request(
    String method,
    String path, {
    Map<String, dynamic>? body,
  }) async {
    final response = await _send(method, path, body: body);
    final data = response.body.isEmpty
        ? <String, dynamic>{}
        : jsonDecode(response.body) as Map<String, dynamic>;
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw ApiException(
        response.statusCode,
        data['error']?.toString() ?? 'Request failed',
      );
    }
    return data;
  }
}
