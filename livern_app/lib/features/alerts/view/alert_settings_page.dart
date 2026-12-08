import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/states.dart';
import '../../../services/push_notification_service.dart';
import '../cubit/alert_rules_cubit.dart';

/// Which alerts to raise and how to deliver them. Admins edit; viewers see the settings.
class AlertSettingsPage extends StatelessWidget {
  const AlertSettingsPage({super.key, required this.canEdit});

  final bool canEdit;

  @override
  Widget build(BuildContext context) => BlocConsumer<AlertRulesCubit, AlertRulesState>(
    listenWhen: (previous, current) =>
        (current.error != null && current.error != previous.error) ||
        (current.notice != null && current.notice != previous.notice),
    listener: (context, state) =>
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(state.error ?? state.notice!))),
    builder: (context, state) {
      final rules = state.rules;
      final cubit = context.read<AlertRulesCubit>();

      return Scaffold(
        appBar: AppBar(title: const Text('Alert settings')),
        bottomNavigationBar: canEdit && state.hasChanges
            ? SafeArea(
                child: Padding(
                  padding: const EdgeInsets.all(Gap.l),
                  child: FilledButton(
                    onPressed: state.isSaving ? null : cubit.save,
                    child: Text(state.isSaving ? 'Saving…' : 'Save changes'),
                  ),
                ),
              )
            : null,
        body: rules == null
            ? (state.isLoading
                  ? const LoadingView()
                  : ErrorView(message: state.error ?? 'Could not load.', onRetry: cubit.load))
            : AbsorbPointer(
                absorbing: !canEdit,
                child: ListView(
                  padding: const EdgeInsets.fromLTRB(Gap.l, 0, Gap.l, Gap.xl),
                  children: [
                    if (!canEdit)
                      const Padding(
                        padding: EdgeInsets.only(bottom: Gap.m),
                        child: InfoBanner(text: 'Only household admins can change these settings.'),
                      ),
                    if (!context.read<PushNotificationService>().isAvailable)
                      const Padding(
                        padding: EdgeInsets.only(bottom: Gap.m),
                        child: InfoBanner(
                          icon: Icons.notifications_paused_outlined,
                          color: AppColors.warning,
                          background: AppColors.warningSoft,
                          text: 'This app build cannot receive push notifications yet (Firebase is not set up).',
                        ),
                      ),
                    const SectionLabel('Delivery'),
                    _Group(
                      children: [
                        _Switch(
                          icon: Icons.notifications_active_outlined,
                          title: 'Push notifications',
                          subtitle: 'Instant alerts on every family member\'s phone',
                          value: rules.pushEnabled,
                          onChanged: (v) => cubit.edit(rules.copyWith(pushEnabled: v)),
                        ),
                        _Switch(
                          icon: Icons.mail_outline,
                          title: 'Email',
                          subtitle: 'Also send each alert by email',
                          value: rules.emailEnabled,
                          onChanged: (v) => cubit.edit(rules.copyWith(emailEnabled: v)),
                        ),
                      ],
                    ),
                    const SectionLabel('Alerts'),
                    _Group(
                      children: [
                        _Switch(
                          icon: Icons.wb_sunny_outlined,
                          title: 'No activity in the morning',
                          subtitle: 'If nobody moves by ${rules.morningInactivityTime}',
                          value: rules.morningInactivityEnabled,
                          onChanged: (v) => cubit.edit(rules.copyWith(morningInactivityEnabled: v)),
                        ),
                        if (rules.morningInactivityEnabled)
                          _TimeRow(
                            label: 'Check at',
                            value: rules.morningInactivityTime,
                            onChanged: (t) => cubit.edit(rules.copyWith(morningInactivityTime: t)),
                          ),
                        _Switch(
                          icon: Icons.door_front_door_outlined,
                          title: 'Door opened at night',
                          subtitle: 'Between ${rules.nightStart} and ${rules.nightEnd}',
                          value: rules.nightDoorEnabled,
                          onChanged: (v) => cubit.edit(rules.copyWith(nightDoorEnabled: v)),
                        ),
                        if (rules.nightDoorEnabled) ...[
                          _TimeRow(
                            label: 'Night starts',
                            value: rules.nightStart,
                            onChanged: (t) => cubit.edit(rules.copyWith(nightStart: t)),
                          ),
                          _TimeRow(
                            label: 'Night ends',
                            value: rules.nightEnd,
                            onChanged: (t) => cubit.edit(rules.copyWith(nightEnd: t)),
                          ),
                        ],
                        _Switch(
                          icon: Icons.hourglass_bottom_rounded,
                          title: 'No activity for a long time',
                          subtitle: 'After ${_duration(rules.prolongedInactivityMinutes)} without movement',
                          value: rules.prolongedInactivityEnabled,
                          onChanged: (v) => cubit.edit(rules.copyWith(prolongedInactivityEnabled: v)),
                        ),
                        if (rules.prolongedInactivityEnabled)
                          _MinutesRow(
                            value: rules.prolongedInactivityMinutes,
                            onChanged: (m) => cubit.edit(rules.copyWith(prolongedInactivityMinutes: m)),
                          ),
                        _Switch(
                          icon: Icons.wifi_off_rounded,
                          title: 'Device offline',
                          value: rules.offlineAlerts,
                          onChanged: (v) => cubit.edit(rules.copyWith(offlineAlerts: v)),
                        ),
                        _Switch(
                          icon: Icons.battery_alert_rounded,
                          title: 'Low battery',
                          value: rules.lowBatteryAlerts,
                          onChanged: (v) => cubit.edit(rules.copyWith(lowBatteryAlerts: v)),
                        ),
                        _Switch(
                          icon: Icons.summarize_outlined,
                          title: 'Daily summary',
                          subtitle: 'Every day at ${rules.dailySummaryTime}',
                          value: rules.dailySummaryEnabled,
                          onChanged: (v) => cubit.edit(rules.copyWith(dailySummaryEnabled: v)),
                        ),
                        if (rules.dailySummaryEnabled)
                          _TimeRow(
                            label: 'Send at',
                            value: rules.dailySummaryTime,
                            onChanged: (t) => cubit.edit(rules.copyWith(dailySummaryTime: t)),
                          ),
                      ],
                    ),
                    const SizedBox(height: Gap.m),
                    const Text(
                      'Alerts are checked every minute and sent to all household members. '
                      'LIVERN is not an emergency service.',
                      style: TextStyle(color: AppColors.muted, fontSize: 12),
                    ),
                  ],
                ),
              ),
      );
    },
  );

  static String _duration(int minutes) => minutes < 60
      ? '$minutes min'
      : (minutes % 60 == 0 ? '${minutes ~/ 60} h' : '${minutes ~/ 60} h ${minutes % 60} min');
}

