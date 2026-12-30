import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:peer_tutoring/models/user.dart';
import 'package:peer_tutoring/providers/app_state.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  test('parses all assigned roles and always retains student', () {
    final user = UserModel.fromJson({
      'id': 42,
      'full_name': 'Multi Role',
      'email': 'multi@example.invalid',
      'role': 'admin',
      'roles': ['admin', 'tutor'],
    });

    expect(user.roles, ['student', 'tutor', 'admin']);
    expect(user.role, 'admin');
  });

  test('supports a legacy single-role login response', () {
    final user = UserModel.fromJson({
      'id': 7,
      'full_name': 'Legacy Tutor',
      'email': 'tutor@example.invalid',
      'role': 'tutor',
    });

    expect(user.roles, ['student', 'tutor']);
  });

  test('treats the roles array as authoritative over the legacy role', () {
    final user = UserModel.fromJson({
      'id': 8,
      'full_name': 'Tutor',
      'email': 'tutor@example.invalid',
      'role': 'admin',
      'roles': ['student', 'tutor'],
    });

    expect(user.roles, ['student', 'tutor']);
    expect(user.role, 'tutor');
  });

  test('restores and persists a permitted active dashboard', () async {
    SharedPreferences.setMockInitialValues({
      'auth_token': 'session-token',
      'auth_user': jsonEncode({
        'id': 42,
        'full_name': 'Multi Role',
        'email': 'multi@example.invalid',
        'role': 'admin',
        'roles': ['student', 'tutor', 'admin'],
      }),
      'active_dashboard': 'tutor',
    });
    final state = AppState();

    await state.restoreSession();
    expect(state.role, 'tutor');

    await state.switchDashboard('student');
    expect(state.role, 'student');
    expect(
      SharedPreferences.getInstance().then(
        (prefs) => prefs.getString('active_dashboard'),
      ),
      completion('student'),
    );

    await state.switchDashboard('owner');
    expect(state.role, 'student');
  });
}
