import '../../core/network/api_client.dart';
import '../models/alert.dart';
import '../models/alert_rules.dart';
import '../models/event.dart';
import '../models/household.dart';
import '../models/insights.dart';
import '../models/json.dart';
import '../models/timeline.dart';

/// Everything about households, for members (see docs/MOBILE_API.md in the web project).
class HouseholdRepository {
  HouseholdRepository({required ApiClient api}) : _api = api;

  final ApiClient _api;

  Future<List<Household>> households() async => list((await _api.get('/households'))['data'], Household.fromJson);

  Future<Household> createHousehold(String name) async =>
      Household.fromJson(obj((await _api.post('/households', body: {'name': name.trim()}))['data']));

  Future<HouseholdDetail> detail(int householdId) async =>
      HouseholdDetail.fromJson(await _api.get('/households/$householdId'));

  Future<LiveStatus> live(int householdId, {bool fill = false}) async =>
      LiveStatus.fromJson(await _api.post('/households/$householdId/live', query: {'fill': fill ? 1 : null}));

  /// Pull-to-refresh: asks the server to sync from Nami now (skipped when data is fresh).
  Future<void> sync(int householdId) => _api.post('/households/$householdId/sync');

  Future<DayInsights> dayInsights(int householdId, {String? date}) async =>
      DayInsights.fromJson(await _api.get('/households/$householdId/insights', query: {'view': 'day', 'date': date}));

  Future<WeekActivity> weekActivity(int householdId, {String? date}) async => WeekActivity.fromJson(
    await _api.get('/households/$householdId/insights', query: {'view': 'week-activity', 'date': date}),
  );

  Future<WeekRest> weekRest(int householdId, {String? date}) async => WeekRest.fromJson(
    await _api.get('/households/$householdId/insights', query: {'view': 'week-rest', 'date': date}),
  );

  Future<InsightsOverview> overview(int householdId) async =>
      InsightsOverview.fromJson(await _api.get('/households/$householdId/insights', query: {'view': 'overview'}));

  Future<Timeline> timeline(int householdId, {String range = '24h'}) async =>
      Timeline.fromJson(await _api.get('/households/$householdId/timeline', query: {'range': range}));

  Future<PageResult<HouseholdEvent>> events(int householdId, {int page = 1, int perPage = 30}) async =>
      PageResult.fromJson(
        await _api.get('/households/$householdId/events', query: {'page': page, 'per_page': perPage}),
        HouseholdEvent.fromJson,
      );

  Future<PageResult<HouseholdAlert>> alerts(
    int householdId, {
    int page = 1,
    int perPage = 30,
    bool openOnly = false,
  }) async => PageResult.fromJson(
    await _api.get(
      '/households/$householdId/alerts',
      query: {'page': page, 'per_page': perPage, 'open_only': openOnly ? 1 : null},
    ),
    HouseholdAlert.fromJson,
  );

  Future<AlertRules> alertRules(int householdId) async =>
      AlertRules.fromJson(await _api.get('/households/$householdId/alert-rules'));

  Future<AlertRules> saveAlertRules(int householdId, AlertRules rules) async =>
      AlertRules.fromJson(await _api.put('/households/$householdId/alert-rules', body: rules.toJson()));

  Future<String> invite(int householdId, {required String email, required String role}) async => str(
    (await _api.post('/households/$householdId/invitations', body: {'email': email.trim(), 'role': role}))['message'],
    'Invitation sent.',
  );

  /// Joins a household with the code from an invitation email (or the whole invitation
  /// link pasted). Returns the household id.
  Future<int> acceptInvitation(String codeOrLink) async {
    final code = invitationCode(codeOrLink);

    return integer((await _api.post('/invitations/${Uri.encodeComponent(code)}/accept'))['household_id']);
  }

  /// "https://…/invitations/abc123" → "abc123"; a bare code is returned trimmed.
  static String invitationCode(String codeOrLink) {
    final value = codeOrLink.trim();
    final match = RegExp(r'/invitations/([^/?#\s]+)').firstMatch(value);

    return match?.group(1) ?? value;
  }

  Future<NamiPlaces> namiPlaces(int householdId) async =>
      NamiPlaces.fromJson(await _api.get('/households/$householdId/nami/places'));

  Future<void> linkNamiPlace(int householdId, String placeId) =>
      _api.post('/households/$householdId/nami', body: {'place_id': placeId.trim()});

  /// Admin only: creates a new Nami Place for a household without one, links and syncs it.
  Future<void> createNamiPlace(int householdId, {required String placeName, String? zoneName, String? roomName}) =>
      _api.post(
        '/households/$householdId/nami/create',
        body: {
          'place_name': placeName.trim(),
          if (zoneName != null && zoneName.trim().isNotEmpty) 'zone_name': zoneName.trim(),
          if (roomName != null && roomName.trim().isNotEmpty) 'room_name': roomName.trim(),
        },
      );

  /// Admin only: a Nami Setup App link and code for pairing devices (valid about 5 minutes).
  Future<PairingLink> pairingLink(int householdId) async =>
      PairingLink.fromJson(await _api.post('/households/$householdId/nami/pairing-link'));
}
