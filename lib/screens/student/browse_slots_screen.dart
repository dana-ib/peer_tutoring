import 'package:flutter/material.dart';

import '../../models/tutoring_slot.dart';
import '../../services/api_service.dart';
import '../../services/notification_service.dart';

class BrowseSlotsScreen extends StatefulWidget {
  const BrowseSlotsScreen({super.key});

  @override
  State<BrowseSlotsScreen> createState() => _BrowseSlotsScreenState();
}

class _BrowseSlotsScreenState extends State<BrowseSlotsScreen> {
  List<TutoringSlot> _slots = [];
  bool _loading = true;
  String _subject = '';
  String _date = '';
  TimeOfDay? _time;
  String? _error;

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
        padding: const EdgeInsets.all(16),
        children: [
          TextField(
            decoration: const InputDecoration(
              labelText: 'Subject',
              prefixIcon: Icon(Icons.menu_book_outlined),
            ),
            onChanged: (value) => _subject = value,
            onSubmitted: (_) => _load(),
          ),
          const SizedBox(height: 10),
          OutlinedButton.icon(
            onPressed: () async {
              final date = await showDatePicker(
                context: context,
                firstDate: DateTime.now(),
                lastDate: DateTime.now().add(const Duration(days: 365)),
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
          const SizedBox(height: 8),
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
          if (_date.isNotEmpty || _time != null || _subject.isNotEmpty)
            Align(
              alignment: Alignment.centerRight,
              child: TextButton(
                onPressed: () {
                  setState(() {
                    _subject = '';
                    _date = '';
                    _time = null;
                  });
                  _load();
                },
                child: const Text('Clear filters'),
              ),
            ),
          const SizedBox(height: 16),
          if (_loading)
            const Center(child: CircularProgressIndicator())
          else if (_error != null)
            Card(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  children: [
                    Text(_error!, textAlign: TextAlign.center),
                    const SizedBox(height: 12),
                    OutlinedButton(
                      onPressed: _load,
                      child: const Text('Try again'),
                    ),
                  ],
                ),
              ),
            )
          else if (_slots.isEmpty)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(32),
                child: Column(
                  children: [
                    Icon(Icons.event_busy, size: 48),
                    SizedBox(height: 8),
                    Text('No available sessions found'),
                  ],
                ),
              ),
            )
          else
            ..._slots.map(
              (slot) => Card(
                margin: const EdgeInsets.only(bottom: 12),
                child: ListTile(
                  contentPadding: const EdgeInsets.all(16),
                  title: Text(
                    slot.subject,
                    style: const TextStyle(fontWeight: FontWeight.bold),
                  ),
                  subtitle: Padding(
                    padding: const EdgeInsets.only(top: 8),
                    child: Text(
                      'Tutor: ${slot.tutorName}\n${slot.date} • ${slot.startTime}-${slot.endTime}\n${slot.room} • ${slot.remainingCapacity} place(s) left',
                    ),
                  ),
                  trailing: FilledButton(
                    onPressed: () => _reserve(slot),
                    child: const Text('Reserve'),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}
