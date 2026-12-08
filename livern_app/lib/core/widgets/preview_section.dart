import 'package:flutter/material.dart';

import '../config/app_config.dart';
import '../theme/app_theme.dart';

/// A titled card that shows only the first [AppConfig.previewCount] rows (latest first) and a
/// "Show more" button when there are more, so long lists never take over the screen.
class PreviewSection<T> extends StatelessWidget {
  const PreviewSection({
    super.key,
    required this.title,
    required this.items,
    required this.itemBuilder,
    this.icon,
    this.onViewAll,
    this.totalCount,
    this.emptyText = 'Nothing yet.',
    this.trailing,
    this.alwaysShowViewAll = false,
  });

  final String title;
  final IconData? icon;
  final List<T> items;
  final Widget Function(BuildContext context, T item) itemBuilder;
  final VoidCallback? onViewAll;

  /// When the full count is known from the server (paginated lists).
  final int? totalCount;
  final String emptyText;
  final Widget? trailing;

  /// Show "Show more" even when every row fits (for lists with more on the server).
  final bool alwaysShowViewAll;

  @override
  Widget build(BuildContext context) {
    final total = totalCount ?? items.length;
    final preview = items.take(AppConfig.previewCount).toList();
    final showViewAll = onViewAll != null && (alwaysShowViewAll || total > preview.length);

    return Card(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(Gap.l, Gap.m, Gap.s, Gap.xs),
            child: Row(
              children: [
                if (icon != null) ...[Icon(icon, size: 18, color: AppColors.brand), const SizedBox(width: Gap.s)],
                Expanded(
                  child: Text(title, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                ),
                if (total > 0)
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                    decoration: BoxDecoration(color: AppColors.background, borderRadius: BorderRadius.circular(20)),
                    child: Text('$total', style: const TextStyle(fontSize: 12, color: AppColors.muted)),
                  ),
                ?trailing,
                const SizedBox(width: Gap.s),
              ],
            ),
          ),
          if (preview.isEmpty)
            Padding(
              padding: const EdgeInsets.fromLTRB(Gap.l, Gap.xs, Gap.l, Gap.l),
              child: Text(emptyText, style: const TextStyle(color: AppColors.muted)),
            )
          else
            for (var i = 0; i < preview.length; i++) ...[
              if (i > 0) const Divider(indent: Gap.l, endIndent: Gap.l),
              itemBuilder(context, preview[i]),
            ],
          if (showViewAll) ...[
            const Divider(),
            TextButton(
              onPressed: onViewAll,
              style: TextButton.styleFrom(
                shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(bottom: Radius.circular(14))),
              ),
              child: Text(total > preview.length ? 'Show more ($total)' : 'Show more'),
            ),
          ] else
            const SizedBox(height: Gap.xs),
        ],
      ),
    );
  }
}