class _Group extends StatelessWidget {
  const _Group({required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Card(
    child: Column(
      children: [
        for (var i = 0; i < children.length; i++) ...[
          if (i > 0) const Divider(indent: Gap.l, endIndent: Gap.l),
          children[i],
        ],
      ],
    ),
  );
}

class _Switch extends StatelessWidget {
  const _Switch({required this.icon, required this.title, required this.value, required this.onChanged, this.subtitle});

  final IconData icon;
  final String title;
  final String? subtitle;
  final bool value;
  final ValueChanged<bool> onChanged;

  @override
  Widget build(BuildContext context) => SwitchListTile(
    dense: true,
    secondary: Icon(icon, color: AppColors.brand, size: 22),
    title: Text(title, style: const TextStyle(fontWeight: FontWeight.w600)),
    subtitle: subtitle == null ? null : Text(subtitle!),
    value: value,
    onChanged: onChanged,
  );
}

class _TimeRow extends StatelessWidget {
  const _TimeRow({required this.label, required this.value, required this.onChanged});

  final String label;
  final String value;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) => ListTile(
    contentPadding: const EdgeInsets.only(left: 56, right: Gap.l),
    title: Text(label),
    trailing: OutlinedButton(
      style: OutlinedButton.styleFrom(visualDensity: VisualDensity.compact),
      onPressed: () async {
        final parts = value.split(':');
        final picked = await showTimePicker(
          context: context,
          initialTime: TimeOfDay(hour: int.tryParse(parts.first) ?? 8, minute: int.tryParse(parts.last) ?? 0),
          builder: (context, child) =>
              MediaQuery(data: MediaQuery.of(context).copyWith(alwaysUse24HourFormat: true), child: child!),
        );
        if (picked != null) {
          onChanged('${picked.hour.toString().padLeft(2, '0')}:${picked.minute.toString().padLeft(2, '0')}');
        }
      },
      child: Text(value),
    ),
  );
}

class _MinutesRow extends StatelessWidget {
  const _MinutesRow({required this.value, required this.onChanged});

  static const _choices = [15, 30, 60, 90, 120, 180, 240, 360, 480, 720, 1440];

  final int value;
  final ValueChanged<int> onChanged;

  @override
  Widget build(BuildContext context) {
    final choices = {..._choices, value}.toList()..sort();

    return ListTile(
      contentPadding: const EdgeInsets.only(left: 56, right: Gap.l),
      title: const Text('Alert after'),
      trailing: DropdownButton<int>(
        value: value,
        underline: const SizedBox.shrink(),
        items: [
          for (final minutes in choices)
            DropdownMenuItem(value: minutes, child: Text(AlertSettingsPage._duration(minutes))),
        ],
        onChanged: (minutes) => minutes == null ? null : onChanged(minutes),
      ),
    );
  }
}
