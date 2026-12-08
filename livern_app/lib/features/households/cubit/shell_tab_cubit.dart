import 'package:flutter_bloc/flutter_bloc.dart';

/// The household screen's bottom tabs, kept outside the screen so a tapped push alert can
/// open the Alerts tab.
enum ShellTab { home, activity, alerts, more }

class ShellTabCubit extends Cubit<ShellTab> {
  ShellTabCubit() : super(ShellTab.home);

  void show(ShellTab tab) => emit(tab);
}
