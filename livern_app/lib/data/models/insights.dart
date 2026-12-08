import 'package:equatable/equatable.dart';

import 'json.dart';

/// A coloured piece of a lane, positioned in percent of the lane width.
class Segment extends Equatable {
  const Segment({
    required this.kind,
    required this.label,
    required this.left,
    required this.width,
    this.range = '',
    this.duration = '',
  });

  factory Segment.fromJson(Json json) => Segment(
    kind: str(json['kind']),
    label: str(json['label'], str(json['title'])),
    left: number(json['left']),
    width: number(json['width']),
    range: str(json['range'], str(json['title'])),
    duration: str(json['duration']),
  );

  final String kind;
  final String label;
  final double left;
  final double width;
  final String range;
  final String duration;

  @override
  List<Object?> get props => [kind, label, left, width, range, duration];
}

class Tick extends Equatable {
  const Tick({required this.left, required this.label});

  factory Tick.fromJson(Json json) => Tick(left: number(json['left']), label: str(json['label']));

  final double left;
  final String label;

  @override
  List<Object?> get props => [left, label];
}

/// One row of a timeline: a zone, a motion device or a door.
class Lane extends Equatable {
  const Lane({required this.kind, required this.name, required this.segments, this.sub = '', this.summary = ''});

  factory Lane.fromJson(Json json) => Lane(
    kind: str(json['kind']),
    name: str(json['name']),
    sub: str(json['sub']),
    summary: str(json['summary']),
    segments: list(json['segments'] ?? json['marks'], Segment.fromJson),
  );

  final String kind;
  final String name;
  final String sub;
  final String summary;
  final List<Segment> segments;

  @override
  List<Object?> get props => [kind, name, sub, summary, segments];
}

class DoorOpening extends Equatable {
  const DoorOpening({
    required this.door,
    required this.opened,
    required this.closed,
    required this.openNow,
    required this.duration,
    required this.recordedBy,
  });

  factory DoorOpening.fromJson(Json json) => DoorOpening(
    door: str(json['door'], 'Door'),
    opened: str(json['opened']),
    closed: str(json['closed']),
    openNow: flag(json['open_now']),
    duration: str(json['duration']),
    recordedBy: str(json['recorded_by']),
  );

  final String door;
  final String opened;
  final String closed;
  final bool openNow;
  final String duration;
  final String recordedBy;

  bool get isInstant => recordedBy == 'webhook';

  @override
  List<Object?> get props => [door, opened, closed, openNow, duration, recordedBy];
}

/// One night's rest, on an 18:00–12:00 axis.
class RestNight extends Equatable {
  const RestNight({
    required this.status,
    required this.total,
    required this.totalSeconds,
    required this.interruptions,
    required this.inProgress,
    required this.segments,
    required this.ticks,
    required this.date,
    this.bedTime,
    this.outOfBedTime,
  });

  factory RestNight.fromJson(Json json) => RestNight(
    status: str(json['status'], 'no_data'),
    total: str(json['total']),
    totalSeconds: integer(json['total_seconds']),
    interruptions: integer(json['interruptions']),
    inProgress: flag(json['in_progress']),
    segments: list(json['segments'], Segment.fromJson),
    ticks: list(json['ticks'], Tick.fromJson),
    date: str(json['date']),
    bedTime: strOrNull(json['bed_time']),
    outOfBedTime: strOrNull(json['out_of_bed_time']),
  );

  final String status;
  final String total;
  final int totalSeconds;
  final int interruptions;
  final bool inProgress;
  final List<Segment> segments;
  final List<Tick> ticks;
  final String date;
  final String? bedTime;
  final String? outOfBedTime;

  bool get hasRest => status == 'ok' && totalSeconds > 0;

  String get statusText => switch (status) {
    'ok' => totalSeconds > 0 ? total : 'No rest recorded',
    'no_wake' => 'Not up yet',
    'no_rest' => 'No rest detected',
    'no_activity' => 'No activity',
    'not_started' => 'Night not started',
    _ => 'No data',
  };

  @override
  List<Object?> get props => [
    status,
    total,
    totalSeconds,
    interruptions,
    inProgress,
    segments,
    ticks,
    date,
    bedTime,
    outOfBedTime,
  ];
}

/// Activity and rest for one day (`view=day`).
class DayInsights extends Equatable {
  const DayInsights({
    required this.date,
    required this.label,
    required this.isToday,
    required this.activityTotal,
    required this.doorOpenings,
    required this.hasSensing,
    required this.lanes,
    required this.ticks,
    required this.doorHistory,
    required this.rest,
    this.firstAt,
    this.lastAt,
    this.previous,
    this.next,
    this.nowLeft,
    this.doorHistorySince,
  });

