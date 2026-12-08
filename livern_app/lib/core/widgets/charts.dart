import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../../data/models/insights.dart';
import '../theme/app_theme.dart';

Color segmentColor(String kind) => switch (kind) {
  'motion' => AppColors.motion,
  'open' => AppColors.doorOpen,
  'rest' => AppColors.rest,
  'awake' => const Color(0xFFDDE3F3),
  'offline' => AppColors.danger,
  'nodata' => const Color(0xFFF0F2F1),
  final k when k.startsWith('health') => AppColors.warning,
  _ => AppColors.still,
};

/// One horizontal bar with coloured segments positioned in percent (from the API).
/// Tap a segment to see its time range.
class SegmentBar extends StatelessWidget {
  const SegmentBar({
    super.key,
    required this.segments,
    this.height = 14,
    this.nowLeft,
    this.background = AppColors.still,
  });

  final List<Segment> segments;
  final double height;
  final double? nowLeft;
  final Color background;

  @override
  Widget build(BuildContext context) => SizedBox(
    height: height,
    child: LayoutBuilder(
      builder: (context, constraints) {
        final width = constraints.maxWidth;

        return ClipRRect(
          borderRadius: BorderRadius.circular(height / 2),
          child: Stack(
            children: [
              Positioned.fill(child: ColoredBox(color: background)),
              for (final segment in segments.where((s) => s.kind != 'still'))
                Positioned(
                  left: width * segment.left / 100,
                  width: math.max(2, width * segment.width / 100),
                  top: 0,
                  bottom: 0,
                  child: Tooltip(
                    message: [segment.label, segment.range, segment.duration].where((t) => t.isNotEmpty).join('\n'),
                    triggerMode: TooltipTriggerMode.tap,
                    child: ColoredBox(color: segmentColor(segment.kind)),
                  ),
                ),
              if (nowLeft != null)
                Positioned(
                  left: width * nowLeft! / 100,
                  top: 0,
                  bottom: 0,
                  child: Container(width: 2, color: AppColors.ink),
                ),
            ],
          ),
        );
      },
    ),
  );
}

/// Axis labels under a [SegmentBar], thinned out so they never overlap.
class TickRow extends StatelessWidget {
  const TickRow({super.key, required this.ticks, this.maxLabels = 6});

  final List<Tick> ticks;
  final int maxLabels;

  @override
  Widget build(BuildContext context) {
    if (ticks.isEmpty) {
      return const SizedBox.shrink();
    }
    final step = math.max(1, (ticks.length / maxLabels).ceil());
    final shown = [for (var i = 0; i < ticks.length; i += step) ticks[i]];

    return SizedBox(
      height: 16,
      child: LayoutBuilder(
        builder: (context, constraints) => Stack(
          clipBehavior: Clip.none,
          children: [
            for (final tick in shown)
              Positioned(
                left: math.min(constraints.maxWidth - 28, constraints.maxWidth * tick.left / 100),
                child: Text(tick.label, style: const TextStyle(fontSize: 10.5, color: AppColors.muted)),
              ),
          ],
        ),
      ),
    );
  }
}

/// Vertical bars, e.g. motion per hour today or activity per day.
class MiniBarChart extends StatelessWidget {
  const MiniBarChart({
    super.key,
    required this.values,
    this.labels = const [],
    this.height = 64,
    this.highlightIndex,
    this.color = AppColors.motion,
  });

  final List<num> values;
  final List<String> labels;
  final double height;
  final int? highlightIndex;
  final Color color;

  @override
  Widget build(BuildContext context) {
    final maxValue = values.fold<num>(0, math.max);

    return Column(
      children: [
        SizedBox(
          height: height,
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              for (var i = 0; i < values.length; i++)
                Expanded(
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 1.5),
                    child: FractionallySizedBox(
                      heightFactor: maxValue == 0 ? 0.04 : math.max(0.04, values[i] / maxValue),
                      alignment: Alignment.bottomCenter,
                      child: DecoratedBox(
                        decoration: BoxDecoration(
                          color: values[i] == 0
                              ? AppColors.still
                              : (highlightIndex == null || highlightIndex == i ? color : color.withValues(alpha: 0.45)),
                          borderRadius: BorderRadius.circular(3),
                        ),
                      ),
                    ),
                  ),
                ),
            ],
          ),
        ),
        if (labels.isNotEmpty) ...[
          const SizedBox(height: Gap.xs),
          Row(
            children: [
              for (final label in labels)
                Expanded(
                  child: Text(
                    label,
                    textAlign: TextAlign.center,
                    maxLines: 1,
                    style: const TextStyle(fontSize: 10.5, color: AppColors.muted),
                  ),
                ),
            ],
          ),
        ],
      ],
    );
  }
}

/// A small colour key ("■ Motion  ■ Door open").
class ChartLegend extends StatelessWidget {
  const ChartLegend({super.key, required this.entries});

  final Map<String, Color> entries;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: Gap.m,
    runSpacing: Gap.xs,
    children: [
      for (final entry in entries.entries)
        Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 10,
              height: 10,
              decoration: BoxDecoration(color: entry.value, borderRadius: BorderRadius.circular(3)),
            ),
            const SizedBox(width: 4),
            Text(entry.key, style: const TextStyle(fontSize: 11.5, color: AppColors.muted)),
          ],
        ),
    ],
  );
}
