import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../providers/app_state.dart';
import '../../services/api_service.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/responsive_content.dart';
import '../../widgets/role_switcher.dart';
import '../../widgets/section_heading.dart';
import '../../widgets/status_badge.dart';

class TutorShell extends StatefulWidget {
  const TutorShell({super.key});

  @override
  State<TutorShell> createState() => _TutorShellState();
}

class _TutorShellState extends State<TutorShell> {
  int _index = 0;
  List<Map<String, dynamic>> _slots = [];
  List<Map<String, dynamic>> _bookings = [];
  List<Map<String, dynamic>> _subjects = [];
  List<Map<String, dynamic>> _rooms = [];
  bool _loading = true;
  String? _loadError;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _loadError = null;
    });
    try {
      final slots = await ApiService.instance.request(
        'GET',
        'tutors/slots.php',
      );
      final bookings = await ApiService.instance.request(
        'GET',
        'tutors/bookings.php',
      );
      final subjects = await ApiService.instance.request(
        'GET',
        'slots/subjects.php',
      );
      final rooms = await ApiService.instance.request('GET', 'slots/rooms.php');
      if (!mounted) return;
      setState(() {
        _slots = (slots['slots'] as List).cast<Map<String, dynamic>>();
        _bookings = (bookings['bookings'] as List).cast<Map<String, dynamic>>();
        _subjects = (subjects['subjects'] as List).cast<Map<String, dynamic>>();
        _rooms = (rooms['rooms'] as List).cast<Map<String, dynamic>>();
      });
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() => _loadError = error.message);
    } catch (_) {
      if (!mounted) return;
      setState(
        () => _loadError = 'Could not load tutor workspace. Please try again.',
      );
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _createSlot() => _showSlotEditor();

  Future<void> _editSlot(Map<String, dynamic> slot) async {
    if (!_canEditSlot(slot)) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text(
            'Only future, active slots without reservations can be edited.',
          ),
        ),
      );
      return;
    }
    await _showSlotEditor(slot: slot);
  }

  bool _canEditSlot(Map<String, dynamic> slot) {
    final bookedCount = int.tryParse(slot['booked_count'].toString()) ?? 0;
    if (slot['status'] != 'active' || bookedCount > 0) return false;
    final roomId = int.tryParse(slot['room_id'].toString());
    if (roomId == null ||
        !_rooms.any((room) => room['id'].toString() == roomId.toString())) {
      return false;
    }
    final startAt = DateTime.tryParse(
      '${slot['slot_date']} ${slot['start_time']}',
    );
    return startAt != null && startAt.isAfter(DateTime.now());
  }

  Future<void> _showSlotEditor({Map<String, dynamic>? slot}) async {
    final editing = slot != null;
    int? subjectId = editing
        ? int.tryParse(slot['subject_id'].toString())
        : null;
    int? roomId = editing ? int.tryParse(slot['room_id'].toString()) : null;
    DateTime? date = editing
        ? DateTime.tryParse(slot['slot_date'].toString())
        : null;
    TimeOfDay start = editing
        ? _timeOfDay(slot['start_time'].toString())
        : const TimeOfDay(hour: 10, minute: 0);
    TimeOfDay end = editing
        ? _timeOfDay(slot['end_time'].toString())
        : const TimeOfDay(hour: 11, minute: 0);
    final saved = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (dialogContext, setDialogState) => AlertDialog(
          title: Text(
            editing ? 'Edit availability slot' : 'Create availability slot',
          ),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                DropdownButtonFormField<int>(
                  decoration: const InputDecoration(labelText: 'Subject'),
                  initialValue: subjectId,
                  items: _subjects
                      .map(
                        (subject) => DropdownMenuItem<int>(
                          value: int.parse(subject['id'].toString()),
                          child: Text(subject['name'].toString()),
                        ),
                      )
                      .toList(),
                  onChanged: (value) => setDialogState(() => subjectId = value),
                ),
                const SizedBox(height: 10),
                DropdownButtonFormField<int>(
                  decoration: const InputDecoration(labelText: 'Room'),
                  initialValue: roomId,
                  items: _rooms
                      .map(
                        (room) => DropdownMenuItem<int>(
                          value: int.parse(room['id'].toString()),
                          child: Text(
                            '${room['name']} (${room['capacity']} places)',
                          ),
                        ),
                      )
                      .toList(),
                  onChanged: (value) => setDialogState(() => roomId = value),
                ),
                const SizedBox(height: 10),
                OutlinedButton(
                  onPressed: () async {
                    final selected = await showDatePicker(
                      context: dialogContext,
                      firstDate: DateTime.now(),
                      lastDate: DateTime.now().add(const Duration(days: 365)),
                      initialDate: date ?? DateTime.now(),
                    );
                    if (!dialogContext.mounted) return;
                    if (selected != null) {
                      setDialogState(() => date = selected);
                    }
                  },
                  child: Text(
                    date == null ? 'Select date' : _formatDate(date!),
                  ),
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton(
                        onPressed: () async {
                          final selected = await showTimePicker(
                            context: dialogContext,
                            initialTime: start,
                          );
                          if (!dialogContext.mounted) return;
                          if (selected != null) {
                            setDialogState(() => start = selected);
                          }
                        },
                        child: Text('Start ${start.format(dialogContext)}'),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: OutlinedButton(
                        onPressed: () async {
                          final selected = await showTimePicker(
                            context: dialogContext,
                            initialTime: end,
                          );
                          if (!dialogContext.mounted) return;
                          if (selected != null) {
                            setDialogState(() => end = selected);
                          }
                        },
                        child: Text('End ${end.format(dialogContext)}'),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context, false),
              child: const Text('Cancel'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(context, true),
              child: Text(editing ? 'Save changes' : 'Create'),
            ),
          ],
        ),
      ),
    );
    if (!mounted) return;
    if (saved != true) {
      return;
    }
    if (subjectId == null || roomId == null || date == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Select a subject, room, and date.')),
      );
      return;
    }
    if (start.hour * 60 + start.minute >= end.hour * 60 + end.minute) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('End time must be after start time.')),
      );
      return;
    }
    final dateText = _formatDate(date!);
    final startText =
        '${start.hour.toString().padLeft(2, '0')}:${start.minute.toString().padLeft(2, '0')}';
    final endText =
        '${end.hour.toString().padLeft(2, '0')}:${end.minute.toString().padLeft(2, '0')}';
    try {
      if (editing) {
        await ApiService.instance.request(
          'PUT',
          'slots/update.php',
          body: {
            'slot_id': int.parse(slot['id'].toString()),
            'subject_id': subjectId,
            'room_id': roomId,
            'slot_date': dateText,
            'start_time': startText,
            'end_time': endText,
          },
        );
      } else {
        await ApiService.instance.request(
          'POST',
          'slots/create.php',
          body: {
            'subject_id': subjectId,
            'room_id': roomId,
            'slot_date': dateText,
            'start_time': startText,
            'end_time': endText,
          },
        );
      }
      if (!mounted) return;
      if (editing) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Study slot updated successfully.')),
        );
      }
      await _load();
    } on ApiException catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  TimeOfDay _timeOfDay(String value) {
    final parts = value.split(':');
    return TimeOfDay(hour: int.parse(parts[0]), minute: int.parse(parts[1]));
  }

  String _formatDate(DateTime value) =>
      '${value.year}-${value.month.toString().padLeft(2, '0')}-${value.day.toString().padLeft(2, '0')}';

  Future<void> _deleteSlot(int id) async {
    try {
      await ApiService.instance.request('DELETE', 'slots/delete.php?id=$id');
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
              title: 'Your availability',
              subtitle: 'Create and manage the sessions students can book.',
            ),
            FilledButton.icon(
              onPressed: _createSlot,
              icon: const Icon(Icons.add),
              label: const Text('Create study slot'),
            ),
            const SizedBox(height: 12),
            if (_loading)
              const Center(
                child: Padding(
                  padding: EdgeInsets.all(24),
                  child: CircularProgressIndicator(),
                ),
              )
            else if (_loadError != null)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    children: [
                      Text(_loadError!),
                      TextButton(
                        onPressed: _load,
                        child: const Text('Try again'),
                      ),
                    ],
                  ),
                ),
              )
            else if (_slots.isEmpty)
              const Card(
                child: EmptyState(
                  icon: Icons.event_available_outlined,
                  title: 'No study slots yet',
                  message: 'Create an availability slot to get started.',
                ),
              ),
            ..._slots.map(
              (slot) => Card(
                child: Padding(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 10,
                    vertical: 6,
                  ),
                  child: ListTile(
                    leading: CircleAvatar(
                      backgroundColor: Theme.of(context)
                          .colorScheme
                          .primaryContainer,
                      child: Icon(
                        Icons.menu_book_outlined,
                        color: Theme.of(context).colorScheme.primary,
                      ),
                    ),
                    title: Text(
                      slot['subject'].toString(),
                      style: const TextStyle(fontWeight: FontWeight.w600),
                    ),
                    subtitle: Text(
                      '${slot['slot_date']} • ${slot['start_time']}-${slot['end_time']}\n${slot['room_name']} • ${slot['booked_count']}/${slot['room_capacity']} booked',
                    ),
                    trailing: Wrap(
                      spacing: 2,
                      children: [
                        IconButton(
                          tooltip: _canEditSlot(slot) ? 'Edit slot' : 'Only future slots without reservations can be edited',
                          onPressed: _canEditSlot(slot)
                              ? () => _editSlot(slot)
                              : null,
                          icon: const Icon(Icons.edit_outlined),
                        ),
                        IconButton(
                          tooltip: 'Cancel slot',
                          onPressed: () =>
                              _deleteSlot(int.parse(slot['id'].toString())),
                          icon: const Icon(Icons.delete_outline),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
      RefreshIndicator(
        onRefresh: _load,
        child: _loading
            ? ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                children: const [
                  SizedBox(
                    height: 220,
                    child: Center(child: CircularProgressIndicator()),
                  ),
                ],
              )
            : _loadError != null
            ? ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                children: [
                  SizedBox(
                    height: 240,
                    child: Center(
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Text(_loadError!, textAlign: TextAlign.center),
                          TextButton(
                            onPressed: _load,
                            child: const Text('Try again'),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              )
            : _bookings.isEmpty
            ? ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                children: const [
                  Card(
                    child: EmptyState(
                      icon: Icons.groups_outlined,
                      title: 'No bookings yet',
                      message: 'Student reservations for your sessions will appear here.',
                    ),
                  ),
                ],
              )
            : ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  const SectionHeading(
                    title: 'Your bookings',
                    subtitle: 'Review the students reserved for your sessions.',
                  ),
                  ..._bookings.map(
                    (item) => Card(
                      child: ListTile(
                        leading: CircleAvatar(
                          backgroundColor: Theme.of(context)
                              .colorScheme
                              .secondaryContainer,
                          child: Icon(
                            Icons.person_outline,
                            color: Theme.of(context).colorScheme.secondary,
                          ),
                        ),
                        title: Text(
                          item['student_name'].toString(),
                          style: const TextStyle(fontWeight: FontWeight.w600),
                        ),
                        subtitle: Text(
                          '${item['subject']} • ${item['slot_date']} ${item['start_time']}\n${item['room_name']}\n${item['student_email']}',
                        ),
                        trailing: StatusBadge(label: item['status'].toString()),
                      ),
                    ),
                  ),
                ],
              ),
      ),
    ];
    return Scaffold(
      appBar: AppBar(
        title: const Text('Tutor workspace'),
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
            icon: Icon(Icons.calendar_month),
            label: 'My slots',
          ),
          NavigationDestination(icon: Icon(Icons.people), label: 'Bookings'),
        ],
      ),
    );
  }
}
