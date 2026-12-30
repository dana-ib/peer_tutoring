import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../providers/app_state.dart';

class RoleSwitcher extends StatelessWidget {
  const RoleSwitcher({super.key});

  static const _labels = {
    'student': 'Student',
    'tutor': 'Tutor',
    'admin': 'Admin',
  };

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AppState>();
    if (state.roles.length < 2) return const SizedBox.shrink();

    return PopupMenuButton<String>(
      tooltip: 'Switch dashboard',
      icon: const Icon(Icons.swap_horiz),
      onSelected: (dashboard) {
        state.switchDashboard(dashboard);
      },
      itemBuilder: (context) => state.roles
          .map(
            (role) => PopupMenuItem<String>(
              value: role,
              child: Row(
                children: [
                  if (role == state.role)
                    const Icon(Icons.check, size: 18)
                  else
                    const SizedBox(width: 18),
                  const SizedBox(width: 8),
                  Text(_labels[role] ?? role),
                ],
              ),
            ),
          )
          .toList(),
    );
  }
}
