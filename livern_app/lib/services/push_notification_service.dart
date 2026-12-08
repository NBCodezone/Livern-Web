import 'dart:async';
import 'dart:io';

import 'package:equatable/equatable.dart';
import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';

import '../data/repositories/push_token_repository.dart';

/// A push alert from the server. `data` carries `alert_id`, `household_id` and `type`.
class PushMessage extends Equatable {
  const PushMessage({required this.title, required this.body, this.householdId, this.alertId, this.type});

  factory PushMessage.fromRemote(RemoteMessage message) => PushMessage(
    title: message.notification?.title ?? 'LIVERN',
    body: message.notification?.body ?? '',
    householdId: int.tryParse('${message.data['household_id'] ?? ''}'),
    alertId: int.tryParse('${message.data['alert_id'] ?? ''}'),
    type: message.data['type'] as String?,
  );

  final String title;
  final String body;
  final int? householdId;
  final int? alertId;
  final String? type;

  @override
  List<Object?> get props => [title, body, householdId, alertId, type];
}

/// Runs when a push arrives while the app is in the background or closed. The system shows
/// the notification itself, so nothing else is needed here.
@pragma('vm:entry-point')
Future<void> firebaseBackgroundHandler(RemoteMessage message) async {
  await Firebase.initializeApp();
}

/// Firebase Cloud Messaging for LIVERN alerts.
///
/// Firebase is optional until it is set up: without `google-services.json` (Android) /
/// `GoogleService-Info.plist` (iOS), [initialize] logs one line and every other method does
/// nothing, so the rest of the app works normally. Setup steps: see README.md.
class PushNotificationService {
  PushNotificationService({required PushTokenRepository tokens}) : _tokens = tokens;

  final PushTokenRepository _tokens;
  final _foreground = StreamController<PushMessage>.broadcast();
  final _opened = StreamController<PushMessage>.broadcast();
  final _subscriptions = <StreamSubscription<Object?>>[];
  StreamSubscription<String>? _tokenRefresh;

  bool _isAvailable = false;
  String? _token;
  PushMessage? _launchMessage;

  /// True once Firebase is configured and started.
  bool get isAvailable => _isAvailable;

  /// Alerts that arrive while the app is open (shown as an in-app banner).
  Stream<PushMessage> get foregroundMessages => _foreground.stream;

  /// Alerts the user tapped in the notification tray.
  Stream<PushMessage> get openedMessages => _opened.stream;

  /// The alert that launched the app from a closed state, if any. Read once.
  PushMessage? takeLaunchMessage() {
    final message = _launchMessage;
    _launchMessage = null;

    return message;
  }

  Future<void> initialize() async {
    try {
      // After `flutterfire configure`, pass `options: DefaultFirebaseOptions.currentPlatform` here.
      await Firebase.initializeApp();
    } catch (error) {
      debugPrint('Push notifications are off: Firebase is not configured yet ($error).');

      return;
    }
    _isAvailable = true;

    FirebaseMessaging.onBackgroundMessage(firebaseBackgroundHandler);
    final messaging = FirebaseMessaging.instance;
    await messaging.setForegroundNotificationPresentationOptions(alert: true, badge: true, sound: true);

    _subscriptions
      ..add(FirebaseMessaging.onMessage.listen((m) => _foreground.add(PushMessage.fromRemote(m))))
      ..add(FirebaseMessaging.onMessageOpenedApp.listen((m) => _opened.add(PushMessage.fromRemote(m))));
    final initial = await messaging.getInitialMessage();
    if (initial != null) {
      _launchMessage = PushMessage.fromRemote(initial);
    }
  }

  /// Asks for permission and registers this phone with the server. Call after sign-in.
  Future<void> registerDevice() async {
    if (!_isAvailable) {
      return;
    }
    try {
      final messaging = FirebaseMessaging.instance;
      final settings = await messaging.requestPermission();
      if (settings.authorizationStatus == AuthorizationStatus.denied) {
        return;
      }
      // The server sends through FCM HTTP v1 `message.token`, which needs this registration
      // token. The newer register()/onRegistered API returns an Installation ID instead.
      // ignore: deprecated_member_use
      _token = await messaging.getToken();
      if (_token != null) {
        await _tokens.register(token: _token!, platform: _platform);
      }
      await _tokenRefresh?.cancel();
      // ignore: deprecated_member_use
      _tokenRefresh = messaging.onTokenRefresh.listen((token) async {
        _token = token;
        await _tokens.register(token: token, platform: _platform);
      });
    } catch (error) {
      debugPrint('Push registration failed: $error');
    }
  }

  /// The current token, so sign-out can remove it from the server.
  String? get currentToken => _token;

  /// Stops sending this phone's token after sign-out.
  Future<void> forgetDevice() async {
    await _tokenRefresh?.cancel();
    _tokenRefresh = null;
    _token = null;
  }

  static String get _platform => Platform.isIOS ? 'ios' : 'android';

  Future<void> dispose() async {
    for (final subscription in _subscriptions) {
      await subscription.cancel();
    }
    await _tokenRefresh?.cancel();
    await _foreground.close();
    await _opened.close();
  }
}
