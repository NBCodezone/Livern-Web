import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/theme/app_theme.dart';
import '../../../data/repositories/household_repository.dart';
import '../../auth/view/auth_widgets.dart';
import '../cubit/action_cubit.dart';

/// Household admins invite a family member by email. The email has a link and a code for
/// the app; the invited person must sign in with that email address.
void showInviteSheet(BuildContext context, int householdId) {
  final repository = context.read<HouseholdRepository>();
  showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    builder: (_) => BlocProvider(
      create: (_) => ActionCubit(),
      child: _InviteForm(householdId: householdId, repository: repository),
    ),
  );
}

class _InviteForm extends StatefulWidget {
  const _InviteForm({required this.householdId, required this.repository});

  final int householdId;
  final HouseholdRepository repository;

  @override
  State<_InviteForm> createState() => _InviteFormState();
}

class _InviteFormState extends State<_InviteForm> {
  final _formKey = GlobalKey<FormState>();
  final _email = TextEditingController();
  String _role = 'viewer';

  @override
  void dispose() {
    _email.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => BlocConsumer<ActionCubit, ActionState>(
    listener: (context, state) {
      if (state.status == ActionStatus.success) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(state.message!)));
        Navigator.of(context).pop();
      }
    },
    builder: (context, state) => Padding(
      padding: EdgeInsets.fromLTRB(Gap.xl, 0, Gap.xl, MediaQuery.viewInsetsOf(context).bottom + Gap.xl),
      child: Form(
        key: _formKey,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Text('Invite a family member', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
            const SizedBox(height: Gap.xs),
            const Text(
              'They get an email with a link and a code for the app. The invitation is valid for 7 days.',
              style: TextStyle(color: AppColors.muted),
            ),
            const SizedBox(height: Gap.l),
            FormError(state.status == ActionStatus.failure && state.fieldErrors.isEmpty ? state.message : null),
            TextFormField(
              controller: _email,
              autofocus: true,
              keyboardType: TextInputType.emailAddress,
              decoration: InputDecoration(labelText: 'Their email', errorText: state.errorFor('email')),
              validator: emailField,
            ),
            const SizedBox(height: Gap.l),
            SegmentedButton<String>(
              segments: const [
                ButtonSegment(value: 'viewer', label: Text('Viewer'), icon: Icon(Icons.visibility_outlined)),
                ButtonSegment(value: 'admin', label: Text('Admin'), icon: Icon(Icons.admin_panel_settings_outlined)),
              ],
              selected: {_role},
              onSelectionChanged: (selection) => setState(() => _role = selection.first),
            ),
            const SizedBox(height: Gap.s),
            Text(
              _role == 'admin'
                  ? 'Admins can change alerts, invite others and connect sensors.'
                  : 'Viewers see activity and get alerts.',
              style: const TextStyle(color: AppColors.muted, fontSize: 12.5),
            ),
            const SizedBox(height: Gap.xl),
            SubmitButton(
              label: 'Send invitation',
              isBusy: state.isRunning,
              onPressed: () {
                if (_formKey.currentState!.validate()) {
                  context.read<ActionCubit>().run(
                    () => widget.repository.invite(widget.householdId, email: _email.text, role: _role),
                  );
                }
              },
            ),
          ],
        ),
      ),
    ),
  );
}
