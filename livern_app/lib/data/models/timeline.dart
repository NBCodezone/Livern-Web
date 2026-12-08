import 'package:equatable/equatable.dart';

import 'insights.dart';
import 'json.dart';

/// Motion, door and offline marks per zone for 6 h, 24 h or 7 days.
class Timeline extends Equatable {
  const Timeline({required this.range, required this.groups, required this.ticks});

  factory Timeline.fromJson(Json json) => Timeline(
    range: str(json['range'], '24h'),
    groups: list(json['groups'], TimelineGroup.fromJson),
    ticks: list(json['ticks'], Tick.fromJson),
  );

  static const ranges = ['6h', '24h', '7d'];

  final String range;
  final List<TimelineGroup> groups;
  final List<Tick> ticks;

  @override
  List<Object?> get props => [range, groups, ticks];
}

class TimelineGroup extends Equatable {
  const TimelineGroup({required this.name, required this.lanes});

  factory TimelineGroup.fromJson(Json json) =>
      TimelineGroup(name: str(json['name']), lanes: list(json['lanes'], Lane.fromJson));

  final String name;
  final List<Lane> lanes;

  @override
  List<Object?> get props => [name, lanes];
}
