import 'package:flutter/material.dart';

import '../../services/api_service.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/section_heading.dart';
import '../../widgets/status_badge.dart';

class TutorRequestScreen extends StatefulWidget {
  const TutorRequestScreen({super.key});

  @override
  State<TutorRequestScreen> createState() => _TutorRequestScreenState();
}

class _TutorRequestScreenState extends State<TutorRequestScreen> {
  final _bio = TextEditingController();
  List<Map<String, dynamic>> _subjects = [];
  final Set<int> _selectedSubjectIds = {};
  String _status = 'Not submitted';
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final subjectData = await ApiService.instance.request(
        'GET',
        'slots/subjects.php',
      );
      final profileData = await ApiService.instance.request(
        'GET',
        'tutors/profile.php',
      );
      final profile = profileData['profile'] as Map<String, dynamic>;
      _subjects = (subjectData['subjects'] as List)
          .cast<Map<String, dynamic>>();
      _status = profile['approval_status']?.toString() ?? 'pending';
      _bio.text = profile['bio']?.toString() ?? '';
    } on ApiException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.message)));
      }
    }
    if (mounted) setState(() => _loading = false);
  }

  Future<void> _submit() async {
    if (_selectedSubjectIds.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Select at least one subject')),
      );
      return;
    }
    try {
      await ApiService.instance.request(
        'POST',
        'tutors/profile.php',
        body: {
          'bio': _bio.text.trim(),
          'subject_ids': _selectedSubjectIds.toList(),
        },
      );
      setState(() => _status = 'pending');
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text(
            'Tutor request submitted. An administrator must approve it.',
          ),
        ),
      );
    } on ApiException catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  @override
  void dispose() {
    _bio.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const Center(
        child: Padding(
          padding: EdgeInsets.all(32),
          child: CircularProgressIndicator(),
        ),
      );
    }
    return ListView(
      padding: const EdgeInsets.fromLTRB(20, 24, 20, 32),
      children: [
        const SectionHeading(
          title: 'Become a tutor',
          subtitle: 'Share your strengths and support fellow students.',
        ),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(20),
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
                        Icons.school_outlined,
                        color: Theme.of(context).colorScheme.primary,
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Text(
                        'Application status',
                        style: Theme.of(context).textTheme.titleMedium,
                      ),
                    ),
                    StatusBadge(label: _status),
                  ],
                ),
                const SizedBox(height: 16),
                Text(
                  'Tell students about your experience and the subjects you can help with.',
                  style: Theme.of(context).textTheme.bodyMedium,
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 12),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(20),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Your introduction',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _bio,
                  maxLines: 4,
                  decoration: const InputDecoration(
                    labelText: 'Tutor bio',
                    hintText: 'Describe your experience and approach',
                    alignLabelWithHint: true,
                  ),
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 12),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(20),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Subjects you can support',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                const SizedBox(height: 4),
                Text(
                  'Select at least one subject for your request.',
                  style: Theme.of(context).textTheme.bodyMedium,
                ),
                const SizedBox(height: 14),
                if (_subjects.isEmpty)
                  const EmptyState(
                    icon: Icons.menu_book_outlined,
                    title: 'No subjects are available',
                    message: 'Please try again later.',
                  )
                else
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: _subjects.map((subject) {
                      final id = int.parse(subject['id'].toString());
                      final selected = _selectedSubjectIds.contains(id);
                      return FilterChip(
                        label: Text(subject['name'].toString()),
                        selected: selected,
                        onSelected: (value) {
                          setState(() {
                            if (value) {
                              _selectedSubjectIds.add(id);
                            } else {
                              _selectedSubjectIds.remove(id);
                            }
                          });
                        },
                      );
                    }).toList(),
                  ),
                const SizedBox(height: 20),
                SizedBox(
                  width: double.infinity,
                  child: FilledButton.icon(
                    onPressed: _submit,
                    icon: const Icon(Icons.send_outlined),
                    label: const Text('Submit tutor request'),
                  ),
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}
