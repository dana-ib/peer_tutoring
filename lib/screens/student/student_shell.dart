import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../providers/app_state.dart';
import '../../widgets/responsive_content.dart';
import '../../widgets/role_switcher.dart';
import 'browse_slots_screen.dart';
import 'reservations_screen.dart';
import 'tutor_request_screen.dart';

class StudentShell extends StatefulWidget {
  const StudentShell({super.key});

  @override
  State<StudentShell> createState() => _StudentShellState();
}

class _StudentShellState extends State<StudentShell> {
  int _index = 0;

  @override
  Widget build(BuildContext context) {
    final pages = [
      const BrowseSlotsScreen(),
      const ReservationsScreen(),
      const TutorRequestScreen(),
    ];
    return Scaffold(
      appBar: AppBar(
        title: const Text('Peer Study'),
        actions: [
          const RoleSwitcher(),
          IconButton(
            tooltip: 'Log out',
            onPressed: () => context.read<AppState>().logout(),
            icon: const Icon(Icons.logout),
          ),
        ],
      ),
      body: ResponsiveContent(child: pages[_index]),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: (value) => setState(() => _index = value),
        destinations: const [
          NavigationDestination(
            icon: Icon(Icons.search),
            label: 'Find sessions',
          ),
          NavigationDestination(
            icon: Icon(Icons.event_note),
            label: 'Reservations',
          ),
          NavigationDestination(
            icon: Icon(Icons.volunteer_activism),
            label: 'Become a tutor',
          ),
        ],
      ),
    );
  }
}
