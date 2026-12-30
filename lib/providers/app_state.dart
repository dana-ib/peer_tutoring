import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../models/user.dart';
import '../services/api_service.dart';

class AppState extends ChangeNotifier {
  UserModel? _user;
  String _activeDashboard = 'student';
  bool initialized = false;
  bool busy = false;

  UserModel? get user => _user;
  bool get isAuthenticated => _user != null;
  String get role => _user == null ? 'student' : _activeDashboard;
  List<String> get roles => _user?.roles ?? const ['student'];

  Future<void> restoreSession() async {
    final prefs = await SharedPreferences.getInstance();
    final token = prefs.getString('auth_token');
    final userJson = prefs.getString('auth_user');
    if (token != null && userJson != null) {
      _user = UserModel.fromJson(jsonDecode(userJson) as Map<String, dynamic>);
      final savedDashboard = prefs.getString('active_dashboard');
      _activeDashboard = _user!.roles.contains(savedDashboard)
          ? savedDashboard!
          : _defaultDashboard(_user!);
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
      _activeDashboard = _defaultDashboard(_user!);
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString('auth_token', data['token'].toString());
      await prefs.setString('auth_user', jsonEncode(data['user']));
      await prefs.setString('active_dashboard', _activeDashboard);
    } finally {
      busy = false;
      notifyListeners();
    }
  }

  String _defaultDashboard(UserModel user) {
    if (user.roles.contains('admin')) return 'admin';
    if (user.roles.contains('tutor')) return 'tutor';
    return 'student';
  }

  Future<void> switchDashboard(String dashboard) async {
    final user = _user;
    if (user == null || !user.roles.contains(dashboard)) return;
    if (_activeDashboard == dashboard) return;
    _activeDashboard = dashboard;
    notifyListeners();
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('active_dashboard', dashboard);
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
    await prefs.remove('active_dashboard');
    _user = null;
    notifyListeners();
  }
}
