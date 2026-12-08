import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';

/// The "Show more" page for lists the app already has in memory (zones, doors, devices,
/// members, door history).
class SimpleListPage<T> extends StatelessWidget {
  const SimpleListPage({super.key, required this.title, required this.items, required this.itemBuilder, this.header});

  final String title;
  final List<T> items;
  final Widget Function(BuildContext context, T item) itemBuilder;
  final Widget? header;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(title)),
    body: ListView(
      padding: const EdgeInsets.fromLTRB(Gap.l, 0, Gap.l, Gap.xl),
      children: [
        if (header != null) ...[header!, const SizedBox(height: Gap.m)],
        Card(
          child: Column(
            children: [
              for (var i = 0; i < items.length; i++) ...[
                if (i > 0) const Divider(indent: Gap.l, endIndent: Gap.l),
                itemBuilder(context, items[i]),
              ],
            ],
          ),
        ),
      ],
    ),
  );
}

/// Opens a [SimpleListPage].
void openSimpleList<T>(
  BuildContext context, {
  required String title,
  required List<T> items,
  required Widget Function(BuildContext context, T item) itemBuilder,
  Widget? header,
}) => Navigator.of(context).push(
  MaterialPageRoute<void>(
    builder: (_) => SimpleListPage<T>(title: title, items: items, itemBuilder: itemBuilder, header: header),
  ),
);
