import 'package:equatable/equatable.dart';

import 'alert.dart';
import 'json.dart';

/// A household as listed for the signed-in user.
class Household extends Equatable {
  const Household({
    required this.id,
    required this.name,
    required this.timeZone,
    required this.role,
    required this.namiConnected,
    this.lastSyncAt,
  });

  factory Household.fromJson(Json json) => Household(
    id: integer(json['id']),
    name: str(json['name']),
    timeZone: str(json['time_zone'], 'Europe/Oslo'),
    role: str(json['role'], 'viewer'),
    namiConnected: flag(json['nami_connected']),
    lastSyncAt: strOrNull(json['last_sync_at']),
  );

  final int id;
  final String name;
  final String timeZone;
  final String role;
  final bool namiConnected;
  final String? lastSyncAt;

  bool get isAdmin => role == 'admin';

  @override
  List<Object?> get props => [id, name, timeZone, role, namiConnected, lastSyncAt];
}

class Device extends Equatable {
  const Device({
    required this.id,
    required this.name,
    this.type,
    this.zone,
    this.room,
    this.online,
    this.doorOpen,
    this.lowBattery,
    this.health,
  });

  factory Device.fromJson(Json json) => Device(
    id: integer(json['id']),
    name: str(json['name'], 'Device'),
    type: strOrNull(json['type']),
    zone: strOrNull(json['zone']),
    room: strOrNull(json['room']),
    online: flagOrNull(json['online']),
    doorOpen: flagOrNull(json['door_open']),
    lowBattery: flagOrNull(json['low_battery']),
    health: strOrNull(json['health']),
  );

  final int id;
  final String name;
  final String? type;
  final String? zone;
  final String? room;
  final bool? online;
  final bool? doorOpen;
  final bool? lowBattery;
  final String? health;

  String get where => [zone, room].whereType<String>().where((s) => s.isNotEmpty).join(' › ');

  @override
  List<Object?> get props => [id, name, type, zone, room, online, doorOpen, lowBattery, health];
}

class Member extends Equatable {
  const Member({required this.id, required this.name, required this.email, required this.role});

  factory Member.fromJson(Json json) => Member(
    id: integer(json['id']),
    name: str(json['name']),
    email: str(json['email']),
    role: str(json['role'], 'viewer'),
  );

  final int id;
  final String name;
  final String email;
  final String role;

  @override
  List<Object?> get props => [id, name, email, role];
}

/// A Wi-Fi sensing zone (a group of SensePlugs) and its live motion state.
class Zone extends Equatable {
  const Zone({
    required this.id,
    required this.name,
    required this.rooms,
    required this.isMotion,
    this.health,
    this.alertMode,
    this.sensitivity,
    this.motionSince,
  });

  factory Zone.fromJson(Json json) => Zone(
    id: str(json['id']),
    name: str(json['name'], 'Zone'),
    rooms: list(json['rooms'], (r) => str(r['name'])).where((n) => n.isNotEmpty).toList(),
    isMotion: flag(json['is_motion']),
    health: strOrNull(json['health']),
    alertMode: strOrNull(json['alert_mode']),
    sensitivity: json['sensitivity'] == null ? null : integer(json['sensitivity']),
    motionSince: strOrNull(json['motion_since']),
  );

  final String id;
  final String name;
  final List<String> rooms;
  final bool isMotion;
  final String? health;
  final String? alertMode;
  final int? sensitivity;
  final String? motionSince;

  bool get isHealthy => health == null || health == 'healthy';

  @override
  List<Object?> get props => [id, name, rooms, isMotion, health, alertMode, sensitivity, motionSince];
}

class Door extends Equatable {
  const Door({
    required this.id,
    required this.name,
    required this.where,
    this.open,
    this.online,
    this.lowBattery,
    this.changedAt,
    this.checkedAt,
  });

  factory Door.fromJson(Json json) => Door(
    id: integer(json['id']),
    name: str(json['name'], 'Door'),
    where: str(json['where']),
    open: flagOrNull(json['open']),
    online: flagOrNull(json['online']),
    lowBattery: flagOrNull(json['low_battery']),
    changedAt: strOrNull(json['changed_at']),
    checkedAt: strOrNull(json['checked_at']),
  );

  final int id;
  final String name;
  final String where;
  final bool? open;
  final bool? online;
  final bool? lowBattery;
  final String? changedAt;

  /// When Nami last reported this door's state (not when it last changed).
  final String? checkedAt;

  @override
  List<Object?> get props => [id, name, where, open, online, lowBattery, changedAt, checkedAt];
}

class TodaySummary extends Equatable {
  const TodaySummary({
    required this.eventCount,
    required this.motionCount,
    required this.doorOpenCount,
    required this.hourlyMotion,
    required this.text,
    this.firstActivityAt,
    this.lastActivityAt,
  });

