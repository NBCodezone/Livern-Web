import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/theme/app_theme.dart';
import '../../../data/models/household.dart';
import '../../alerts/cubit/alert_rules_cubit.dart';
import '../../alerts/view/alert_settings_page.dart';
import '../../common/pages/simple_list_page.dart';
import '../../common/widgets/tiles.dart';
import '../../family/view/invite_sheet.dart';
import '../../family/view/nami_link_page.dart';
import '../../family/view/pairing_page.dart';
import '../../households/cubit/shell_tab_cubit.dart';
import '../../households/view/household_dialogs.dart';
import '../bloc/household_bloc.dart';

/// The burger menu: quick ways to every list and to managing the home, sensors and family.
class HouseholdDrawer extends StatelessWidget {
  const HouseholdDrawer({super.key, required this.household, required this.shellContext});

  final Household household;

  /// The household screen's context: menu actions run there after the drawer closes.
  final BuildContext shellContext;

  @override
  Widget build(BuildContext context) {
    final detail = context.select((HouseholdBloc bloc) => bloc.state.detail);
    final current = detail?.household ?? household;
    final tab = context.select((ShellTabCubit cubit) => cubit.state);

    void go(void Function(BuildContext shell) action) {
      Navigator.of(context).pop();
      action(shellContext);
    }

    Widget item(
      IconData icon,
      String title,
      void Function(BuildContext shell) action, {
      String? subtitle,
      bool selected = false,
    }) => ListTile(
      leading: Icon(icon, color: AppColors.brand),
      title: Text(title, style: const TextStyle(fontWeight: FontWeight.w600)),
      subtitle: subtitle == null ? null : Text(subtitle),
      selected: selected,
      selectedTileColor: AppColors.successSoft,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
      onTap: () => go(action),
    );

    return Drawer(
      child: SafeArea(
        child: ListView(
          padding: const EdgeInsets.symmetric(horizontal: Gap.s, vertical: Gap.m),
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(Gap.m, Gap.s, Gap.m, Gap.m),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(current.name, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
                  const SizedBox(height: 2),
                  Text(
                    '${current.isAdmin ? 'Admin' : 'Viewer'} · ${current.namiConnected ? 'Sensors connected' : 'Sensors not connected'}',
                    style: const TextStyle(color: AppColors.muted),
                  ),
                ],
              ),
            ),
            const _Heading('View'),
            item(
              Icons.home_outlined,
              'Home',
              (shell) => shell.read<ShellTabCubit>().show(ShellTab.home),
              selected: tab == ShellTab.home,
            ),
            item(
              Icons.insights_outlined,
              'Activity',
              (shell) => shell.read<ShellTabCubit>().show(ShellTab.activity),
              selected: tab == ShellTab.activity,
            ),
            item(
              Icons.notifications_none_rounded,
              'Alerts',
              (shell) => shell.read<ShellTabCubit>().show(ShellTab.alerts),
              selected: tab == ShellTab.alerts,
            ),
            if (detail != null && detail.doors.isNotEmpty)
              item(
                Icons.door_front_door_outlined,
                'Doors',
                (shell) => openSimpleList<Door>(
                  shell,
                  title: 'Doors',
                  items: detail.doors,
                  itemBuilder: (context, door) => DoorTile(door: door),
                ),
              ),
            if (detail != null && detail.devices.isNotEmpty)
              item(
                Icons.sensors_rounded,
                'All devices',
                (shell) => openSimpleList<Device>(
                  shell,
                  title: 'Devices',
                  items: detail.devices,
                  itemBuilder: (context, device) => DeviceTile(device: device),
                ),
              ),
            const _Heading('Manage'),
            if (current.isAdmin) ...[
              item(
                Icons.add_home_work_outlined,
                'Home & sensors',
                (shell) => openNamiLink(shell, current.id),
                subtitle: current.namiConnected ? 'Connected' : 'Create or connect a place',
              ),
              if (current.namiConnected)
                item(
                  Icons.qr_code_2_rounded,
                  'Pair devices',
                  (shell) => openPairing(shell, current.id),
                  subtitle: 'Link for the nami Setup App',
                ),
              item(Icons.person_add_alt_1_outlined, 'Invite family', (shell) => showInviteSheet(shell, current.id)),
            ],
            item(Icons.tune_rounded, 'Alert settings', (shell) => _openAlertSettings(shell, canEdit: current.isAdmin)),
            item(
              Icons.people_outline_rounded,
              'Family & account',
              (shell) => shell.read<ShellTabCubit>().show(ShellTab.more),
              selected: tab == ShellTab.more,
            ),
            const _Heading('Households'),
            item(Icons.swap_horiz_rounded, 'Switch household', showHouseholdSwitcher),
            item(Icons.group_add_outlined, 'Join with an invitation code', joinHousehold),
            item(Icons.add_home_outlined, 'Create a household', createHousehold),
          ],
        ),
      ),
    );
  }

  static void _openAlertSettings(BuildContext shell, {required bool canEdit}) {
    final cubit = shell.read<AlertRulesCubit>();
    Navigator.of(shell).push(
      MaterialPageRoute<void>(
        builder: (_) => BlocProvider.value(
          value: cubit,
          child: AlertSettingsPage(canEdit: canEdit),
        ),
      ),
    );
  }
}

class _Heading extends StatelessWidget {
  const _Heading(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(Gap.m, Gap.l, Gap.m, Gap.xs),
    child: Text(
      text.toUpperCase(),
      style: const TextStyle(fontSize: 11, letterSpacing: 1.2, fontWeight: FontWeight.w700, color: AppColors.muted),
    ),
  );
}
