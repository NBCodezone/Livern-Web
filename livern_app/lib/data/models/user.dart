import 'package:equatable/equatable.dart';

import 'json.dart';

class AppUser extends Equatable {
  const AppUser({required this.id, required this.name, required this.email, required this.emailVerified});

  factory AppUser.fromJson(Json json) => AppUser(
    id: integer(json['id']),
    name: str(json['name']),
    email: str(json['email']),
    emailVerified: flag(json['email_verified']),
  );

  final int id;
  final String name;
  final String email;
  final bool emailVerified;

  String get firstName => name.split(' ').first;

  @override
  List<Object?> get props => [id, name, email, emailVerified];
}
