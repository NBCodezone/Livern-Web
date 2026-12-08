import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/states.dart';
import '../../../data/models/household.dart';
import '../../../data/repositories/household_repository.dart';
import '../../household/bloc/household_bloc.dart';
import '../cubit/pairing_cubit.dart';

/// Opens "Pair devices" and reloads the household afterwards, so newly paired sensors show.
void openPairing(BuildContext context, int householdId) {
  final householdBloc = context.read<HouseholdBloc>();
  Navigator.of(context)
      .push<void>(MaterialPageRoute(builder: (_) => PairingPage(householdId: householdId)))
      .then((_) => householdBloc.add(const HouseholdRefreshed()));
}

/// Admins create a Nami Setup App link and code (about 5 minutes) and pair sensors with it.
class PairingPage extends StatelessWidget {
  const PairingPage({super.key, required this.householdId});

  final int householdId;

  @override
  Widget build(BuildContext context) => BlocProvider(
    create: (context) => PairingCubit(repository: context.read<HouseholdRepository>(), householdId: householdId),
    child: const _PairingView(),
  );
}

class _PairingView extends StatelessWidget {
  const _PairingView();

  @override
  Widget build(BuildContext context) => BlocBuilder<PairingCubit, PairingState>(
    builder: (context, state) => Scaffold(
      appBar: AppBar(title: const Text('Pair devices')),
      body: ListView(
        padding: const EdgeInsets.all(Gap.l),
        children: [
          const _Steps(),
          const SizedBox(height: Gap.l),
          if (state.error != null) ...[
            InfoBanner(
              text: state.error!,
              icon: Icons.error_outline,
              color: AppColors.danger,
              background: AppColors.dangerSoft,
            ),
            const SizedBox(height: Gap.m),
          ],
          if (state.link != null) ...[_LinkCard(link: state.link!), const SizedBox(height: Gap.l)],
          FilledButton.icon(
            onPressed: state.isLoading ? null : context.read<PairingCubit>().createLink,
            icon: state.isLoading
                ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                : const Icon(Icons.qr_code_2_rounded),
            label: Text(state.link == null ? 'Create pairing link' : 'Create a new link'),
          ),
        ],
      ),
    ),
  );
}

class _Steps extends StatelessWidget {
  const _Steps();

  @override
  Widget build(BuildContext context) {
    const steps = [
      'Create a pairing link here. It works for about 5 minutes.',
      'Open the link on the phone with the nami Setup App, or type the code in that app.',
      'Follow the app to add each sensor. New devices show in LIVERN within a minute.',
    ];

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(Gap.l),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            for (var i = 0; i < steps.length; i++)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: Gap.xs),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    CircleAvatar(
                      radius: 11,
                      backgroundColor: AppColors.successSoft,
                      child: Text('${i + 1}', style: const TextStyle(fontSize: 12, color: AppColors.brand)),
                    ),
                    const SizedBox(width: Gap.m),
                    Expanded(child: Text(steps[i])),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// The code, the link with a copy button, and a countdown until it expires.
class _LinkCard extends StatefulWidget {
  const _LinkCard({required this.link});

  final PairingLink link;

  @override
  State<_LinkCard> createState() => _LinkCardState();
}

class _LinkCardState extends State<_LinkCard> {
  Timer? _ticker;

  @override
  void initState() {
    super.initState();
    _ticker = Timer.periodic(const Duration(seconds: 1), (_) => setState(() {}));
  }

  @override
  void dispose() {
    _ticker?.cancel();
    super.dispose();
  }

  Future<void> _copy(String text, String what) async {
    await Clipboard.setData(ClipboardData(text: text));
    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$what copied')));
    }
  }

  @override
  Widget build(BuildContext context) {
    final link = widget.link;
    final left = link.expiresAt.difference(DateTime.now());
    final expired = left.isNegative || left == Duration.zero;
    final countdown = '${left.inMinutes}:${(left.inSeconds % 60).toString().padLeft(2, '0')}';

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(Gap.l),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (link.code != null) ...[
              const Text('Pairing code', style: TextStyle(color: AppColors.muted)),
              Row(
                children: [
                  Expanded(
                    child: SelectableText(
                      link.code!,
                      style: const TextStyle(
                        fontSize: 30,
                        fontWeight: FontWeight.w800,
                        letterSpacing: 4,
                        color: AppColors.brandDark,
                      ),
                    ),
                  ),
                  IconButton(
                    tooltip: 'Copy code',
                    onPressed: () => _copy(link.code!, 'Code'),
                    icon: const Icon(Icons.copy_rounded),
                  ),
                ],
              ),
            ],
            if (link.url != null) ...[
              const SizedBox(height: Gap.s),
              const Text('Setup link', style: TextStyle(color: AppColors.muted)),
              SelectableText(link.url!, style: const TextStyle(color: AppColors.brand)),
              const SizedBox(height: Gap.s),
              OutlinedButton.icon(
                onPressed: () => _copy(link.url!, 'Link'),
                icon: const Icon(Icons.link_rounded),
                label: const Text('Copy link'),
              ),
            ],
            const SizedBox(height: Gap.m),
            StatusPill(
              label: expired ? 'Expired: create a new link' : 'Expires in $countdown',
              color: expired ? AppColors.danger : AppColors.success,
            ),
          ],
        ),
      ),
    );
  }
}
