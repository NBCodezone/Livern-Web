import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/utils/formatters.dart';
import '../../../core/widgets/states.dart';
import '../../../data/models/alert.dart';
import '../../../data/models/event.dart';
import '../../../data/models/household.dart';
import '../../../data/models/insights.dart';

/// A round icon badge used at the start of every row.
class RowIcon extends StatelessWidget {
  const RowIcon(this.icon, {super.key, this.color = AppColors.brand});

  final IconData icon;
  final Color color;

  @override
  Widget build(BuildContext context) => Container(
    width: 34,
    height: 34,
    decoration: BoxDecoration(color: color.withValues(alpha: 0.12), shape: BoxShape.circle),
    child: Icon(icon, size: 18, color: color),
  );
}

class AlertTile extends StatelessWidget {
  const AlertTile({super.key, required this.alert, this.onTap});

  final HouseholdAlert alert;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final (icon, color) = switch (alert.type) {
      'night_door' => (Icons.door_front_door_outlined, AppColors.danger),
      'morning_inactivity' || 'prolonged_inactivity' => (Icons.hourglass_bottom_rounded, AppColors.danger),
      'device_offline' => (Icons.wifi_off_rounded, AppColors.warning),
      'device_reconnected' => (Icons.wifi_rounded, AppColors.success),
      'low_battery' => (Icons.battery_alert_rounded, AppColors.warning),
      'daily_summary' => (Icons.summarize_outlined, AppColors.brand),
      _ => (Icons.notifications_none_rounded, AppColors.brand),
    };

    return ListTile(
      onTap: onTap ?? () => _showDetails(context),
      leading: RowIcon(icon, color: color),
      title: Text(
        alert.title,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: const TextStyle(fontWeight: FontWeight.w600),
      ),
      subtitle: Text(alert.body, maxLines: 2, overflow: TextOverflow.ellipsis),
      trailing: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          Text(Formatters.dateTime(alert.triggeredAt), style: const TextStyle(fontSize: 11.5, color: AppColors.muted)),
          if (alert.isOpen && !alert.isSummary) ...[
            const SizedBox(height: 4),
            const StatusPill(label: 'Open', color: AppColors.danger),
          ],
        ],
      ),
    );
  }

  void _showDetails(BuildContext context) => showModalBottomSheet<void>(
    context: context,
    showDragHandle: true,
    builder: (context) => SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(Gap.xl, 0, Gap.xl, Gap.xl),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(alert.title, style: Theme.of(context).textTheme.titleLarge),
            const SizedBox(height: Gap.s),
            Text(Formatters.dateTime(alert.triggeredAt), style: const TextStyle(color: AppColors.muted)),
            const SizedBox(height: Gap.l),
            Text(alert.body, style: const TextStyle(height: 1.4)),
            const SizedBox(height: Gap.l),
            Text(
              alert.isOpen
                  ? (alert.isSummary ? 'Daily summary' : 'Still open')
                  : 'Resolved ${Formatters.dateTime(alert.resolvedAt)}',
              style: const TextStyle(color: AppColors.muted, fontSize: 12.5),
            ),
          ],
        ),
      ),
    ),
  );
}

class EventTile extends StatelessWidget {
  const EventTile({super.key, required this.event});

  final HouseholdEvent event;

  @override
  Widget build(BuildContext context) {
    final (icon, color) = switch (event.type) {
      'motion' || 'motion_end' || 'sensing_state' => (Icons.directions_walk_rounded, AppColors.motion),
      'door_open' || 'door_closed' => (Icons.door_front_door_outlined, AppColors.doorOpen),
      'device_offline' => (Icons.wifi_off_rounded, AppColors.warning),
      _ => (Icons.sensors_rounded, AppColors.muted),
    };

    return ListTile(
      leading: RowIcon(icon, color: color),
      title: Text(event.label, style: const TextStyle(fontWeight: FontWeight.w600)),
      subtitle: event.deviceName == null ? null : Text(event.deviceName!, maxLines: 1, overflow: TextOverflow.ellipsis),
      trailing: Text(
        Formatters.dateTime(event.occurredAt),
        style: const TextStyle(fontSize: 11.5, color: AppColors.muted),
      ),
    );
  }
}

class ZoneTile extends StatelessWidget {
  const ZoneTile({super.key, required this.zone});

  final Zone zone;

  @override
  Widget build(BuildContext context) => ListTile(
    leading: RowIcon(Icons.sensors_rounded, color: zone.isMotion ? AppColors.motion : AppColors.muted),
    title: Text(zone.name, style: const TextStyle(fontWeight: FontWeight.w600)),
    subtitle: Text(
      [
        if (zone.rooms.isNotEmpty) zone.rooms.join(', '),
        if (!zone.isMotion && zone.motionSince != null) 'Last motion ${Formatters.relative(zone.motionSince)}',
      ].join(' · '),
      maxLines: 2,
      overflow: TextOverflow.ellipsis,
    ),
    trailing: Column(
      mainAxisAlignment: MainAxisAlignment.center,
      crossAxisAlignment: CrossAxisAlignment.end,
      children: [
        zone.isMotion
            ? const StatusPill(label: 'Motion now', color: AppColors.success)
            : const StatusPill(label: 'Quiet', color: AppColors.muted),
        if (!zone.isHealthy) ...[
          const SizedBox(height: 4),
          StatusPill(label: Formatters.humanize(zone.health!), color: AppColors.warning),
        ],
      ],
    ),
  );
}

