import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/states.dart';
import '../../../data/repositories/auth_repository.dart';
import '../bloc/auth_form_cubit.dart';
import 'auth_widgets.dart';

class ForgotPasswordPage extends StatefulWidget {
  const ForgotPasswordPage({super.key});

  @override
  State<ForgotPasswordPage> createState() => _ForgotPasswordPageState();
}

class _ForgotPasswordPageState extends State<ForgotPasswordPage> {
  final _formKey = GlobalKey<FormState>();
  final _email = TextEditingController();

  @override
  void dispose() {
    _email.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => BlocProvider(
    create: (context) => AuthFormCubit(context.read<AuthRepository>()),
    child: BlocBuilder<AuthFormCubit, AuthFormState>(
      builder: (context, state) => AuthScaffold(
        showBack: true,
        title: 'Reset your password',
        subtitle: 'We will email you a link to choose a new password.',
        child: Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              FormError(state.error),
              if (state.notice != null) ...[
                InfoBanner(text: state.notice!, icon: Icons.mark_email_read_outlined),
                const SizedBox(height: Gap.m),
              ],
              TextFormField(
                controller: _email,
                keyboardType: TextInputType.emailAddress,
                decoration: const InputDecoration(labelText: 'Email', prefixIcon: Icon(Icons.mail_outline)),
                validator: emailField,
              ),
              const SizedBox(height: Gap.l),
              SubmitButton(
                label: 'Send reset link',
                isBusy: state.isSubmitting,
                onPressed: () {
                  if (_formKey.currentState!.validate()) {
                    context.read<AuthFormCubit>().forgotPassword(_email.text);
                  }
                },
              ),
            ],
          ),
        ),
      ),
    ),
  );
}
