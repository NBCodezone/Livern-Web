import 'package:flutter_test/flutter_test.dart';
import 'package:livern_app/data/models/alert_rules.dart';
import 'package:livern_app/data/models/event.dart';
import 'package:livern_app/data/models/household.dart';
import 'package:livern_app/data/models/insights.dart';
import 'package:livern_app/data/repositories/household_repository.dart';

/// Shapes copied from real `/api/v1` responses (trimmed).
void main() {
  test('household detail parses devices, zones, doors and open alerts', () {
    final detail = HouseholdDetail.fromJson({
      'household': {'id': 6, 'name': 'Test', 'time_zone': 'Europe/Oslo', 'role': 'admin', 'nami_connected': true},
      'devices': [
        {
          'id': 2,
          'name': 'Door Sensor',
          'type': 'ContactSwitch',
          'zone': 'Ground Floor',
          'room': 'Living Room',
          'online': false,
        },
      ],
      'members': [
        {'id': 8, 'name': 'Nisal', 'email': 'n@example.test', 'role': 'admin'},
      ],
      'today': {'event_count': 88, 'door_open_count': 1, 'hourly_motion': List.filled(24, 0)},
      'zones': [
        {
          'id': 'z1',
          'name': 'Ground Floor',
          'rooms': [
            {'id': 'r1', 'name': 'Living Room'},
          ],
          'health': 'healthy',
          'is_motion': true,
        },
      ],
      'doors': [
        {
          'id': 2,
          'name': 'Door Sensor',
          'where': 'Ground Floor › Living Room',
          'open': false,
          'online': true,
          'checked_at': '2026-12-08T09:00:00+00:00',
        },
      ],
      'open_alerts': [
        {
          'id': 6,
          'household_id': 6,
          'type': 'prolonged_inactivity',
          'title': 'No activity',
          'body': '…',
          'triggered_at': '2026-12-04T15:19:20+00:00',
        },
      ],
    });

    expect(detail.household.isAdmin, isTrue);
    expect(detail.devices.single.where, 'Ground Floor › Living Room');
    expect(detail.offlineDevices, 1);
    expect(detail.isMotionNow, isTrue);
    expect(detail.zones.single.rooms, ['Living Room']);
    expect(detail.openAlerts.single.isOpen, isTrue);
    expect(detail.today.hourlyMotion, hasLength(24));
    expect(detail.doors.single.checkedAt, '2026-12-08T09:00:00+00:00');
  });

  test('pairing link parses the code, link and expiry', () {
    final link = PairingLink.fromJson({
      'code': 'ABC123',
      'url': 'https://setup.nami.surf/s/ABC123',
      'expires_at': '2026-12-08T09:05:00+00:00',
      'expires_in': 300,
    });

    expect(link.code, 'ABC123');
    expect(link.url, 'https://setup.nami.surf/s/ABC123');
    expect(link.expiresAt.toUtc(), DateTime.utc(2026, 12, 8, 9, 5));
  });

  test('day insights parse lanes, door history and rest', () {
    final day = DayInsights.fromJson({
      'date': '2026-12-07',
      'label': 'Today, Monday 7 December 2026',
      'is_today': true,
      'previous': '2026-12-06',
      'next': null,
      'activity': {'total': '1 hr 2 min', 'door_openings': 1, 'first_at': '2026-12-07T07:21:26+01:00'},
      'lanes': [
        {
          'kind': 'zone',
          'name': 'Ground Floor',
          'segments': [
            {
              'kind': 'motion',
              'label': 'Motion',
              'left': 30.6,
              'width': 1.2,
              'range': '07:21 – 07:38',
              'duration': '17 min',
            },
          ],
        },
      ],
      'door_history': [
        {
          'door': 'Door Sensor',
          'opened': '08:31:08',
          'closed': '08:45:08',
          'open_now': false,
          'duration': '14 min',
          'recorded_by': 'webhook',
        },
      ],
      'rest': {'status': 'ok', 'total': '7 hr', 'total_seconds': 25200, 'segments': []},
    });

    expect(day.lanes.single.segments.single.width, 1.2);
    expect(day.doorHistory.single.isInstant, isTrue);
    expect(day.rest.statusText, '7 hr');
    expect(day.next, isNull);
  });

  test('a paginated page knows whether more pages exist', () {
    final page = PageResult.fromJson({
      'data': [
        {'id': 1281, 'type': 'door_open', 'occurred_at': '2026-12-07T11:39:16+00:00', 'source': 'nami-push'},
      ],
      'meta': {'current_page': 1, 'last_page': 428, 'total': 1282},
    }, HouseholdEvent.fromJson);

    expect(page.hasMore, isTrue);
    expect(page.total, 1282);
    expect(page.items.single.label, 'Door opened');
  });

  test('alert rules round-trip every field the API accepts', () {
    final rules = AlertRules.fromJson({
      'configured': true,
      'rules': {'morning_inactivity_time': '09:00', 'prolonged_inactivity_minutes': 90},
      'email_enabled': true,
      'push_enabled': false,
    }).copyWith(pushEnabled: true);

    expect(rules.toJson(), containsPair('push_enabled', true));
    expect(rules.toJson(), containsPair('morning_inactivity_time', '09:00'));
    expect(rules.toJson(), containsPair('prolonged_inactivity_minutes', 90));
    expect(rules.toJson(), containsPair('night_start', '22:00'));
  });

  test('an invitation link or a bare code both give the code', () {
    expect(HouseholdRepository.invitationCode('  abc123 '), 'abc123');
    expect(HouseholdRepository.invitationCode('https://livern.example/invitations/abc123?x=1'), 'abc123');
  });
}