class DoorTile extends StatelessWidget {
  const DoorTile({super.key, required this.door});

  final Door door;

  @override
  Widget build(BuildContext context) => ListTile(
    leading: RowIcon(
      door.open == true ? Icons.door_front_door_rounded : Icons.door_front_door_outlined,
      color: door.open == true ? AppColors.doorOpen : AppColors.brand,
    ),
    title: Text(door.name, style: const TextStyle(fontWeight: FontWeight.w600)),
    subtitle: Text(
      [
        if (door.where.isNotEmpty) door.where,
        if (door.changedAt != null) 'Changed ${Formatters.relative(door.changedAt)}',
        if (door.checkedAt != null) 'Checked ${Formatters.relative(door.checkedAt)}',
      ].join(' · '),
      maxLines: 2,
      overflow: TextOverflow.ellipsis,
    ),
    trailing: Column(
      mainAxisAlignment: MainAxisAlignment.center,
      crossAxisAlignment: CrossAxisAlignment.end,
      children: [
        switch (door.open) {
          true => const StatusPill(label: 'Open', color: AppColors.doorOpen),
          false => const StatusPill(label: 'Closed', color: AppColors.success),
          null => const StatusPill(label: 'Unknown', color: AppColors.muted),
        },
        if (door.online == false || door.lowBattery == true) ...[
          const SizedBox(height: 4),
          StatusPill(label: door.online == false ? 'Offline' : 'Low battery', color: AppColors.warning),
        ],
      ],
    ),
  );
}

class DeviceTile extends StatelessWidget {
  const DeviceTile({super.key, required this.device});

  final Device device;

  @override
  Widget build(BuildContext context) {
    final icon = switch (device.type?.toLowerCase() ?? '') {
      final t when t.contains('contact') => Icons.door_front_door_outlined,
      final t when t.contains('plug') => Icons.power_outlined,
      final t when t.contains('pir') || t.contains('motion') || t.contains('widar') => Icons.directions_walk_rounded,
      _ => Icons.memory_rounded,
    };

    return ListTile(
      leading: RowIcon(icon, color: device.online == false ? AppColors.warning : AppColors.brand),
      title: Text(
        device.name,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: const TextStyle(fontWeight: FontWeight.w600),
      ),
      subtitle: Text(
        [if (device.type != null) device.type!, if (device.where.isNotEmpty) device.where].join(' · '),
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
      ),
      trailing: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          switch (device.online) {
            true => const StatusPill(label: 'Online', color: AppColors.success),
            false => const StatusPill(label: 'Offline', color: AppColors.danger),
            null => const StatusPill(label: 'Unknown', color: AppColors.muted),
          },
          if (device.lowBattery == true) ...[
            const SizedBox(height: 4),
            const StatusPill(label: 'Low battery', color: AppColors.warning),
          ],
        ],
      ),
    );
  }
}

class DoorOpeningTile extends StatelessWidget {
  const DoorOpeningTile({super.key, required this.opening});

  final DoorOpening opening;

  @override
  Widget build(BuildContext context) => ListTile(
    leading: RowIcon(Icons.door_front_door_outlined, color: opening.openNow ? AppColors.doorOpen : AppColors.brand),
    title: Text(
      opening.openNow
          ? 'Open since ${_short(opening.opened)}'
          : '${_short(opening.opened)} – ${_short(opening.closed)}',
      style: const TextStyle(fontWeight: FontWeight.w600),
    ),
    subtitle: Text(
      '${opening.door} · ${opening.isInstant ? 'instant (Nami webhook)' : 'from sync'}',
      maxLines: 1,
      overflow: TextOverflow.ellipsis,
    ),
    trailing: opening.openNow
        ? const StatusPill(label: 'Open now', color: AppColors.doorOpen)
        : Text(opening.duration, style: const TextStyle(fontSize: 12.5, color: AppColors.muted)),
  );

  /// "08:31:08" → "08:31".
  static String _short(String time) => time.length >= 5 ? time.substring(0, 5) : time;
}

class MemberTile extends StatelessWidget {
  const MemberTile({super.key, required this.member, this.isYou = false});

  final Member member;
  final bool isYou;

  @override
  Widget build(BuildContext context) => ListTile(
    leading: CircleAvatar(
      radius: 17,
      backgroundColor: AppColors.successSoft,
      child: Text(
        member.name.isEmpty ? '?' : member.name[0].toUpperCase(),
        style: const TextStyle(color: AppColors.brand, fontWeight: FontWeight.w700),
      ),
    ),
    title: Text(isYou ? '${member.name} (you)' : member.name, style: const TextStyle(fontWeight: FontWeight.w600)),
    subtitle: Text(member.email, maxLines: 1, overflow: TextOverflow.ellipsis),
    trailing: StatusPill(
      label: member.role == 'admin' ? 'Admin' : 'Viewer',
      color: member.role == 'admin' ? AppColors.brand : AppColors.muted,
    ),
  );
}
