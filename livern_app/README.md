# LIVERN mobile app

Flutter app for family members (Android and iOS). It talks to the LIVERN web API (`/api/v1`,
documented in `../docs/MOBILE_API.md`). State management: BLoC (`flutter_bloc`).

## Run

```bash
flutter pub get
flutter run                                   # uses the live server
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1   # Android emulator + local "php artisan serve --host=0.0.0.0"
```

The default server is set in `lib/core/config/app_config.dart`. Debug builds allow `http://`;
release builds need HTTPS.

## Structure

```
lib/
  core/        config, API client, secure token storage, theme, shared widgets
  data/        models (JSON → Dart) and repositories (the only code that calls the API)
  services/    push notifications (Firebase Cloud Messaging)
  features/
    auth/        sign in, register, forgot password, verify email   (AuthBloc, AuthFormCubit)
    households/  household list, switch, create, join with code       (HouseholdsBloc)
    household/   household screen, burger menu, Home tab, live updates (HouseholdBloc)
    insights/    Activity tab (day / week / rest) and timeline        (InsightsCubit, TimelineCubit)
    alerts/      Alerts tab and alert settings                        (AlertRulesCubit)
    family/      invite members, create or connect a Nami Place, pair devices (ActionCubit, NamiLinkCubit, PairingCubit)
    more/        More tab (members, home, households, account)
    common/      paged "Show more" lists and shared rows
```

Lists show the latest 5 items with a **Show more** button (`PreviewSection`); the full list opens on
its own page.

Live data: an open household polls `POST /households/{id}/live` every 15 seconds and reloads only
when the server's data version changes. Polling stops while the app is in the background.

## Push notifications (Firebase): to do

The app code is ready. Until Firebase is configured it logs
`Push notifications are off: Firebase is not configured yet` and everything else works.

1. Choose the final app ID first (now `com.example.livern_app`). Firebase is tied to it.
   Change `applicationId`/`namespace` in `android/app/build.gradle.kts` (and move `MainActivity.kt`
   to the matching package) and the bundle ID in Xcode.
2. Create a Firebase project (or use the one the server's `FCM_CREDENTIALS_PATH` belongs to; it
   **must be the same project**).
3. Install the CLIs and configure:
   ```bash
   dart pub global activate flutterfire_cli
   flutterfire configure
   ```
   This adds `google-services.json`, `GoogleService-Info.plist`, `lib/firebase_options.dart` and the
   Google services Gradle plugin.
4. In `lib/services/push_notification_service.dart`, pass the options:
   `await Firebase.initializeApp(options: DefaultFirebaseOptions.currentPlatform);`
   (same in `firebaseBackgroundHandler`).
5. iOS: in Xcode enable **Push Notifications** and **Background Modes → Remote notifications**, and
   upload an APNs key in Firebase → Project settings → Cloud Messaging.
6. Server: set `FCM_CREDENTIALS_PATH` to the Firebase service-account JSON, then
   `php artisan config:cache`.
7. In the app: Alerts → **Turn on** push (admins). Every member who signed in on a phone gets alerts.

## Tests

```bash
flutter analyze
flutter test
```
