import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import 'providers/app_state.dart';
import 'screens/auth/login_screen.dart';
import 'screens/admin/admin_shell.dart';
import 'screens/student/student_shell.dart';
import 'screens/tutor/tutor_shell.dart';
import 'services/notification_service.dart';
import 'theme/app_theme.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await NotificationService.instance.initialize();
  runApp(const PeerTutoringApp());
}

class PeerTutoringApp extends StatelessWidget {
  const PeerTutoringApp({super.key});

  @override
  Widget build(BuildContext context) {
    return ChangeNotifierProvider(
      create: (_) => AppState()..restoreSession(),
      child: MaterialApp(
        title: 'Peer Study',
        debugShowCheckedModeBanner: false,
        theme: AppTheme.light,
        home: const AppHome(),
      ),
    );
  }
}

class AppHome extends StatelessWidget {
  const AppHome({super.key});

  @override
  Widget build(BuildContext context) {
    return Consumer<AppState>(
      builder: (context, state, _) {
        late final Widget screen;
        if (!state.initialized) {
          screen = const Scaffold(
            body: Center(child: CircularProgressIndicator()),
          );
        } else if (!state.isAuthenticated) {
          screen = const LoginScreen();
        } else {
          screen = switch (state.role) {
            'admin' => const AdminShell(),
            'tutor' => const TutorShell(),
            _ => const StudentShell(),
          };
        }

        return AnimatedSwitcher(
          duration: const Duration(milliseconds: 220),
          switchInCurve: Curves.easeOut,
          switchOutCurve: Curves.easeIn,
          transitionBuilder: (child, animation) =>
              FadeTransition(opacity: animation, child: child),
          child: screen,
        );
      },
    );
  }
}
