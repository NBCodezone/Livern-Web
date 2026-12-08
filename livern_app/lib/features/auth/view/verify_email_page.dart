import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/states.dart';
import '../../../data/repositories/auth_repository.dart';
import '../bloc/auth_bloc.dart';
import 'auth_widgets.dart';

/// Shown until the user opens the verification link from their email.
class VerifyEmailPage extends StatefulWidget {
  const VerifyEmailPage({super.key});

  @override
  State<VerifyEmailPage> createState() => _VerifyEmailPageState();
}

class _VerifyEmailPageState extends State<VerifyEmailPage> {
  bool _isResending = false;

  Future<void> _resend() async {
    setState(() => _isResending = true);
    final messenger = ScaffoldMessenger.of(context);
    try {
      await context.read<AuthRepository>().resendVerification();
      messenger.showSnackBar(const SnackBar(content: Text('A new verification email is on its way.')));
    } on ApiException catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) {
        setState(() => _isResending = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AuthBloc>().state;

    return AuthScaffold(
      title: 'Check your email',
      subtitle:
          'We sent a verification link to ${state.user?.email ?? 'your email'}. '
          'Open it on this phone or a computer, then come back here.',
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (state.message != null) ...[
            InfoBanner(
              text: state.message!,
              icon: Icons.info_outline,
              color: AppColors.warning,
              background: AppColors.warningSoft,
            ),
            const SizedBox(height: Gap.m),
          ],
          FilledButton(
            onPressed: () => context.read<AuthBloc>().add(const AuthVerificationChecked()),
            child: const Text('I have verified my email'),
          ),
          const SizedBox(height: Gap.s),
          OutlinedButton(
            onPressed: _isResending ? null : _resend,
            child: Text(_isResending ? 'Sending…' : 'Send the email again'),
          ),
          const SizedBox(height: Gap.s),
          TextButton(
            onPressed: () => context.read<AuthBloc>().add(const AuthSignOutRequested()),
            child: const Text('Use another account'),
          ),
          const SizedBox(height: Gap.s),
          const Center(child: BrandMark(size: 16)),
        ],
      ),
    );
  }
}
