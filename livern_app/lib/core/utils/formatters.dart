import 'package:intl/intl.dart';

/// Date and text helpers. Times are shown in the phone's time zone, which for LIVERN
/// families is normally the household's own (the server sends ISO 8601 with offsets).
class Formatters {
  const Formatters._();

  static DateTime? parse(String? iso) => iso == null ? null : DateTime.tryParse(iso)?.toLocal();

  /// "14:05", "Yesterday 14:05" or "Mon 3 Dec, 14:05".
  static String dateTime(String? iso) {
    final time = parse(iso);
    if (time == null) {
      return '—';
    }
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    final day = DateTime(time.year, time.month, time.day);
    final clock = DateFormat.Hm().format(time);
    if (day == today) {
      return clock;
    }
    if (day == today.subtract(const Duration(days: 1))) {
      return 'Yesterday $clock';
    }

    return '${DateFormat('EEE d MMM').format(time)}, $clock';
  }

  /// "just now", "5 min ago", "3 h ago", "2 days ago".
  static String relative(String? iso) {
    final time = parse(iso);
    if (time == null) {
      return 'never';
    }
    final diff = DateTime.now().difference(time);
    if (diff.inSeconds < 60) {
      return 'just now';
    }
    if (diff.inMinutes < 60) {
      return '${diff.inMinutes} min ago';
    }
    if (diff.inHours < 24) {
      return '${diff.inHours} h ago';
    }
    final days = diff.inDays;

    return days == 1 ? '1 day ago' : '$days days ago';
  }

  static String apiDate(DateTime date) => DateFormat('yyyy-MM-dd').format(date);

  /// "motion_end" → "Motion end".
  static String humanize(String value) {
    final words = value.replaceAll(RegExp('[_.-]+'), ' ').trim();

    return words.isEmpty ? value : words[0].toUpperCase() + words.substring(1);
  }
}
