import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../models/user.dart';
import '../services/api_service.dart';

class AppState extends ChangeNotifier {
  UserModel? _user;
  bool initialized = false;
  bool busy = false;

  UserModel? get user => _user;
  bool get isAuthenticated => _user != null;
  String get role => _user?.role ?? 'student';

  Future<void> restoreSession() async {
    final prefs = await SharedPreferences.getInstance();
    final token = prefs.getString('auth_token');
    final userJson = prefs.getString('auth_user');
    if (token != null && userJson != null) {
      _user = UserModel.fromJson(jsonDecode(userJson) as Map<String, dynamic>);
    }
    initialized = true;
    notifyListeners();
  }

  Future<void> login({
    required String email,
    required String password,
    required String captchaToken,
  }) async {
    busy = true;
    notifyListeners();
    try {
      final data = await ApiService.instance.request(
        'POST',
        'auth/login.php',
        body: {
          'email': email,
          'password': password,
          'captcha_token': captchaToken,
        },
      );
      _user = UserModel.fromJson(data['user'] as Map<String, dynamic>);
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString('auth_token', data['token'].toString());
      await prefs.setString('auth_user', jsonEncode(data['user']));
    } finally {
      busy = false;
      notifyListeners();
    }
  }

  Future<bool> register({
    required String name,
    required String email,
    required String password,
    required String captchaToken,
  }) async {
    busy = true;
    notifyListeners();
    try {
      final data = await ApiService.instance.request(
        'POST',
        'auth/register.php',
        body: {
          'full_name': name,
          'email': email,
          'password': password,
          'captcha_token': captchaToken,
        },
      );
      return data['email_sent'] == true;
    } finally {
      busy = false;
      notifyListeners();
    }
  }

  Future<void> logout() async {
    try {
      await ApiService.instance.request('POST', 'auth/logout.php');
    } catch (_) {}
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('auth_token');
    await prefs.remove('auth_user');
    _user = null;
    notifyListeners();
  }
}
