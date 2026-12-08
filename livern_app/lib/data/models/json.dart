/// Small, forgiving readers for API JSON: a missing or mistyped field becomes a safe default
/// instead of crashing the screen.
typedef Json = Map<String, dynamic>;

String str(Object? value, [String fallback = '']) => value == null ? fallback : '$value';

String? strOrNull(Object? value) => value == null ? null : '$value';

int integer(Object? value, [int fallback = 0]) => switch (value) {
  final int v => v,
  final num v => v.toInt(),
  final String v => int.tryParse(v) ?? fallback,
  _ => fallback,
};

double number(Object? value, [double fallback = 0]) => switch (value) {
  final num v => v.toDouble(),
  final String v => double.tryParse(v) ?? fallback,
  _ => fallback,
};

bool flag(Object? value, [bool fallback = false]) => switch (value) {
  final bool v => v,
  final num v => v != 0,
  final String v => v == '1' || v == 'true',
  _ => fallback,
};

bool? flagOrNull(Object? value) => value == null ? null : flag(value);

Json obj(Object? value) => value is Map ? Map<String, dynamic>.from(value) : <String, dynamic>{};

List<T> list<T>(Object? value, T Function(Json json) parse) =>
    value is List ? value.whereType<Map>().map((e) => parse(Map<String, dynamic>.from(e))).toList() : <T>[];

List<int> intList(Object? value) => value is List ? value.map((e) => integer(e)).toList() : <int>[];
