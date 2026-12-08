import 'package:equatable/equatable.dart';

import 'json.dart';

/// One raw activity record (motion, door, device state).
class HouseholdEvent extends Equatable {
  const HouseholdEvent({
    required this.id,
    required this.type,
    required this.occurredAt,
    required this.source,
    this.endedAt,
    this.deviceName,
  });

  factory HouseholdEvent.fromJson(Json json) => HouseholdEvent(
    id: integer(json['id']),
    type: str(json['type']),
    occurredAt: str(json['occurred_at']),
    endedAt: strOrNull(json['ended_at']),
    source: str(json['source']),
    deviceName: strOrNull(obj(json['device'])['name']),
  );

  final int id;
  final String type;
  final String occurredAt;
  final String? endedAt;
  final String source;
  final String? deviceName;

  String get label => switch (type) {
    'motion' => 'Motion detected',
    'motion_end' => 'Motion ended',
    'door_open' => 'Door opened',
    'door_closed' => 'Door closed',
    'device_online' => 'Device back online',
    'device_offline' => 'Device went offline',
    'sensing_state' => 'Zone motion update',
    'device_state' => 'Device update',
    _ => type.replaceAll('_', ' '),
  };

  @override
  List<Object?> get props => [id, type, occurredAt];
}

/// One page of a Laravel paginated resource (`data`, `meta`).
class PageResult<T> extends Equatable {
  const PageResult({required this.items, required this.currentPage, required this.lastPage, required this.total});

  factory PageResult.fromJson(Json json, T Function(Json json) parse) {
    final meta = obj(json['meta']);

    return PageResult(
      items: list(json['data'], parse),
      currentPage: integer(meta['current_page'], 1),
      lastPage: integer(meta['last_page'], 1),
      total: integer(meta['total']),
    );
  }

  final List<T> items;
  final int currentPage;
  final int lastPage;
  final int total;

  bool get hasMore => currentPage < lastPage;

  @override
  List<Object?> get props => [items, currentPage, lastPage, total];
}
