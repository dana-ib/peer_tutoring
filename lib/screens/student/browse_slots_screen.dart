import 'package:flutter/material.dart';

import '../../models/tutoring_slot.dart';
import '../../services/api_service.dart';
import '../../services/notification_service.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/section_heading.dart';

class BrowseSlotsScreen extends StatefulWidget {
  const BrowseSlotsScreen({super.key});

  @override
  State<BrowseSlotsScreen> createState() => _BrowseSlotsScreenState();
}

class _BrowseSlotsScreenState extends State<BrowseSlotsScreen> {
  final _subjectController = TextEditingController();
  List<TutoringSlot> _slots = [];
  bool _loading = true;
  String _subject = '';
  String _date = '';
  TimeOfDay? _time;
  String? _error;

  @override
  void dispose() {
    _subjectController.dispose();
    super.dispose();
  }

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final filters = <String, String>{
        if (_subject.trim().isNotEmpty) 'subject': _subject.trim(),
        if (_date.isNotEmpty) 'date': _date,
        if (_time != null)
          'time':
              '${_time!.hour.toString().padLeft(2, '0')}:${_time!.minute.toString().padLeft(2, '0')}',
      };
      final query = Uri(queryParameters: filters).query;
      final data = await ApiService.instance.request(
        'GET',
        'slots/search.php${query.isEmpty ? '' : '?$query'}',
      );
      if (!mounted) return;
      _slots = (data['slots'] as List)
          .map((item) => TutoringSlot.fromJson(item as Map<String, dynamic>))
          .toList();
    } on ApiException catch (error) {
      if (!mounted) return;
      _slots = [];
      _error = error.message;
    } catch (_) {
      if (!mounted) return;
      _slots = [];
      _error = 'Could not load study sessions. Please try again.';
    }
    if (mounted) setState(() => _loading = false);
  }

  Future<void> _reserve(TutoringSlot slot) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Reserve this session?'),
        content: Text(
          '${slot.subject} with ${slot.tutorName}\n${slot.date}, ${slot.startTime}-${slot.endTime}\n${slot.room}',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Reserve'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      await ApiService.instance.request(
        'POST',
        'reservations/create.php',
        body: {'slot_id': slot.id},
      );
      await NotificationService.instance.requestPermission();
      final start = DateTime.parse('${slot.date} ${slot.startTime}');
      await NotificationService.instance.schedule(
        slot.id,
        'Tutoring session in one hour',
        '${slot.subject} with ${slot.tutorName} — ${slot.room}',
        start.subtract(const Duration(hours: 1)),
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(const SnackBar(content: Text('Session reserved')));
      await _load();
    } on ApiException catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(20, 24, 20, 32),
        children: [
          SectionHeading(
            title: 'Find a study session',
            subtitle: 'Browse peer tutoring that fits your schedule.',
            trailing: _loading
                ? null
                : Chip(label: Text('${_slots.length} available')),
          ),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(18),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Refine your search',
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                  const SizedBox(height: 14),
                  TextField(
                    controller: _subjectController,
                    decoration: const InputDecoration(
                      labelText: 'Subject',
                      prefixIcon: Icon(Icons.menu_book_outlined),
                    ),
                    onChanged: (value) {
                      setState(() => _subject = value);
                    },
                    onSubmitted: (_) => _load(),
                  ),
                  const SizedBox(height: 12),
                  Wrap(
                    spacing: 10,
                    runSpacing: 10,
                    children: [
                      OutlinedButton.icon(
                        onPressed: () async {
                          final date = await showDatePicker(
                            context: context,
                            firstDate: DateTime.now(),
                            lastDate: DateTime.now().add(
                              const Duration(days: 365),
                            ),
                            initialDate: DateTime.now(),
                          );
                          if (date != null) {
                            _date =
                                '${date.year}-${date.month.toString().padLeft(2, '0')}-${date.day.toString().padLeft(2, '0')}';
                            await _load();
                          }
                        },
                        icon: const Icon(Icons.calendar_month),
                        label: Text(_date.isEmpty ? 'Preferred date' : _date),
                      ),
                      OutlinedButton.icon(
                        onPressed: () async {
                          final time = await showTimePicker(
                            context: context,
                            initialTime: _time ?? TimeOfDay.now(),
                          );
                          if (!mounted || time == null) return;
                          setState(() => _time = time);
                          await _load();
                        },
                        icon: const Icon(Icons.schedule),
                        label: Text(
                          _time == null
                              ? 'Preferred start time'
                              : 'Starting at or after ${_time!.format(context)}',
                        ),
                      ),
                      if (_date.isNotEmpty ||
                          _time != null ||
                          _subject.isNotEmpty)
                        TextButton.icon(
                          onPressed: () {
                            setState(() {
                              _date = '';
                              _time = null;
                            });
                            _subjectController.clear();
                            _load();
                          },
                          icon: const Icon(Icons.close),
                          label: const Text('Clear filters'),
                        ),
                    ],
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 22),
          const SectionHeading(
            title: 'Available sessions',
            subtitle: 'Reserve a place in a session with a peer tutor.',
          ),
          if (_loading)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 52),
              child: Center(child: CircularProgressIndicator()),
            )
          else if (_error != null)
            Card(
              child: EmptyState(
                icon: Icons.cloud_off_outlined,
                title: 'Sessions could not be loaded',
                message: _error!,
                action: OutlinedButton.icon(
                  onPressed: _load,
                  icon: const Icon(Icons.refresh),
                  label: const Text('Try again'),
                ),
              ),
            )
          else if (_slots.isEmpty)
            const Card(
              child: EmptyState(
                icon: Icons.event_busy_outlined,
                title: 'No sessions match your search',
                message: 'Try another subject, date, or start time.',
              ),
            )
          else
            ..._slots.map(
              (slot) => Card(
                margin: const EdgeInsets.only(bottom: 12),
                child: Padding(
                  padding: const EdgeInsets.all(18),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          CircleAvatar(
                            backgroundColor: Theme.of(context)
                                .colorScheme
                                .primaryContainer,
                            child: Icon(
                              Icons.menu_book_outlined,
                              color: Theme.of(context).colorScheme.primary,
                            ),
                          ),
                          const SizedBox(width: 14),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  slot.subject,
                                  style: Theme.of(context)
                                      .textTheme
                                      .titleMedium,
                                ),
                                const SizedBox(height: 2),
                                Text(
                                  'With ${slot.tutorName}',
                                  style: Theme.of(context).textTheme.bodyMedium,
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 16),
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: [
                          Chip(
                            avatar: const Icon(Icons.calendar_today, size: 16),
                            label: Text(slot.date),
                          ),
                          Chip(
                            avatar: const Icon(Icons.schedule, size: 16),
                            label: Text('${slot.startTime}–${slot.endTime}'),
                          ),
                          Chip(
                            avatar: const Icon(
                              Icons.location_on_outlined,
                              size: 16,
                            ),
                            label: Text(slot.room),
                          ),
                          Chip(
                            avatar: const Icon(
                              Icons.event_seat_outlined,
                              size: 16,
                            ),
                            label: Text(
                              '${slot.remainingCapacity} place(s) left',
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 12),
                      Align(
                        alignment: Alignment.centerRight,
                        child: FilledButton.icon(
                          onPressed: () => _reserve(slot),
                          icon: const Icon(Icons.event_available_outlined),
                          label: const Text('Reserve session'),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}
