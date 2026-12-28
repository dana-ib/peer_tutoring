import 'package:flutter/material.dart';

import '../../services/api_service.dart';

class ReservationsScreen extends StatefulWidget {
  const ReservationsScreen({super.key});

  @override
  State<ReservationsScreen> createState() => _ReservationsScreenState();
}

class _ReservationsScreenState extends State<ReservationsScreen> {
  List<Map<String, dynamic>> _items = [];
  bool _loading = true;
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
      final data = await ApiService.instance.request(
        'GET',
        'reservations/student_history.php',
      );
      if (!mounted) return;
      setState(() {
        _items = (data['reservations'] as List).cast<Map<String, dynamic>>();
      });
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _items = [];
        _error = error.message;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _items = [];
        _error = 'Could not load reservations. Please try again.';
      });
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  bool _isUpcoming(Map<String, dynamic> item) {
    if (item['status'] != 'reserved') return false;
    final start = _startDateTime(item);
    return start != null && start.isAfter(DateTime.now());
  }

  bool _isPast(Map<String, dynamic> item) {
    final status = item['status']?.toString();
    if (status == 'completed' || status == 'cancelled' || status == 'no_show') {
      return true;
    }
    if (status != 'reserved') return false;
    final start = _startDateTime(item);
    return start == null || !start.isAfter(DateTime.now());
  }

  DateTime? _startDateTime(Map<String, dynamic> item) =>
      DateTime.tryParse('${item['slot_date']} ${item['start_time']}');

  Future<void> _cancel(int id) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Cancel reservation?'),
        content: const Text(
          'This reservation will be released for another student.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Keep'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Cancel'),
          ),
        ],
      ),
    );
    if (!mounted || confirmed != true) return;
    try {
      await ApiService.instance.request(
        'POST',
        'reservations/cancel.php?id=$id',
      );
      await _load();
    } on ApiException catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  Widget _reservationList({
    required bool Function(Map<String, dynamic>) matches,
    required String emptyMessage,
  }) {
    if (_loading) {
      return ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        children: const [
          SizedBox(
            height: 240,
            child: Center(child: CircularProgressIndicator()),
          ),
        ],
      );
    }
    if (_error != null) {
      return ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        children: [
          SizedBox(
            height: 240,
            child: Center(
              child: Column(
                mainAxisSize: MainAxisSize.min,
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
          ),
        ],
      );
    }

    final reservations = _items.where(matches).toList();
    if (reservations.isEmpty) {
      return ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        children: [
          SizedBox(height: 240, child: Center(child: Text(emptyMessage))),
        ],
      );
    }

    return ListView.separated(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.all(16),
      itemCount: reservations.length,
      separatorBuilder: (context, index) => const SizedBox(height: 10),
      itemBuilder: (_, index) {
        final item = reservations[index];
        final status = item['status'].toString();
        final upcoming = _isUpcoming(item);
        return Card(
          child: ListTile(
            title: Text(item['subject'].toString()),
            subtitle: Text(
              'Tutor: ${item['tutor_name']}\n${item['slot_date']} • ${item['start_time']}-${item['end_time']}\n${item['room_name']}',
            ),
            trailing: upcoming
                ? TextButton(
                    onPressed: () => _cancel(int.parse(item['id'].toString())),
                    child: const Text('Cancel'),
                  )
                : Chip(label: Text(status == 'reserved' ? 'expired' : status)),
          ),
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      length: 2,
      child: Column(
        children: [
          const TabBar(
            tabs: [
              Tab(text: 'Upcoming'),
              Tab(text: 'Past'),
            ],
          ),
          Expanded(
            child: TabBarView(
              children: [
                RefreshIndicator(
                  onRefresh: _load,
                  child: _reservationList(
                    matches: _isUpcoming,
                    emptyMessage: 'No upcoming reservations.',
                  ),
                ),
                RefreshIndicator(
                  onRefresh: _load,
                  child: _reservationList(
                    matches: _isPast,
                    emptyMessage: 'No past reservations.',
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
