import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/charts.dart';
import '../../../core/widgets/states.dart';
import '../../../data/models/timeline.dart';
import '../../../data/repositories/household_repository.dart';
import '../cubit/timeline_cubit.dart';

/// Motion, door-open and offline marks for every zone and device over 6 h, 24 h or 7 days.
class TimelinePage extends StatelessWidget {
  const TimelinePage({super.key, required this.householdId});

  final int householdId;

  @override
  Widget build(BuildContext context) => BlocProvider(
    create: (context) =>
        TimelineCubit(repository: context.read<HouseholdRepository>(), householdId: householdId)..load(),
    child: Scaffold(
      appBar: AppBar(title: const Text('Timeline')),
      body: BlocBuilder<TimelineCubit, TimelineState>(
        builder: (context, state) {
          final cubit = context.read<TimelineCubit>();
          final timeline = state.timeline;

          return RefreshIndicator(
            onRefresh: cubit.load,
            child: ListView(
              padding: const EdgeInsets.fromLTRB(Gap.l, 0, Gap.l, Gap.xl),
              children: [
                SegmentedButton<String>(
                  showSelectedIcon: false,
                  segments: const [
                    ButtonSegment(value: '6h', label: Text('6 hours')),
                    ButtonSegment(value: '24h', label: Text('24 hours')),
                    ButtonSegment(value: '7d', label: Text('7 days')),
                  ],
                  selected: {state.range},
                  onSelectionChanged: (selection) => cubit.load(selection.first),
                ),
                const SizedBox(height: Gap.m),
                const ChartLegend(
                  entries: {
                    'Motion': AppColors.motion,
                    'Door open': AppColors.doorOpen,
                    'Offline': AppColors.danger,
                    'Health issue': AppColors.warning,
                  },
                ),
                const SizedBox(height: Gap.m),
                if (state.isLoading && timeline == null)
                  const Padding(padding: EdgeInsets.only(top: 80), child: LoadingView())
                else if (state.error != null && timeline == null)
                  ErrorView(message: state.error!, onRetry: cubit.load)
                else if (timeline != null && timeline.groups.isEmpty)
                  const InfoBanner(text: 'No sensors have recorded anything in this period yet.')
                else if (timeline != null)
                  for (final group in timeline.groups) ...[
                    _GroupCard(group: group, timeline: timeline),
                    const SizedBox(height: Gap.m),
                  ],
                if (state.isLoading && timeline != null) const LinearProgressIndicator(),
              ],
            ),
          );
        },
      ),
    ),
  );
}

class _GroupCard extends StatelessWidget {
  const _GroupCard({required this.group, required this.timeline});

  final TimelineGroup group;
  final Timeline timeline;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(Gap.l),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(group.name, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
          const SizedBox(height: Gap.m),
          for (final lane in group.lanes) ...[
            Row(
              children: [
                Expanded(
                  child: Text(
                    lane.name,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600),
                  ),
                ),
                if (lane.summary.isNotEmpty)
                  Text(lane.summary, style: const TextStyle(fontSize: 11.5, color: AppColors.muted)),
              ],
            ),
            const SizedBox(height: 4),
            SegmentBar(segments: lane.segments, height: 12),
            const SizedBox(height: Gap.s),
          ],
          TickRow(ticks: timeline.ticks, maxLabels: 4),
        ],
      ),
    ),
  );
}
