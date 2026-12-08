import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/utils/formatters.dart';
import '../../../core/widgets/charts.dart';
import '../../../core/widgets/preview_section.dart';
import '../../../core/widgets/states.dart';
import '../../../data/models/alert.dart';
import '../../../data/models/event.dart';
import '../../../data/models/household.dart';
import '../../../data/repositories/household_repository.dart';
import '../../common/pages/paged_list_page.dart';
import '../../common/pages/simple_list_page.dart';
import '../../common/widgets/tiles.dart';
import '../../family/view/nami_link_page.dart';
import '../bloc/household_bloc.dart';

/// At a glance: is everything OK right now, today's numbers, and the latest of each list.
class HomeTab extends StatelessWidget {
  const HomeTab({super.key});

  @override
  Widget build(BuildContext context) => BlocBuilder<HouseholdBloc, HouseholdState>(
    builder: (context, state) {
      final detail = state.detail;
      if (detail == null) {
        return state.status == HouseholdStatus.failure
            ? ErrorView(
                message: state.error ?? 'Could not load this household.',
                onRetry: () => context.read<HouseholdBloc>().add(const HouseholdLoaded()),
              )
            : const LoadingView(message: 'Loading the latest activity…');
      }

      return RefreshIndicator(
        onRefresh: () async {
          final bloc = context.read<HouseholdBloc>()..add(const HouseholdRefreshed());
          await bloc.stream.firstWhere((s) => !s.isRefreshing);
        },
        child: ListView(
          padding: const EdgeInsets.fromLTRB(Gap.l, Gap.xs, Gap.l, Gap.xl),
          children: [
            if (!detail.household.namiConnected) ...[
              _NotLinkedCard(household: detail.household),
              const SizedBox(height: Gap.m),
            ] else ...[
              _StatusCard(detail: detail, lastSyncAt: state.lastSyncAt),
              const SizedBox(height: Gap.m),
            ],
            _TodayGrid(state: state),
            const SizedBox(height: Gap.m),
            _HourlyCard(hourly: detail.today.hourlyMotion),
            const SizedBox(height: Gap.m),
            _OpenAlertsSection(detail: detail),
            const SizedBox(height: Gap.m),
            PreviewSection(
              title: 'Zones',
              icon: Icons.sensors_rounded,
              items: [...detail.zones]..sort((a, b) => (b.isMotion ? 1 : 0) - (a.isMotion ? 1 : 0)),
              emptyText: 'No sensing zones yet.',
              itemBuilder: (context, zone) => ZoneTile(zone: zone),
              onViewAll: () => openSimpleList<Zone>(
                context,
                title: 'Zones',
                items: detail.zones,
                itemBuilder: (context, zone) => ZoneTile(zone: zone),
              ),
            ),
            const SizedBox(height: Gap.m),
            if (detail.doors.isNotEmpty) ...[
              PreviewSection(
                title: 'Doors',
                icon: Icons.door_front_door_outlined,
                items: [...detail.doors]..sort((a, b) => (b.changedAt ?? '').compareTo(a.changedAt ?? '')),
                itemBuilder: (context, door) => DoorTile(door: door),
                onViewAll: () => openSimpleList<Door>(
                  context,
                  title: 'Doors',
                  items: detail.doors,
                  itemBuilder: (context, door) => DoorTile(door: door),
                ),
              ),
              const SizedBox(height: Gap.m),
            ],
            PreviewSection(
              title: 'Devices',
              icon: Icons.devices_other_rounded,
              // Problems first: offline, then low battery.
              items: [...detail.devices]..sort((a, b) => _deviceRank(a).compareTo(_deviceRank(b))),
              emptyText: 'No devices yet.',
              itemBuilder: (context, device) => DeviceTile(device: device),
              onViewAll: () => openSimpleList<Device>(
                context,
                title: 'Devices',
                items: detail.devices,
                itemBuilder: (context, device) => DeviceTile(device: device),
              ),
            ),
            const SizedBox(height: Gap.m),
            PreviewSection<HouseholdEvent>(
              title: 'Recent activity',
              icon: Icons.history_rounded,
              items: state.recentEvents,
              totalCount: state.eventCount,
              emptyText: 'No activity recorded yet.',
              itemBuilder: (context, event) => EventTile(event: event),
              onViewAll: () => _openActivityLog(context, detail.household.id),
            ),
          ],
        ),
      );
    },
  );

  static int _deviceRank(Device device) => device.online == false ? 0 : (device.lowBattery == true ? 1 : 2);

  static void _openActivityLog(BuildContext context, int householdId) {
    final repository = context.read<HouseholdRepository>();
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => PagedListPage<HouseholdEvent>(
          title: 'Activity log',
          fetchPage: (page) => repository.events(householdId, page: page),
          itemBuilder: (context, event) => EventTile(event: event),
        ),
      ),
    );
  }
}

/// Big "right now" card: motion or quiet, and how fresh the data is.
class _StatusCard extends StatelessWidget {
  const _StatusCard({required this.detail, this.lastSyncAt});

  final HouseholdDetail detail;
  final String? lastSyncAt;

