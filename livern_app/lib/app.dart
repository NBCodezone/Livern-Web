import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import 'core/network/api_client.dart';
import 'core/theme/app_theme.dart';
import 'core/widgets/states.dart';
import 'data/repositories/auth_repository.dart';
import 'data/repositories/household_repository.dart';
import 'features/auth/bloc/auth_bloc.dart';
import 'features/auth/view/login_page.dart';
import 'features/auth/view/verify_email_page.dart';
import 'features/households/bloc/households_bloc.dart';
import 'features/households/cubit/shell_tab_cubit.dart';
import 'features/households/view/households_gate.dart';
import 'services/push_notification_service.dart';

/// Wires repositories and app-wide BLoCs, then shows the screen for the session state.
class LivernApp extends StatelessWidget {
  const LivernApp({
    super.key,
    required this.api,
    required this.authRepository,
    required this.householdRepository,
    required this.push,
  });

  final ApiClient api;
  final AuthRepository authRepository;
  final HouseholdRepository householdRepository;
  final PushNotificationService push;

  @override
  Widget build(BuildContext context) => MultiRepositoryProvider(
    providers: [
      RepositoryProvider.value(value: api),
      RepositoryProvider.value(value: authRepository),
      RepositoryProvider.value(value: householdRepository),
      RepositoryProvider.value(value: push),
    ],
    child: BlocProvider(
      create: (_) => AuthBloc(authRepository: authRepository, push: push, api: api)..add(const AuthStarted()),
      child: MaterialApp(
        title: 'LIVERN',
        debugShowCheckedModeBanner: false,
        theme: AppTheme.light(),
        home: const _SessionGate(),
      ),
    ),
  );
}

class _SessionGate extends StatelessWidget {
  const _SessionGate();

  @override
  Widget build(BuildContext context) => BlocBuilder<AuthBloc, AuthState>(
    buildWhen: (previous, current) => previous.status != current.status || previous.user?.id != current.user?.id,
    builder: (context, state) => switch (state.status) {
      AuthStatus.unknown => const Scaffold(body: LoadingView()),
      AuthStatus.unauthenticated => const LoginPage(),
      AuthStatus.unverified => const VerifyEmailPage(),
      // A fresh set of household BLoCs per signed-in user.
      AuthStatus.authenticated => MultiBlocProvider(
        key: ValueKey(state.user?.id),
        providers: [
          BlocProvider(create: (context) => HouseholdsBloc(repository: context.read<HouseholdRepository>())),
          BlocProvider(create: (_) => ShellTabCubit()),
        ],
        child: const HouseholdsGate(),
      ),
    },
  );
}
