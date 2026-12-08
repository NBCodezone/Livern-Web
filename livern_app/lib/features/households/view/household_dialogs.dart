import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/states.dart';
import '../bloc/households_bloc.dart';

/// Asks for one line of text (household name, invitation code) and returns it.
Future<String?> askForText(
  BuildContext context, {
  required String title,
  required String label,
  required String action,
  String? hint,
  String? help,
}) {
  final controller = TextEditingController();

  return showDialog<String>(
    context: context,
    builder: (context) => AlertDialog(
      title: Text(title),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (help != null) ...[
            Text(help, style: const TextStyle(color: AppColors.muted, fontSize: 13)),
            const SizedBox(height: Gap.m),
          ],
          TextField(
            controller: controller,
            autofocus: true,
            textCapitalization: TextCapitalization.sentences,
            decoration: InputDecoration(labelText: label, hintText: hint),
            onSubmitted: (value) => Navigator.of(context).pop(value.trim()),
          ),
        ],
      ),
      actions: [
        TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Cancel')),
        FilledButton(
          style: FilledButton.styleFrom(minimumSize: const Size(88, 40)),
          onPressed: () => Navigator.of(context).pop(controller.text.trim()),
          child: Text(action),
        ),
      ],
    ),
  ).then((value) => (value == null || value.isEmpty) ? null : value);
}

Future<void> createHousehold(BuildContext context) async {
  final bloc = context.read<HouseholdsBloc>();
  final name = await askForText(
    context,
    title: 'New household',
    label: 'Household name',
    hint: 'e.g. Dad\'s flat',
    action: 'Create',
  );
  if (name != null) {
    bloc.add(HouseholdCreated(name));
  }
}

Future<void> joinHousehold(BuildContext context) async {
  final bloc = context.read<HouseholdsBloc>();
  final code = await askForText(
    context,
    title: 'Join a household',
    label: 'Invitation code',
    action: 'Join',
    help: 'Paste the code from your invitation email. You must be signed in with the email that was invited.',
  );
  if (code != null) {
    bloc.add(InvitationAccepted(code));
  }
}

/// Bottom sheet to switch between households, create one or join one.
void showHouseholdSwitcher(BuildContext context) {
  final bloc = context.read<HouseholdsBloc>();
  showModalBottomSheet<void>(
    context: context,
    showDragHandle: true,
    builder: (sheetContext) => BlocProvider.value(
      value: bloc,
      child: BlocBuilder<HouseholdsBloc, HouseholdsState>(
        builder: (context, state) => SafeArea(
          child: ListView(
            shrinkWrap: true,
            children: [
              const Padding(
                padding: EdgeInsets.fromLTRB(Gap.l, 0, Gap.l, Gap.s),
                child: Text('Your households', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
              ),
              for (final household in state.households)
                ListTile(
                  leading: Icon(
                    household.id == state.selectedId ? Icons.radio_button_checked : Icons.radio_button_off,
                    color: AppColors.brand,
                  ),
                  title: Text(household.name, style: const TextStyle(fontWeight: FontWeight.w600)),
                  subtitle: Text(household.namiConnected ? 'Sensors connected' : 'No sensors linked yet'),
                  trailing: StatusPill(
                    label: household.isAdmin ? 'Admin' : 'Viewer',
                    color: household.isAdmin ? AppColors.brand : AppColors.muted,
                  ),
                  onTap: () {
                    bloc.add(HouseholdSelected(household.id));
                    Navigator.of(sheetContext).pop();
                  },
                ),
              const Divider(),
              ListTile(
                leading: const Icon(Icons.add_home_outlined),
                title: const Text('Create a household'),
                onTap: () {
                  Navigator.of(sheetContext).pop();
                  createHousehold(context);
                },
              ),
              ListTile(
                leading: const Icon(Icons.group_add_outlined),
                title: const Text('Join with an invitation code'),
                onTap: () {
                  Navigator.of(sheetContext).pop();
                  joinHousehold(context);
                },
              ),
            ],
          ),
        ),
      ),
    ),
  );
}
