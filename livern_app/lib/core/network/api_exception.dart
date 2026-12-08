/// A failed API call, with a message that can be shown to the user as is.
class ApiException implements Exception {
  const ApiException(this.message, {this.statusCode, this.fieldErrors = const {}});

  final String message;
  final int? statusCode;

  /// Laravel validation errors (422): field → messages.
  final Map<String, List<String>> fieldErrors;

  bool get isUnauthenticated => statusCode == 401;
  bool get isForbidden => statusCode == 403;
  bool get isNetworkError => statusCode == null;

  /// The first message for [field], for showing under a form input.
  String? errorFor(String field) => fieldErrors[field]?.firstOrNull;

  @override
  String toString() => message;
}
