import 'package:flutter/material.dart';

class StatusBadge extends StatelessWidget {
  const StatusBadge({super.key, required this.label});

  final String label;

  @override
  Widget build(BuildContext context) {
    final colors = Theme.of(context).colorScheme;
    final normalized = label.toLowerCase();
    final foreground = switch (normalized) {
      'reserved' || 'approved' || 'completed' => const Color(0xFF26734D),
      'cancelled' || 'rejected' || 'no_show' => colors.error,
      'pending' => const Color(0xFF8A6112),
      _ => colors.primary,
    };
    final background = switch (normalized) {
      'reserved' || 'approved' || 'completed' => const Color(0xFFE6F4EC),
      'cancelled' || 'rejected' || 'no_show' => colors.errorContainer,
      'pending' => const Color(0xFFFFF3D8),
      _ => colors.primaryContainer,
    };

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 6),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(
        label,
        style: Theme.of(context).textTheme.labelMedium
            ?.copyWith(color: foreground, fontWeight: FontWeight.w700),
      ),
    );
  }
}