  factory DayInsights.fromJson(Json json) {
    final activity = obj(json['activity']);

    return DayInsights(
      date: str(json['date']),
      label: str(json['label']),
      isToday: flag(json['is_today']),
      activityTotal: str(activity['total'], '0 min'),
      doorOpenings: integer(activity['door_openings']),
      hasSensing: flag(activity['has_sensing'], true),
      firstAt: strOrNull(activity['first_at']),
      lastAt: strOrNull(activity['last_at']),
      lanes: list(json['lanes'], Lane.fromJson),
      ticks: list(json['ticks'], Tick.fromJson),
      doorHistory: list(json['door_history'], DoorOpening.fromJson),
      rest: RestNight.fromJson(obj(json['rest'])),
      previous: strOrNull(json['previous']),
      next: strOrNull(json['next']),
      nowLeft: json['now_left'] == null ? null : number(json['now_left']),
      doorHistorySince: strOrNull(json['door_history_since']),
    );
  }

  final String date;
  final String label;
  final bool isToday;
  final String activityTotal;
  final int doorOpenings;
  final bool hasSensing;
  final String? firstAt;
  final String? lastAt;
  final List<Lane> lanes;
  final List<Tick> ticks;
  final List<DoorOpening> doorHistory;
  final RestNight rest;
  final String? previous;
  final String? next;
  final double? nowLeft;
  final String? doorHistorySince;

  @override
  List<Object?> get props => [
    date,
    label,
    activityTotal,
    doorOpenings,
    lanes,
    doorHistory,
    rest,
    previous,
    next,
    nowLeft,
  ];
}

class ActivityDay extends Equatable {
  const ActivityDay({
    required this.date,
    required this.label,
    required this.totalSeconds,
    required this.total,
    required this.doorOpenings,
    this.firstAt,
    this.lastAt,
  });

  factory ActivityDay.fromJson(Json json) => ActivityDay(
    date: str(json['date']),
    label: str(json['label']),
    totalSeconds: integer(json['total_seconds']),
    total: str(json['total']),
    doorOpenings: integer(json['door_openings']),
    firstAt: strOrNull(json['first_at']),
    lastAt: strOrNull(json['last_at']),
  );

  final String date;
  final String label;
  final int totalSeconds;
  final String total;
  final int doorOpenings;
  final String? firstAt;
  final String? lastAt;

  @override
  List<Object?> get props => [date, label, totalSeconds, total, doorOpenings, firstAt, lastAt];
}

/// Seven days of activity (`view=week-activity`).
class WeekActivity extends Equatable {
  const WeekActivity({required this.days, required this.average, required this.doorOpenings, this.previous, this.next});

  factory WeekActivity.fromJson(Json json) => WeekActivity(
    days: list(json['days'], ActivityDay.fromJson),
    average: str(json['average']),
    doorOpenings: integer(json['door_openings']),
    previous: strOrNull(json['previous']),
    next: strOrNull(json['next']),
  );

  final List<ActivityDay> days;
  final String average;
  final int doorOpenings;
  final String? previous;
  final String? next;

  @override
  List<Object?> get props => [days, average, doorOpenings, previous, next];
}

/// Seven nights of rest (`view=week-rest`).
class WeekRest extends Equatable {
  const WeekRest({required this.nights, required this.average, required this.nightsCounted, this.previous, this.next});

  factory WeekRest.fromJson(Json json) => WeekRest(
    nights: list(json['nights'], RestNight.fromJson),
    average: str(json['average']),
    nightsCounted: integer(json['nights_counted']),
    previous: strOrNull(json['previous']),
    next: strOrNull(json['next']),
  );

  final List<RestNight> nights;
  final String average;
  final int nightsCounted;
  final String? previous;
  final String? next;

  @override
  List<Object?> get props => [nights, average, nightsCounted, previous, next];
}

/// The one-row summary (`view=overview`).
class InsightsOverview extends Equatable {
  const InsightsOverview({
    required this.todayActivity,
    required this.lastNightRest,
    required this.restAverage,
    required this.restingNow,
    this.outOfBedToday,
  });

  factory InsightsOverview.fromJson(Json json) => InsightsOverview(
    todayActivity: str(json['today_activity'], '—'),
    lastNightRest: str(json['last_night_rest'], '—'),
    restAverage: str(json['rest_average'], '—'),
    restingNow: flag(json['resting_now']),
    outOfBedToday: strOrNull(json['out_of_bed_today']),
  );

  final String todayActivity;
  final String lastNightRest;
  final String restAverage;
  final bool restingNow;
  final String? outOfBedToday;

  @override
  List<Object?> get props => [todayActivity, lastNightRest, restAverage, restingNow, outOfBedToday];
}