  @override
  Widget build(BuildContext context) {
    final movingZones = detail.zones.where((z) => z.isMotion).map((z) => z.name).toList();
    final openDoors = detail.doors.where((d) => d.open == true).map((d) => d.name).toList();
    final problems = [
      if (detail.offlineDevices > 0) '${detail.offlineDevices} device(s) offline',
      if (detail.lowBatteryDevices > 0) '${detail.lowBatteryDevices} low battery',
    ];
    final isMoving = movingZones.isNotEmpty;

    return Container(
      padding: const EdgeInsets.all(Gap.l),
      decoration: BoxDecoration(
        gradient: LinearGradient(
          colors: isMoving ? const [AppColors.brand, AppColors.accent] : const [AppColors.brandDark, Color(0xFF2B5A45)],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(
                isMoving ? Icons.directions_walk_rounded : Icons.nights_stay_outlined,
                color: Colors.white,
                size: 28,
              ),
              const SizedBox(width: Gap.m),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      isMoving ? 'Moving around now' : 'Quiet right now',
                      style: const TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.w700),
                    ),
                    Text(
                      isMoving
                          ? 'Motion in ${movingZones.join(', ')}'
                          : 'Last activity ${Formatters.relative(detail.lastActivityAt)}',
                      style: const TextStyle(color: Colors.white70),
                    ),
                  ],
                ),
              ),
            ],
          ),
          if (openDoors.isNotEmpty || problems.isNotEmpty) ...[
            const SizedBox(height: Gap.m),
            Wrap(
              spacing: Gap.s,
              runSpacing: Gap.xs,
              children: [
                for (final door in openDoors) _HeroChip(icon: Icons.door_front_door_rounded, text: '$door open'),
                for (final problem in problems) _HeroChip(icon: Icons.warning_amber_rounded, text: problem),
              ],
            ),
          ],
          const SizedBox(height: Gap.m),
          Text(
            'Sensors updated ${Formatters.relative(lastSyncAt)}',
            style: const TextStyle(color: Colors.white60, fontSize: 12),
          ),
        ],
      ),
    );
  }
}

class _HeroChip extends StatelessWidget {
  const _HeroChip({required this.icon, required this.text});

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
    decoration: BoxDecoration(color: Colors.white24, borderRadius: BorderRadius.circular(20)),
    child: Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 14, color: Colors.white),
        const SizedBox(width: 4),
        Text(text, style: const TextStyle(color: Colors.white, fontSize: 12)),
      ],
    ),
  );
}

class _NotLinkedCard extends StatelessWidget {
  const _NotLinkedCard({required this.household});

  final Household household;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(Gap.l),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Row(
            children: [
              Icon(Icons.sensors_off_rounded, color: AppColors.warning),
              SizedBox(width: Gap.s),
              Text('No sensors connected yet', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
            ],
          ),
          const SizedBox(height: Gap.s),
          Text(
            household.isAdmin
                ? 'Connect the Nami Place LIVERN set up for this home to start seeing activity.'
                : 'A household admin needs to connect the home\'s sensors.',
            style: const TextStyle(color: AppColors.muted),
          ),
          if (household.isAdmin) ...[
            const SizedBox(height: Gap.m),
            FilledButton.icon(
              onPressed: () => openNamiLink(context, household.id),
              icon: const Icon(Icons.link_rounded),
              label: const Text('Connect sensors'),
            ),
          ],
        ],
      ),
    ),
  );
}

class _TodayGrid extends StatelessWidget {
  const _TodayGrid({required this.state});

  final HouseholdState state;

  @override
  Widget build(BuildContext context) {
    final overview = state.overview;
    final today = state.detail!.today;

    return GridView.count(
      crossAxisCount: 2,
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      mainAxisSpacing: Gap.s,
      crossAxisSpacing: Gap.s,
      childAspectRatio: 2.5,
      children: [
        StatTile(label: 'Active today', value: overview?.todayActivity ?? '—', icon: Icons.directions_walk_rounded),
        StatTile(
          label: 'Out of bed',
          value: overview?.outOfBedToday ?? 'Not yet',
          icon: Icons.wb_sunny_outlined,
          color: AppColors.warning,
        ),
        StatTile(
          label: 'Last night\'s rest',
          value: overview?.lastNightRest ?? '—',
          icon: Icons.bedtime_outlined,
          color: AppColors.rest,
        ),
        StatTile(
          label: 'Door openings',
          value: '${today.doorOpenCount}',
          icon: Icons.door_front_door_outlined,
          color: AppColors.doorOpen,
        ),
      ],
    );
  }
}

class _HourlyCard extends StatelessWidget {
  const _HourlyCard({required this.hourly});

  final List<int> hourly;

  @override
  Widget build(BuildContext context) {
    final values = hourly.length == 24 ? hourly : List.filled(24, 0);

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(Gap.l),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Motion today, by hour', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
            const SizedBox(height: Gap.m),
            MiniBarChart(
              values: values,
              highlightIndex: DateTime.now().hour,
              labels: [for (var h = 0; h < 24; h++) h % 6 == 0 ? h.toString().padLeft(2, '0') : ''],
            ),
          ],
        ),
      ),
    );
  }
}

class _OpenAlertsSection extends StatelessWidget {
  const _OpenAlertsSection({required this.detail});

  final HouseholdDetail detail;

  @override
  Widget build(BuildContext context) {
    final open = detail.openAlerts.where((a) => !a.isSummary).toList();
    final repository = context.read<HouseholdRepository>();

    return PreviewSection<HouseholdAlert>(
      title: 'Needs attention',
      icon: Icons.notifications_active_outlined,
      items: open,
      emptyText: 'All good. No open alerts.',
      itemBuilder: (context, alert) => AlertTile(alert: alert),
      onViewAll: () => Navigator.of(context).push(
        MaterialPageRoute<void>(
          builder: (_) => PagedListPage<HouseholdAlert>(
            title: 'Open alerts',
            fetchPage: (page) => repository.alerts(detail.household.id, page: page, openOnly: true),
            itemBuilder: (context, alert) => AlertTile(alert: alert),
            emptyText: 'No open alerts.',
          ),
        ),
      ),
    );
  }
}
