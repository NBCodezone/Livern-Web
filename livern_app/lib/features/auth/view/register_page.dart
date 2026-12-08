import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/theme/app_theme.dart';
import '../../../data/repositories/auth_repository.dart';
import '../bloc/auth_bloc.dart';
import '../bloc/auth_form_cubit.dart';
import 'auth_widgets.dart';

class RegisterPage extends StatelessWidget {
  const RegisterPage({super.key});

  @override
  Widget build(BuildContext context) =>
      BlocProvider(create: (context) => AuthFormCubit(context.read<AuthRepository>()), child: const _RegisterView());
}

class _RegisterView extends StatefulWidget {
  const _RegisterView();

  @override
  State<_RegisterView> createState() => _RegisterViewState();
}

class _RegisterViewState extends State<_RegisterView> {
  final _formKey = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _household = TextEditingController();
  final _password = TextEditingController();

  @override
  void dispose() {
    for (final controller in [_name, _email, _household, _password]) {
      controller.dispose();
    }
    super.dispose();
  }

  void _submit() {
    if (_formKey.currentState!.validate()) {
      context.read<AuthFormCubit>().register(
        name: _name.text,
        email: _email.text,
        householdName: _household.text,
        password: _password.text,
      );
    }
  }

  @override
  Widget build(BuildContext context) => BlocConsumer<AuthFormCubit, AuthFormState>(
    listener: (context, state) {
      if (state.user != null) {
        context.read<AuthBloc>().add(AuthSignedIn(state.user!));
        Navigator.of(context).popUntil((route) => route.isFirst);
      }
    },
    builder: (context, state) => AuthScaffold(
      showBack: true,
      title: 'Create your account',
      subtitle: 'You will be the admin of your household and can invite family later.',
      child: Form(
        key: _formKey,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            FormError(state.fieldErrors.isEmpty ? state.error : null),
            TextFormField(
              controller: _name,
              textInputAction: TextInputAction.next,
              textCapitalization: TextCapitalization.words,
              decoration: InputDecoration(labelText: 'Your name', errorText: state.errorFor('name')),
              validator: (v) => requiredField(v, 'name'),
            ),
            const SizedBox(height: Gap.m),
            TextFormField(
              controller: _email,
              keyboardType: TextInputType.emailAddress,
              textInputAction: TextInputAction.next,
              decoration: InputDecoration(labelText: 'Email', errorText: state.errorFor('email')),
              validator: emailField,
            ),
            const SizedBox(height: Gap.m),
            TextFormField(
              controller: _household,
              textInputAction: TextInputAction.next,
              textCapitalization: TextCapitalization.words,
              decoration: InputDecoration(
                labelText: 'Household name',
                hintText: 'e.g. Mum\'s home',
                errorText: state.errorFor('household_name'),
              ),
              validator: (v) => requiredField(v, 'household name'),
            ),
            const SizedBox(height: Gap.m),
            TextFormField(
              controller: _password,
              obscureText: true,
              textInputAction: TextInputAction.done,
              onFieldSubmitted: (_) => _submit(),
              decoration: InputDecoration(
                labelText: 'Password',
                helperText: 'At least 12 characters, with letters and numbers.',
                errorText: state.errorFor('password'),
              ),
              validator: (v) {
                if (v == null || v.length < 12) {
                  return 'Use at least 12 characters.';
                }

                return RegExp('[A-Za-z]').hasMatch(v) && RegExp('[0-9]').hasMatch(v)
                    ? null
                    : 'Use both letters and numbers.';
              },
            ),
            const SizedBox(height: Gap.l),
            SubmitButton(label: 'Create account', isBusy: state.isSubmitting, onPressed: _submit),
          ],
        ),
      ),
    ),
  );
}
