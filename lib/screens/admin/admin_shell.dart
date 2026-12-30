import 'package:fl_chart/fl_chart.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../providers/app_state.dart';
import '../../services/api_service.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/responsive_content.dart';
import '../../widgets/role_switcher.dart';
import '../../widgets/section_heading.dart';
import '../../widgets/status_badge.dart';

class AdminShell extends StatefulWidget {
  const AdminShell({super.key});

  @override
  State<AdminShell> createState() => _AdminShellState();
}

class _AdminShellState extends State<AdminShell> {
  int _index = 0;
  List<Map<String, dynamic>> _users = [];
  List<Map<String, dynamic>> _tutorRequests = [];
  List<Map<String, dynamic>> _reservations = [];
  List<Map<String, dynamic>> _helpers = [];
  final _reservationSubject = TextEditingController();
  final _reservationTutor = TextEditingController();
  final _reservationStudent = TextEditingController();
  final _reservationRoom = TextEditingController();
  DateTime? _reservationDate;
  bool _reservationsLoading = true;
  String? _reservationsError;
  String? _dashboardError;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    if (mounted) setState(() => _dashboardError = null);
    try {
      final users = await ApiService.instance.request('GET', 'admin/users.php');
      final tutorRequests = await ApiService.instance.request(
        'GET',
        'admin/tutor_requests.php',
      );
      final helpers = await ApiService.instance.request(
        'GET',
        'admin/analytics.php',
      );
      if (!mounted) return;
      setState(() {
        _users = (users['users'] as List).cast<Map<String, dynamic>>();
        _tutorRequests = (tutorRequests['tutor_requests'] as List)
            .cast<Map<String, dynamic>>();
        _helpers = (helpers['top_helpers'] as List)
            .cast<Map<String, dynamic>>();
      });
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() => _dashboardError = error.message);
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(error.message)));
    } catch (_) {
      if (!mounted) return;
      const message = 'Could not load admin dashboard data. Please try again.';
      setState(() => _dashboardError = message);
      ScaffoldMessenger.of(context)
          .showSnackBar(const SnackBar(content: Text(message)));
    }
    await _loadReservations();
  }

  Future<void> _loadReservations() async {
    setState(() {
      _reservationsLoading = true;
      _reservationsError = null;
    });
    final filters = <String, String>{
      if (_reservationDate != null)
        'date': _formatReservationDate(_reservationDate!),
      if (_reservationSubject.text.trim().isNotEmpty)
        'subject': _reservationSubject.text.trim(),
      if (_reservationTutor.text.trim().isNotEmpty)
        'tutor': _reservationTutor.text.trim(),
      if (_reservationStudent.text.trim().isNotEmpty)
        'student': _reservationStudent.text.trim(),
      if (_reservationRoom.text.trim().isNotEmpty)
        'room': _reservationRoom.text.trim(),
    };
    final query = Uri(queryParameters: filters).query;
    try {
      final response = await ApiService.instance.request(
        'GET',
        'admin/reservations.php${query.isEmpty ? '' : '?$query'}',
      );
      if (!mounted) return;
      setState(() {
        _reservations = (response['reservations'] as List)
            .cast<Map<String, dynamic>>();
      });
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _reservations = [];
        _reservationsError = error.message;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _reservations = [];
        _reservationsError = 'Could not load reservations. Please try again.';
      });
    } finally {
      if (mounted) {
        setState(() => _reservationsLoading = false);
      }
    }
  }

  String _formatReservationDate(DateTime date) =>
      '${date.year}-${date.month.toString().padLeft(2, '0')}-${date.day.toString().padLeft(2, '0')}';

  Future<void> _clearReservationFilters() async {
    _reservationSubject.clear();
    _reservationTutor.clear();
    _reservationStudent.clear();
    _reservationRoom.clear();
    setState(() => _reservationDate = null);
    await _loadReservations();
  }

  @override
  void dispose() {
    _reservationSubject.dispose();
    _reservationTutor.dispose();
    _reservationStudent.dispose();
    _reservationRoom.dispose();
    super.dispose();
  }

  Future<void> _setTutorApproval(
    Map<String, dynamic> tutor,
    String status,
  ) async {
    if (context.read<AppState>().role != 'admin') {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Only administrators can manage tutors.')),
      );
      return;
    }
    try {
      await ApiService.instance.request(
        'POST',
        'admin/tutor_permissions.php',
        body: {
          'user_id': int.parse(tutor['id'].toString()),
          'approval_status': status,
        },
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            status == 'approved'
                ? 'Tutor request approved.'
                : 'Tutor request rejected.',
          ),
        ),
      );
      await _load();
    } on ApiException catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(error.message)));
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Could not update tutor request: $error')),
      );
    }
  }

  Future<void> _toggleUser(Map<String, dynamic> user) async {
    try {
      await ApiService.instance.request(
        'POST',
        'admin/tutor_permissions.php',
        body: {
          'user_id': int.parse(user['id'].toString()),
          'is_active': user['is_active'].toString() == '0',
        },
      );
      await _load();
    } on ApiException catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  bool _canMarkCompleted(Map<String, dynamic> reservation) {
    if (reservation['status'] != 'reserved') return false;
    final end = DateTime.tryParse(
      '${reservation['slot_date']} ${reservation['end_time']}',
    );
    return end != null && !end.isAfter(DateTime.now());
  }

  Future<void> _markCompleted(Map<String, dynamic> reservation) async {
    if (context.read<AppState>().role != 'admin') {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Only administrators can complete sessions.'),
        ),
      );
      return;
    }
    try {
      await ApiService.instance.request(
        'POST',
        'admin/complete_reservation.php',
        body: {'reservation_id': int.parse(reservation['id'].toString())},
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Session marked as completed.')),
      );
      await _load();
    } on ApiException catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final pages = [
      RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            const SectionHeading(
              title: 'Registered users',
              subtitle: 'Review account access and role memberships.',
            ),
            if (_users.isEmpty)
              const Card(
                child: EmptyState(
                  icon: Icons.people_outline,
                  title: 'No users to display',
                  message: 'Registered accounts will appear here.',
                ),
              ),
            ..._users.map(
              (user) => Card(
                child: ListTile(
                  title: Text(user['full_name'].toString()),
                  subtitle: Text(
                    '${user['email']}\nRoles: ${(user['roles'] as List?)?.join(', ') ?? user['role']}',
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                  trailing: Switch(
                    value: user['is_active'].toString() == '1',
                    onChanged: (_) => _toggleUser(user),
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
      RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            const SectionHeading(
              title: 'Tutor requests',
              subtitle: 'Review requests and approve eligible tutors.',
            ),
            if (_tutorRequests.isEmpty)
              const Card(
                child: EmptyState(
                  icon: Icons.school_outlined,
                  title: 'No tutor requests',
                  message: 'New applications will appear here for review.',
                ),
              ),
            ..._tutorRequests.map((tutor) {
              final status = tutor['approval_status']?.toString() ?? 'pending';
              final pending = status == 'pending';
              final subjects = tutor['subjects']?.toString();
              return Card(
                margin: const EdgeInsets.only(bottom: 12),
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  tutor['full_name'].toString(),
                                  style: Theme.of(context).textTheme.titleMedium
                                      ?.copyWith(fontWeight: FontWeight.bold),
                                ),
                                Text(tutor['email'].toString()),
                              ],
                            ),
                          ),
                          StatusBadge(
                            label:
                                status[0].toUpperCase() + status.substring(1),
                          ),
                        ],
                      ),
                      const SizedBox(height: 8),
                      Text(
                        'Subjects: ${subjects == null || subjects.isEmpty ? 'None provided' : subjects}',
                      ),
                      const SizedBox(height: 4),
                      Text(
                        'Bio: ${tutor['bio']?.toString().isNotEmpty == true ? tutor['bio'] : 'No bio provided'}',
                      ),
                      const SizedBox(height: 4),
                      Text(
                        'Email verified: ${tutor['is_verified'].toString() == '1' ? 'Yes' : 'No'}',
                      ),
                      if (pending) ...[
                        const SizedBox(height: 12),
                        Wrap(
                          spacing: 8,
                          runSpacing: 8,
                          children: [
                            FilledButton.icon(
                              onPressed: () =>
                                  _setTutorApproval(tutor, 'approved'),
                              icon: const Icon(Icons.check),
                              label: const Text('Approve'),
                            ),
                            OutlinedButton.icon(
                              onPressed: () =>
                                  _setTutorApproval(tutor, 'rejected'),
                              icon: const Icon(Icons.close),
                              label: const Text('Reject'),
                            ),
                          ],
                        ),
                      ],
                    ],
                  ),
                ),
              );
            }),
          ],
        ),
      ),
      RefreshIndicator(
        onRefresh: _loadReservations,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            const SectionHeading(
              title: 'All reservations',
              subtitle: 'Search and review scheduled tutoring sessions.',
            ),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  children: [
                    OutlinedButton.icon(
                      onPressed: () async {
                        final selected = await showDatePicker(
                          context: context,
                          firstDate: DateTime(2000),
                          lastDate: DateTime.now().add(
                            const Duration(days: 365 * 5),
                          ),
                          initialDate: _reservationDate ?? DateTime.now(),
                        );
                        if (!mounted || selected == null) return;
                        setState(() => _reservationDate = selected);
                      },
                      icon: const Icon(Icons.calendar_month),
                      label: Text(
                        _reservationDate == null
                            ? 'Filter by date'
                            : _formatReservationDate(_reservationDate!),
                      ),
                    ),
                    const SizedBox(height: 8),
                    TextField(
                      controller: _reservationSubject,
                      decoration: const InputDecoration(
                        labelText: 'Subject',
                        prefixIcon: Icon(Icons.menu_book_outlined),
                      ),
                      textInputAction: TextInputAction.next,
                    ),
                    const SizedBox(height: 8),
                    TextField(
                      controller: _reservationTutor,
                      decoration: const InputDecoration(
                        labelText: 'Tutor',
                        prefixIcon: Icon(Icons.person_outline),
                      ),
                      textInputAction: TextInputAction.next,
                    ),
                    const SizedBox(height: 8),
                    TextField(
                      controller: _reservationStudent,
                      decoration: const InputDecoration(
                        labelText: 'Student',
                        prefixIcon: Icon(Icons.school_outlined),
                      ),
                      textInputAction: TextInputAction.next,
                    ),
                    const SizedBox(height: 8),
                    TextField(
                      controller: _reservationRoom,
                      decoration: const InputDecoration(
                        labelText: 'Room',
                        prefixIcon: Icon(Icons.meeting_room_outlined),
                      ),
                      textInputAction: TextInputAction.search,
                      onSubmitted: (_) => _loadReservations(),
                    ),
                    const SizedBox(height: 12),
                    Row(
                      children: [
                        Expanded(
                          child: FilledButton(
                            onPressed: _reservationsLoading
                                ? null
                                : _loadReservations,
                            child: _reservationsLoading
                                ? const SizedBox(
                                    width: 18,
                                    height: 18,
                                    child: CircularProgressIndicator(
                                      strokeWidth: 2,
                                    ),
                                  )
                                : const Text('Apply filters'),
                          ),
                        ),
                        const SizedBox(width: 8),
                        TextButton(
                          onPressed: _reservationsLoading
                              ? null
                              : _clearReservationFilters,
                          child: const Text('Clear all'),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 12),
            if (_reservationsLoading)
              const Center(
                child: Padding(
                  padding: EdgeInsets.all(24),
                  child: CircularProgressIndicator(),
                ),
              )
            else if (_reservationsError != null)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Text(
                    'Could not load reservations: $_reservationsError',
                  ),
                ),
              )
            else if (_reservations.isEmpty)
              const Card(
                child: EmptyState(
                  icon: Icons.event_busy_outlined,
                  title: 'No matching reservations',
                  message: 'Try changing or clearing the filters.',
                ),
              )
            else
              ..._reservations.map(
                (item) => Card(
                  child: ListTile(
                    title: Text(
                      '${item['student_name']} → ${item['tutor_name']}',
                    ),
                    subtitle: Text(
                      '${item['subject']} • ${item['slot_date']} ${item['start_time']}\n${item['room_name']}',
                    ),
                    trailing: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        StatusBadge(label: item['status'].toString()),
                        if (_canMarkCompleted(item))
                          IconButton(
                            tooltip: 'Mark session completed',
                            visualDensity: VisualDensity.compact,
                            onPressed: () => _markCompleted(item),
                            icon: const Icon(Icons.task_alt),
                          ),
                      ],
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
      RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            const SectionHeading(
              title: 'Top helpers',
              subtitle: 'Tutors ranked by completed sessions.',
            ),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(20),
                child: SizedBox(
                  height: 300,
                  child: _helpers.isEmpty
                      ? const EmptyState(
                          icon: Icons.bar_chart,
                          title: 'No completed sessions yet',
                          message: 'Analytics will appear after sessions are completed.',
                        )
                      : BarChart(
                          BarChartData(
                            gridData: FlGridData(
                              drawVerticalLine: false,
                              getDrawingHorizontalLine: (value) => FlLine(
                                color: Theme.of(context)
                                    .colorScheme
                                    .outlineVariant,
                                strokeWidth: 1,
                              ),
                            ),
                            barGroups: _helpers.asMap().entries.map((entry) {
                              final value =
                                  int.tryParse(
                                    entry.value['completed_sessions']
                                        .toString(),
                                  ) ??
                                  0;
                              return BarChartGroupData(
                                x: entry.key,
                                barRods: [
                                  BarChartRodData(
                                    toY: value.toDouble(),
                                    color: Theme.of(context)
                                        .colorScheme
                                        .primary,
                                    width: 22,
                                    borderRadius: BorderRadius.circular(7),
                                  ),
                                ],
                              );
                            }).toList(),
                            titlesData: FlTitlesData(
                              topTitles: const AxisTitles(
                                sideTitles: SideTitles(showTitles: false),
                              ),
                              rightTitles: const AxisTitles(
                                sideTitles: SideTitles(showTitles: false),
                              ),
                              bottomTitles: AxisTitles(
                                sideTitles: SideTitles(
                                  showTitles: true,
                                  reservedSize: 56,
                                  interval: 1,
                                  getTitlesWidget: (value, meta) {
                                    final index = value.toInt();
                                    if (index < 0 || index >= _helpers.length) {
                                      return const SizedBox.shrink();
                                    }
                                    return Padding(
                                      padding: const EdgeInsets.only(top: 6),
                                      child: SizedBox(
                                        width: 72,
                                        child: Text(
                                          _helpers[index]['full_name']
                                              .toString(),
                                          maxLines: 2,
                                          overflow: TextOverflow.ellipsis,
                                          textAlign: TextAlign.center,
                                          style: Theme.of(context)
                                              .textTheme
                                              .labelSmall,
                                        ),
                                      ),
                                    );
                                  },
                                ),
                              ),
                            ),
                          ),
                        ),
                ),
              ),
            ),
            ..._helpers.asMap().entries.map(
              (entry) => Card(
                child: ListTile(
                  leading: CircleAvatar(
                    backgroundColor: Theme.of(context)
                        .colorScheme
                        .primaryContainer,
                    child: Text('${entry.key + 1}'),
                  ),
                  title: Text(entry.value['full_name'].toString()),
                  trailing: Text(
                    '${entry.value['completed_sessions']} completed',
                    style: Theme.of(context).textTheme.labelLarge,
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    ];
    return Scaffold(
      appBar: AppBar(
        title: const Text('Admin console'),
        actions: [
          const RoleSwitcher(),
          IconButton(
            onPressed: () => context.read<AppState>().logout(),
            icon: const Icon(Icons.logout),
          ),
        ],
      ),
      body: ResponsiveContent(
        child: Column(
          children: [
            if (_dashboardError != null)
              MaterialBanner(
                content: Text(_dashboardError!),
                actions: [
                  TextButton(onPressed: _load, child: const Text('Retry')),
                ],
              ),
            Expanded(child: pages[_index]),
          ],
        ),
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: (value) => setState(() => _index = value),
        destinations: const [
          NavigationDestination(icon: Icon(Icons.people), label: 'Users'),
          NavigationDestination(
            icon: Icon(Icons.verified_user_outlined),
            label: 'Tutors',
          ),
          NavigationDestination(
            icon: Icon(Icons.list_alt),
            label: 'Reservations',
          ),
          NavigationDestination(
            icon: Icon(Icons.leaderboard),
            label: 'Analytics',
          ),
        ],
      ),
    );
  }
}