  factory TodaySummary.fromJson(Json json) => TodaySummary(
    eventCount: integer(json['event_count']),
    motionCount: integer(json['motion_count']),
    doorOpenCount: integer(json['door_open_count']),
    hourlyMotion: intList(json['hourly_motion']),
    text: str(json['text']),
    firstActivityAt: strOrNull(json['first_activity_at']),
    lastActivityAt: strOrNull(json['last_activity_at']),
  );

  final int eventCount;
  final int motionCount;
  final int doorOpenCount;
  final List<int> hourlyMotion;
  final String text;
  final String? firstActivityAt;
  final String? lastActivityAt;

  @override
  List<Object?> get props => [
    eventCount,
    motionCount,
    doorOpenCount,
    hourlyMotion,
    text,
    firstActivityAt,
    lastActivityAt,
  ];
}

/// Everything the household overview shows, from `GET /households/{id}`.
class HouseholdDetail extends Equatable {
  const HouseholdDetail({
    required this.household,
    required this.devices,
    required this.members,
    required this.today,
    required this.zones,
    required this.doors,
    required this.openAlerts,
    this.lastActivityAt,
    this.zonesUpdatedAt,
  });

  factory HouseholdDetail.fromJson(Json json) => HouseholdDetail(
    household: Household.fromJson(obj(json['household'])),
    devices: list(json['devices'], Device.fromJson),
    members: list(json['members'], Member.fromJson),
    today: TodaySummary.fromJson(obj(json['today'])),
    zones: list(json['zones'], Zone.fromJson),
    doors: list(json['doors'], Door.fromJson),
    openAlerts: list(json['open_alerts'], HouseholdAlert.fromJson),
    lastActivityAt: strOrNull(json['last_activity_at']),
    zonesUpdatedAt: strOrNull(json['zones_updated_at']),
  );

  final Household household;
  final List<Device> devices;
  final List<Member> members;
  final TodaySummary today;
  final List<Zone> zones;
  final List<Door> doors;
  final List<HouseholdAlert> openAlerts;
  final String? lastActivityAt;
  final String? zonesUpdatedAt;

  bool get isMotionNow => zones.any((z) => z.isMotion);
  int get offlineDevices => devices.where((d) => d.online == false).length;
  int get lowBatteryDevices => devices.where((d) => d.lowBattery == true).length;

  @override
  List<Object?> get props => [
    household,
    devices,
    members,
    today,
    zones,
    doors,
    openAlerts,
    lastActivityAt,
    zonesUpdatedAt,
  ];
}

/// Answer of `POST /households/{id}/live`: a version that changes whenever the data does.
class LiveStatus extends Equatable {
  const LiveStatus({required this.version, required this.linked, required this.historyComplete, this.lastSyncAt});

  factory LiveStatus.fromJson(Json json) {
    final progress = obj(json['progress']);

    return LiveStatus(
      version: str(json['version']),
      linked: flag(progress['linked']),
      historyComplete: flag(progress['history_complete']),
      lastSyncAt: strOrNull(json['last_sync_at']) ?? strOrNull(progress['last_sync_at']),
    );
  }

  final String version;
  final bool linked;
  final bool historyComplete;
  final String? lastSyncAt;

  @override
  List<Object?> get props => [version, linked, historyComplete, lastSyncAt];
}

class NamiPlaceChoice extends Equatable {
  const NamiPlaceChoice({required this.placeId, required this.label});

  factory NamiPlaceChoice.fromJson(Json json) =>
      NamiPlaceChoice(placeId: str(json['place_id']), label: str(json['label']));

  final String placeId;
  final String label;

  @override
  List<Object?> get props => [placeId, label];
}

class NamiPlaces extends Equatable {
  const NamiPlaces({required this.places, required this.canLinkAnyPlaceId, this.linkedPlaceId});

  factory NamiPlaces.fromJson(Json json) => NamiPlaces(
    places: list(json['data'], NamiPlaceChoice.fromJson),
    canLinkAnyPlaceId: flag(json['can_link_any_place_id']),
    linkedPlaceId: strOrNull(json['linked_place_id']),
  );

  final List<NamiPlaceChoice> places;
  final bool canLinkAnyPlaceId;
  final String? linkedPlaceId;

  @override
  List<Object?> get props => [places, canLinkAnyPlaceId, linkedPlaceId];
}

/// A short-lived Nami Setup App link and code for pairing devices with the household's place.
class PairingLink extends Equatable {
  const PairingLink({required this.expiresAt, this.code, this.url});

  factory PairingLink.fromJson(Json json) => PairingLink(
    code: strOrNull(json['code']),
    url: strOrNull(json['url']),
    expiresAt:
        DateTime.tryParse(str(json['expires_at']))?.toLocal() ??
        DateTime.now().add(Duration(seconds: integer(json['expires_in']) > 0 ? integer(json['expires_in']) : 300)),
  );

  final String? code;
  final String? url;
  final DateTime expiresAt;

  @override
  List<Object?> get props => [code, url, expiresAt];
}
