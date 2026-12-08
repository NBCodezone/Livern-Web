import 'package:equatable/equatable.dart';

import 'json.dart';

/// An alert or daily summary raised for a household.
class HouseholdAlert extends Equatable {
  const HouseholdAlert({
    required this.id,
    required this.householdId,
    required this.type,
    required this.title,
    required this.body,
    required this.triggeredAt,
    this.resolvedAt,
    this.deviceId,
  });

  factory HouseholdAlert.fromJson(Json json) => HouseholdAlert(
    id: integer(json['id']),
    householdId: integer(json['household_id']),
    type: str(json['type']),
    title: str(json['title']),
    body: str(json['body']),
    deviceId: json['device_id'] == null ? null : integer(json['device_id']),
    triggeredAt: str(json['triggered_at']),
    resolvedAt: strOrNull(json['resolved_at']),
  );

  final int id;
  final int householdId;
  final String type;
  final String title;
  final String body;
  final int? deviceId;
  final String triggeredAt;
  final String? resolvedAt;

  bool get isOpen => resolvedAt == null;
  bool get isSummary => type == 'daily_summary';

  /// Alerts that may need someone to check on the person.
  bool get isUrgent => const {'morning_inactivity', 'night_door', 'prolonged_inactivity'}.contains(type);

  @override
  List<Object?> get props => [id, type, title, body, triggeredAt, resolvedAt];
}
