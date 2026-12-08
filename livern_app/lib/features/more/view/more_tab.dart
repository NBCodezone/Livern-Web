import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/utils/formatters.dart';
import '../../../core/widgets/preview_section.dart';
import '../../../core/widgets/states.dart';
import '../../../data/models/household.dart';
import '../../../services/push_notification_service.dart';
import '../../auth/bloc/auth_bloc.dart';
import '../../common/pages/simple_list_page.dart';
import '../../common/widgets/tiles.dart';
import '../../family/view/invite_sheet.dart';
import '../../family/view/nami_link_page.dart';
import '../../family/view/pairing_page.dart';
import '../../household/bloc/household_bloc.dart';
import '../../households/view/household_dialogs.dart';

/// Family members and invitations, the home's sensors, other households and the account.
class MoreTab extends StatelessWidget {
  const MoreTab({super.key, required this.household});

  final Household household;

  @override
  Widget build(BuildContext context) {
    final detail = context.select((HouseholdBloc bloc) => bloc.state.detail);
    final user = context.select((AuthBloc bloc) => bloc.state.user);
    final members = detail?.members ?? const <Member>[];
    final current = detail?.household ?? household;
    final pushReady = context.read<PushNotificationService>().isAvailable;

    return ListView(
      padding: const EdgeInsets.fromLTRB(Gap.l, Gap.xs, Gap.l, Gap.xl),
      children: [
        PreviewSection<Member>(
          title: 'Family members',
          icon: Icons.people_outline_rounded,
          // You first, then admins.
          items: [...members]..sort((a, b) => _memberRank(a, user?.id).compareTo(_memberRank(b, user?.id))),
          emptyText: 'Loading members…',
          itemBuilder: (context, member) => MemberTile(member: member, isYou: member.id == user?.id),
          onViewAll: () => openSimpleList<Member>(
            context,
            title: 'Family members',
            items: members,
            itemBuilder: (context, member) => MemberTile(member: member, isYou: member.id == user?.id),
          ),
          trailing: current.isAdmin
              ? IconButton(
                  tooltip: 'Invite a family member',
                  visualDensity: VisualDensity.compact,
                  onPressed: () => showInviteSheet(context, current.id),
                  icon: const Icon(Icons.person_add_alt_1_outlined, color: AppColors.brand),
                )
              : null,
        ),
        const SectionLabel('This home'),
        Card(
          child: Column(
            children: [
              ListTile(
                leading: const RowIcon(Icons.sensors_rounded),
                title: const Text('Sensors', style: TextStyle(fontWeight: FontWeight.w600)),
                subtitle: Text(
                  current.namiConnected
                      ? 'Connected · synced ${Formatters.relative(current.lastSyncAt)}'
                      : 'Not connected yet',
                ),
                trailing: current.isAdmin ? const Icon(Icons.chevron_right_rounded) : null,
                onTap: current.isAdmin ? () => openNamiLink(context, current.id) : null,
              ),
              if (current.isAdmin && current.namiConnected) ...[
                const Divider(indent: Gap.l, endIndent: Gap.l),
                ListTile(
                  leading: const RowIcon(Icons.qr_code_2_rounded),
                  title: const Text('Pair devices', style: TextStyle(fontWeight: FontWeight.w600)),
                  subtitle: const Text('Get a link for the nami Setup App'),
                  trailing: const Icon(Icons.chevron_right_rounded),
                  onTap: () => openPairing(context, current.id),
                ),
              ],
              const Divider(indent: Gap.l, endIndent: Gap.l),
              ListTile(
                leading: const RowIcon(Icons.badge_outlined),
                title: const Text('Your role', style: TextStyle(fontWeight: FontWeight.w600)),
                subtitle: Text(
                  current.isAdmin
                      ? 'Admin: you can change alerts, invite family and connect sensors'
                      : 'Viewer: you see activity and get alerts',
                ),
              ),
            ],
          ),
        ),
        const SectionLabel('Households'),
        Card(
          child: Column(
            children: [
              ListTile(
                leading: const RowIcon(Icons.swap_horiz_rounded),
                title: const Text('Switch household', style: TextStyle(fontWeight: FontWeight.w600)),
                trailing: const Icon(Icons.chevron_right_rounded),
                onTap: () => showHouseholdSwitcher(context),
              ),
              const Divider(indent: Gap.l, endIndent: Gap.l),
              ListTile(
                leading: const RowIcon(Icons.group_add_outlined),
                title: const Text('Join with an invitation code', style: TextStyle(fontWeight: FontWeight.w600)),
                trailing: const Icon(Icons.chevron_right_rounded),
                onTap: () => joinHousehold(context),
              ),
              const Divider(indent: Gap.l, endIndent: Gap.l),
              ListTile(
                leading: const RowIcon(Icons.add_home_outlined),
                title: const Text('Create a household', style: TextStyle(fontWeight: FontWeight.w600)),
                trailing: const Icon(Icons.chevron_right_rounded),
                onTap: () => createHousehold(context),
              ),
            ],
          ),
        ),
        const SectionLabel('Account'),
        Card(
          child: Column(
            children: [
              ListTile(
                leading: CircleAvatar(
                  radius: 17,
                  backgroundColor: AppColors.successSoft,
                  child: Text(
                    (user?.name.isNotEmpty ?? false) ? user!.name[0].toUpperCase() : '?',
                    style: const TextStyle(color: AppColors.brand, fontWeight: FontWeight.w700),
                  ),
                ),
                title: Text(user?.name ?? 'Signed in', style: const TextStyle(fontWeight: FontWeight.w600)),
                subtitle: Text(user?.email ?? ''),
              ),
              const Divider(indent: Gap.l, endIndent: Gap.l),
              ListTile(
                leading: RowIcon(
                  pushReady ? Icons.notifications_active_outlined : Icons.notifications_paused_outlined,
                  color: pushReady ? AppColors.brand : AppColors.warning,
                ),
                title: const Text('Push on this phone', style: TextStyle(fontWeight: FontWeight.w600)),
                subtitle: Text(pushReady ? 'Ready to receive alerts' : 'Not available in this build yet'),
              ),
              const Divider(indent: Gap.l, endIndent: Gap.l),
              ListTile(
                leading: const RowIcon(Icons.logout_rounded, color: AppColors.danger),
                title: const Text(
                  'Sign out',
                  style: TextStyle(fontWeight: FontWeight.w600, color: AppColors.danger),
                ),
                onTap: () => _confirmSignOut(context),
              ),
            ],
          ),
        ),
        const SizedBox(height: Gap.l),
        const Text(
          'LIVERN is a family monitoring service and is not an emergency response service.',
          textAlign: TextAlign.center,
          style: TextStyle(color: AppColors.muted, fontSize: 12),
        ),
      ],
    );
  }

  static int _memberRank(Member member, int? userId) => member.id == userId ? 0 : (member.role == 'admin' ? 1 : 2);

  Future<void> _confirmSignOut(BuildContext context) async {
    final auth = context.read<AuthBloc>();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Sign out?'),
        content: const Text('You will stop getting push alerts on this phone until you sign in again.'),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('Cancel')),
          TextButton(onPressed: () => Navigator.of(context).pop(true), child: const Text('Sign out')),
        ],
      ),
    );
    if (confirmed == true) {
      auth.add(const AuthSignOutRequested());
    }
  }
}
