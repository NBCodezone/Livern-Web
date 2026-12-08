import 'package:flutter/material.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'app.dart';
import 'core/network/api_client.dart';
import 'core/storage/token_storage.dart';
import 'data/repositories/auth_repository.dart';
import 'data/repositories/household_repository.dart';
import 'data/repositories/push_token_repository.dart';
import 'services/push_notification_service.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await initializeDateFormatting();

  final tokens = TokenStorage();
  final api = ApiClient(tokenStorage: tokens);
  final push = PushNotificationService(tokens: PushTokenRepository(api: api));
  await push.initialize();

  runApp(
    LivernApp(
      api: api,
      authRepository: AuthRepository(api: api, tokens: tokens),
      householdRepository: HouseholdRepository(api: api),
      push: push,
    ),
  );
}
