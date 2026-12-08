import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/states.dart';
import '../../../services/push_notification_service.dart';
import '../../auth/bloc/auth_bloc.dart';
import '../../auth/view/auth_widgets.dart';
import '../../household/view/household_shell.dart';
import '../bloc/households_bloc.dart';
import '../cubit/shell_tab_cubit.dart';
import 'household_dialogs.dart';

/// Signed-in home: loads the user's households and opens the selected one.
/// Also routes push alerts: a tapped alert opens that household's Alerts tab.
class HouseholdsGate extends StatefulWidget {
  const HouseholdsGate({super.key});

  @override
  State<HouseholdsGate> createState() => _HouseholdsGateState();
}

class _HouseholdsGateState extends State<HouseholdsGate> {
  final _subscriptions = <StreamSubscription<PushMessage>>[];

  @override
  void initState() {
    super.initState();
    final push = context.read<PushNotificationService>();
    final launch = push.takeLaunchMessage();
    context.read<HouseholdsBloc>().add(HouseholdsRequested(selectId: launch?.householdId));
    if (launch != null) {
      context.read<ShellTabCubit>().show(ShellTab.alerts);
    }
    _subscriptions
      ..add(push.openedMessages.listen(_openAlert))
      ..add(push.foregroundMessages.listen(_showBanner));
  }

  @override
  void dispose() {
    for (final subscription in _subscriptions) {
      subscription.cancel();
    }
    super.dispose();
  }

  void _openAlert(PushMessage message) {
    if (message.householdId != null) {
      context.read<HouseholdsBloc>().add(HouseholdSelected(message.householdId!));
    }
    context.read<ShellTabCubit>().show(ShellTab.alerts);
  }

  void _showBanner(PushMessage message) {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        duration: const Duration(seconds: 6),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(message.title, style: const TextStyle(fontWeight: FontWeight.w700)),
            if (message.body.isNotEmpty) Text(message.body, maxLines: 2, overflow: TextOverflow.ellipsis),
          ],
        ),
        action: SnackBarAction(label: 'View', onPressed: () => _openAlert(message)),
      ),
    );
  }

  @override
  Widget build(BuildContext context) => BlocConsumer<HouseholdsBloc, HouseholdsState>(
    listenWhen: (previous, current) =>
        (current.actionError != null && current.actionError != previous.actionError) ||
        (current.notice != null && current.notice != previous.notice),
    listener: (context, state) =>
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(state.actionError ?? state.notice!))),
    builder: (context, state) {
      final selected = state.selected;
      if (selected != null) {
        return HouseholdShell(key: ValueKey(selected.id), household: selected);
      }

      return Scaffold(
        body: switch (state.status) {
          HouseholdsStatus.initial || HouseholdsStatus.loading => const LoadingView(),
          HouseholdsStatus.failure => ErrorView(
            message: state.error ?? 'Could not load your households.',
            onRetry: () => context.read<HouseholdsBloc>().add(const HouseholdsRequested()),
          ),
          HouseholdsStatus.ready => const _NoHouseholds(),
        },
      );
    },
  );
}

class _NoHouseholds extends StatelessWidget {
  const _NoHouseholds();

  @override
  Widget build(BuildContext context) {
    final isBusy = context.select((HouseholdsBloc bloc) => bloc.state.isSubmitting);

    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.all(Gap.xl),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Center(child: BrandMark()),
            const SizedBox(height: Gap.xl),
            const Icon(Icons.home_outlined, size: 48, color: AppColors.muted),
            const SizedBox(height: Gap.m),
            const Text(
              'You are not part of a household yet',
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700),
            ),
            const SizedBox(height: Gap.s),
            const Text(
              'Create one for the person you look after, or join a family member\'s household with the code from your invitation email.',
              textAlign: TextAlign.center,
              style: TextStyle(color: AppColors.muted),
            ),
            const SizedBox(height: Gap.xl),
            FilledButton.icon(
              onPressed: isBusy ? null : () => createHousehold(context),
              icon: const Icon(Icons.add_home_outlined),
              label: const Text('Create a household'),
            ),
            const SizedBox(height: Gap.s),
            OutlinedButton.icon(
              onPressed: isBusy ? null : () => joinHousehold(context),
              icon: const Icon(Icons.group_add_outlined),
              label: const Text('Join with a code'),
            ),
            const SizedBox(height: Gap.l),
            TextButton(
              onPressed: () => context.read<AuthBloc>().add(const AuthSignOutRequested()),
              child: const Text('Sign out'),
            ),
          ],
        ),
      ),
    );
  }
}
