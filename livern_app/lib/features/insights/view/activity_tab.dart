import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/charts.dart';
import '../../../core/widgets/preview_section.dart';
import '../../../core/widgets/states.dart';
import '../../../data/models/insights.dart';
import '../../common/pages/simple_list_page.dart';
import '../../common/widgets/tiles.dart';
import '../../household/bloc/household_bloc.dart';
import '../cubit/insights_cubit.dart';
import 'timeline_page.dart';

/// Activity and rest, like the Graphs in the Nami app: one day, or a week of either.
class ActivityTab extends StatelessWidget {
  const ActivityTab({super.key});

  @override
  Widget build(BuildContext context) => BlocBuilder<InsightsCubit, InsightsState>(
    builder: (context, state) {
      final cubit = context.read<InsightsCubit>();

      return RefreshIndicator(
        onRefresh: cubit.load,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(Gap.l, Gap.xs, Gap.l, Gap.xl),
          children: [
            SegmentedButton<InsightsView>(
              showSelectedIcon: false,
              style: const ButtonStyle(visualDensity: VisualDensity.compact),
              segments: const [
                ButtonSegment(value: InsightsView.day, label: Text('Day'), icon: Icon(Icons.today_outlined)),
                ButtonSegment(
                  value: InsightsView.weekActivity,
                  label: Text('Week'),
                  icon: Icon(Icons.bar_chart_rounded),
                ),
                ButtonSegment(value: InsightsView.weekRest, label: Text('Rest'), icon: Icon(Icons.bedtime_outlined)),
              ],
              selected: {state.view},
              onSelectionChanged: (selection) => cubit.showView(selection.first),
            ),
            const SizedBox(height: Gap.s),
            _DateNavigator(state: state),
            const SizedBox(height: Gap.s),
            if (state.status == InsightsStatus.loading && _current(state) == null)
              const Padding(padding: EdgeInsets.only(top: 80), child: LoadingView())
            else if (state.status == InsightsStatus.failure)
              ErrorView(message: state.error ?? 'Could not load activity.', onRetry: cubit.load)
            else
              ...switch (state.view) {
                InsightsView.day => _dayView(context, state.day),
                InsightsView.weekActivity => _weekActivityView(context, state.weekActivity),
                InsightsView.weekRest => _weekRestView(context, state.weekRest),
              },
          ],
        ),
      );
    },
  );

  static Object? _current(InsightsState state) => switch (state.view) {
    InsightsView.day => state.day,
    InsightsView.weekActivity => state.weekActivity,
    InsightsView.weekRest => state.weekRest,
  };

  List<Widget> _dayView(BuildContext context, DayInsights? day) {
    if (day == null) {
      return const [];
    }

    return [
      Row(
        children: [
          Expanded(
            child: StatTile(label: 'Active', value: day.activityTotal, icon: Icons.directions_walk_rounded),
          ),
          const SizedBox(width: Gap.s),
          Expanded(
            child: StatTile(
              label: 'Door openings',
              value: '${day.doorOpenings}',
              icon: Icons.door_front_door_outlined,
              color: AppColors.doorOpen,
            ),
          ),
        ],
      ),
      const SizedBox(height: Gap.m),
      Card(
        child: Padding(
          padding: const EdgeInsets.all(Gap.l),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const Expanded(
                    child: Text('Through the day', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                  ),
                  TextButton.icon(
                    style: TextButton.styleFrom(visualDensity: VisualDensity.compact),
                    onPressed: () => openTimeline(context),
                    icon: const Icon(Icons.timeline_rounded, size: 18),
                    label: const Text('Timeline'),
                  ),
                ],
              ),
              if (day.firstAt != null || day.lastAt != null)
                Text(
                  'First activity ${_clock(day.firstAt)} · last ${_clock(day.lastAt)}',
                  style: const TextStyle(color: AppColors.muted, fontSize: 12.5),
                ),
              const SizedBox(height: Gap.m),
              if (day.lanes.isEmpty)
                const Text('No sensors recorded activity this day.', style: TextStyle(color: AppColors.muted))
              else
                for (final lane in day.lanes) ...[
                  Text(lane.name, style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600)),
                  const SizedBox(height: 4),
                  SegmentBar(segments: lane.segments, nowLeft: day.isToday ? day.nowLeft : null),
                  const SizedBox(height: Gap.s),
                ],
              TickRow(ticks: day.ticks),
              const SizedBox(height: Gap.s),
              const ChartLegend(
                entries: {'Motion': AppColors.motion, 'Door open': AppColors.doorOpen, 'Still': AppColors.still},
              ),
            ],
          ),
        ),
      ),
      const SizedBox(height: Gap.m),
      PreviewSection<DoorOpening>(
        title: 'Door history',
        icon: Icons.door_front_door_outlined,
        // Latest first.
        items: day.doorHistory.reversed.toList(),
        emptyText: 'No door openings recorded this day.',
        itemBuilder: (context, opening) => DoorOpeningTile(opening: opening),
        onViewAll: () => openSimpleList<DoorOpening>(
          context,
          title: 'Door history · ${day.date}',
          items: day.doorHistory.reversed.toList(),
          itemBuilder: (context, opening) => DoorOpeningTile(opening: opening),
        ),
      ),
      const SizedBox(height: Gap.m),
      _RestCard(rest: day.rest, title: 'Last night\'s rest'),
    ];
  }

  List<Widget> _weekActivityView(BuildContext context, WeekActivity? week) {
    if (week == null) {
      return const [];
    }
    final cubit = context.read<InsightsCubit>();

    return [
      Row(
        children: [
          Expanded(
            child: StatTile(label: 'Daily average', value: week.average, icon: Icons.directions_walk_rounded),
          ),
          const SizedBox(width: Gap.s),
          Expanded(
            child: StatTile(
              label: 'Door openings',
              value: '${week.doorOpenings}',
              icon: Icons.door_front_door_outlined,
              color: AppColors.doorOpen,
            ),
          ),
        ],
      ),
      const SizedBox(height: Gap.m),
      Card(
        child: Padding(
          padding: const EdgeInsets.all(Gap.l),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text('Active time per day', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
              const SizedBox(height: Gap.m),
              MiniBarChart(
                height: 110,
                values: week.days.map((d) => d.totalSeconds).toList(),
                labels: week.days.map((d) => d.label).toList(),
              ),
            ],
          ),
        ),
      ),
      const SizedBox(height: Gap.m),
      Card(
        child: Column(
          children: [
            for (var i = week.days.length - 1; i >= 0; i--) ...[
              ListTile(
                onTap: () => cubit.showDay(week.days[i].date),
                title: Text(week.days[i].label, style: const TextStyle(fontWeight: FontWeight.w600)),
                subtitle: Text(
                  week.days[i].firstAt == null ? 'No activity' : '${week.days[i].firstAt} – ${week.days[i].lastAt}',
                ),
                trailing: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(week.days[i].total, style: const TextStyle(fontWeight: FontWeight.w600)),
                    const Icon(Icons.chevron_right_rounded, color: AppColors.muted),
                  ],
                ),
              ),
              if (i > 0) const Divider(indent: Gap.l, endIndent: Gap.l),
            ],
          ],
        ),
      ),
    ];
  }

  List<Widget> _weekRestView(BuildContext context, WeekRest? week) {
    if (week == null) {
      return const [];
    }

    return [
      Row(
        children: [
          Expanded(
            child: StatTile(
              label: 'Average rest',
              value: week.average,
              icon: Icons.bedtime_outlined,
              color: AppColors.rest,
            ),
          ),
          const SizedBox(width: Gap.s),
          Expanded(
            child: StatTile(
              label: 'Nights counted',
              value: '${week.nightsCounted}',
              icon: Icons.calendar_month_outlined,
              color: AppColors.rest,
            ),
          ),
        ],
      ),
      const SizedBox(height: Gap.m),
      Card(
        child: Padding(
          padding: const EdgeInsets.all(Gap.l),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text('Rest per night (18:00 – 12:00)', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
              const SizedBox(height: Gap.m),
              for (final night in week.nights.reversed) ...[
                Row(
                  children: [
                    Expanded(
                      child: Text(night.date, style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600)),
                    ),
                    Text(night.statusText, style: const TextStyle(fontSize: 12.5, color: AppColors.muted)),
                  ],
                ),
                const SizedBox(height: 4),
                SegmentBar(segments: night.segments, background: const Color(0xFFF0F2F1)),
                const SizedBox(height: Gap.m),
              ],
              if (week.nights.isNotEmpty) TickRow(ticks: week.nights.first.ticks),
              const SizedBox(height: Gap.s),
              const ChartLegend(entries: {'Rest': AppColors.rest, 'Awake': Color(0xFFDDE3F3)}),
            ],
          ),
        ),
      ),
    ];
  }

  static String _clock(String? iso) => iso == null || iso.length < 16 ? '—' : iso.substring(11, 16);
}

