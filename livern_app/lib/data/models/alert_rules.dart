import 'package:equatable/equatable.dart';

import 'json.dart';

/// Which alerts a household gets and how they are delivered (push and/or email).
class AlertRules extends Equatable {
  const AlertRules({
    required this.configured,
    required this.morningInactivityEnabled,
    required this.morningInactivityTime,
    required this.nightDoorEnabled,
    required this.nightStart,
    required this.nightEnd,
    required this.prolongedInactivityEnabled,
    required this.prolongedInactivityMinutes,
    required this.offlineAlerts,
    required this.lowBatteryAlerts,
    required this.dailySummaryEnabled,
    required this.dailySummaryTime,
    required this.pushEnabled,
    required this.emailEnabled,
  });

  factory AlertRules.fromJson(Json json) {
    final rules = obj(json['rules']);

    return AlertRules(
      configured: flag(json['configured']),
      morningInactivityEnabled: flag(rules['morning_inactivity_enabled'], true),
      morningInactivityTime: str(rules['morning_inactivity_time'], '08:00'),
      nightDoorEnabled: flag(rules['night_door_enabled'], true),
      nightStart: str(rules['night_start'], '22:00'),
      nightEnd: str(rules['night_end'], '06:00'),
      prolongedInactivityEnabled: flag(rules['prolonged_inactivity_enabled'], true),
      prolongedInactivityMinutes: integer(rules['prolonged_inactivity_minutes'], 120),
      offlineAlerts: flag(rules['offline_alerts'], true),
      lowBatteryAlerts: flag(rules['low_battery_alerts'], true),
      dailySummaryEnabled: flag(rules['daily_summary_enabled'], true),
      dailySummaryTime: str(rules['daily_summary_time'], '20:00'),
      pushEnabled: flag(json['push_enabled']),
      emailEnabled: flag(json['email_enabled']),
    );
  }

  final bool configured;
  final bool morningInactivityEnabled;
  final String morningInactivityTime;
  final bool nightDoorEnabled;
  final String nightStart;
  final String nightEnd;
  final bool prolongedInactivityEnabled;
  final int prolongedInactivityMinutes;
  final bool offlineAlerts;
  final bool lowBatteryAlerts;
  final bool dailySummaryEnabled;
  final String dailySummaryTime;
  final bool pushEnabled;
  final bool emailEnabled;

  AlertRules copyWith({
    bool? morningInactivityEnabled,
    String? morningInactivityTime,
    bool? nightDoorEnabled,
    String? nightStart,
    String? nightEnd,
    bool? prolongedInactivityEnabled,
    int? prolongedInactivityMinutes,
    bool? offlineAlerts,
    bool? lowBatteryAlerts,
    bool? dailySummaryEnabled,
    String? dailySummaryTime,
    bool? pushEnabled,
    bool? emailEnabled,
  }) => AlertRules(
    configured: configured,
    morningInactivityEnabled: morningInactivityEnabled ?? this.morningInactivityEnabled,
    morningInactivityTime: morningInactivityTime ?? this.morningInactivityTime,
    nightDoorEnabled: nightDoorEnabled ?? this.nightDoorEnabled,
    nightStart: nightStart ?? this.nightStart,
    nightEnd: nightEnd ?? this.nightEnd,
    prolongedInactivityEnabled: prolongedInactivityEnabled ?? this.prolongedInactivityEnabled,
    prolongedInactivityMinutes: prolongedInactivityMinutes ?? this.prolongedInactivityMinutes,
    offlineAlerts: offlineAlerts ?? this.offlineAlerts,
    lowBatteryAlerts: lowBatteryAlerts ?? this.lowBatteryAlerts,
    dailySummaryEnabled: dailySummaryEnabled ?? this.dailySummaryEnabled,
    dailySummaryTime: dailySummaryTime ?? this.dailySummaryTime,
    pushEnabled: pushEnabled ?? this.pushEnabled,
    emailEnabled: emailEnabled ?? this.emailEnabled,
  );

  /// The body for `PUT /alert-rules` (the API accepts every field at once).
  Json toJson() => {
    'morning_inactivity_enabled': morningInactivityEnabled,
    'morning_inactivity_time': morningInactivityTime,
    'night_door_enabled': nightDoorEnabled,
    'night_start': nightStart,
    'night_end': nightEnd,
    'prolonged_inactivity_enabled': prolongedInactivityEnabled,
    'prolonged_inactivity_minutes': prolongedInactivityMinutes,
    'offline_alerts': offlineAlerts,
    'low_battery_alerts': lowBatteryAlerts,
    'daily_summary_enabled': dailySummaryEnabled,
    'daily_summary_time': dailySummaryTime,
    'push_enabled': pushEnabled,
    'email_enabled': emailEnabled,
  };

  @override
  List<Object?> get props => [
    configured,
    morningInactivityEnabled,
    morningInactivityTime,
    nightDoorEnabled,
    nightStart,
    nightEnd,
    prolongedInactivityEnabled,
    prolongedInactivityMinutes,
    offlineAlerts,
    lowBatteryAlerts,
    dailySummaryEnabled,
    dailySummaryTime,
    pushEnabled,
    emailEnabled,
  ];
}