class _DateNavigator extends StatelessWidget {
  const _DateNavigator({required this.state});

  final InsightsState state;

  @override
  Widget build(BuildContext context) {
    final cubit = context.read<InsightsCubit>();
    final label = switch (state.view) {
      InsightsView.day => state.day?.label ?? 'Today',
      InsightsView.weekActivity => _range(
        state.weekActivity?.days.firstOrNull?.date,
        state.weekActivity?.days.lastOrNull?.date,
      ),
      InsightsView.weekRest => _range(
        state.weekRest?.nights.firstOrNull?.date,
        state.weekRest?.nights.lastOrNull?.date,
      ),
    };

    return Row(
      children: [
        IconButton(
          onPressed: state.previous == null ? null : () => cubit.showDate(state.previous!),
          icon: const Icon(Icons.chevron_left_rounded),
        ),
        Expanded(
          child: Text(
            label,
            textAlign: TextAlign.center,
            style: const TextStyle(fontWeight: FontWeight.w600),
          ),
        ),
        IconButton(
          onPressed: state.next == null ? null : () => cubit.showDate(state.next!),
          icon: const Icon(Icons.chevron_right_rounded),
        ),
      ],
    );
  }

  static String _range(String? from, String? to) => from == null || to == null ? 'This week' : '$from – $to';
}

class _RestCard extends StatelessWidget {
  const _RestCard({required this.rest, required this.title});

  final RestNight rest;
  final String title;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(Gap.l),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(Icons.bedtime_outlined, size: 18, color: AppColors.rest),
              const SizedBox(width: Gap.s),
              Expanded(
                child: Text(title, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
              ),
              Text(rest.statusText, style: const TextStyle(fontWeight: FontWeight.w700)),
            ],
          ),
          const SizedBox(height: Gap.s),
          Text(
            [
              if (rest.bedTime != null) 'To bed ${rest.bedTime}',
              if (rest.outOfBedTime != null) 'Up ${rest.outOfBedTime}',
              if (rest.interruptions > 0) '${rest.interruptions} interruption(s)',
              if (rest.inProgress) 'Resting now',
            ].join(' · '),
            style: const TextStyle(color: AppColors.muted, fontSize: 12.5),
          ),
          const SizedBox(height: Gap.m),
          SegmentBar(segments: rest.segments, background: const Color(0xFFF0F2F1)),
          const SizedBox(height: 4),
          TickRow(ticks: rest.ticks),
        ],
      ),
    ),
  );
}

/// Opens the 6 h / 24 h / 7 day timeline for the open household.
void openTimeline(BuildContext context) {
  final householdId = context.read<HouseholdBloc>().householdId;
  Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => TimelinePage(householdId: householdId)));
}
