import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/network/api_exception.dart';
import '../../../data/models/alert_rules.dart';
import '../../../data/repositories/household_repository.dart';

final class AlertRulesState extends Equatable {
  const AlertRulesState({
    this.rules,
    this.saved,
    this.isLoading = true,
    this.isSaving = false,
    this.error,
    this.notice,
  });

  /// The rules as edited on screen.
  final AlertRules? rules;

  /// The rules as last saved on the server.
  final AlertRules? saved;
  final bool isLoading;
  final bool isSaving;
  final String? error;
  final String? notice;

  bool get hasChanges => rules != null && rules != saved;

  @override
  List<Object?> get props => [rules, saved, isLoading, isSaving, error, notice];
}

/// Alert settings: which alerts to raise and how to deliver them (push, email).
class AlertRulesCubit extends Cubit<AlertRulesState> {
  AlertRulesCubit({required HouseholdRepository repository, required this.householdId})
    : _repository = repository,
      super(const AlertRulesState());

  final HouseholdRepository _repository;
  final int householdId;

  Future<void> load() async {
    emit(AlertRulesState(rules: state.rules, saved: state.saved));
    try {
      final rules = await _repository.alertRules(householdId);
      emit(AlertRulesState(rules: rules, saved: rules, isLoading: false));
    } on ApiException catch (error) {
      emit(AlertRulesState(rules: state.rules, saved: state.saved, isLoading: false, error: error.message));
    }
  }

  void edit(AlertRules rules) => emit(AlertRulesState(rules: rules, saved: state.saved, isLoading: false));

  Future<void> save() => _save(state.rules);

  /// One tap from the push banner: turn push delivery on and save at once.
  Future<void> enablePush() => _save(state.saved?.copyWith(pushEnabled: true));

  Future<void> _save(AlertRules? rules) async {
    if (rules == null) {
      return;
    }
    emit(AlertRulesState(rules: rules, saved: state.saved, isLoading: false, isSaving: true));
    try {
      final saved = await _repository.saveAlertRules(householdId, rules);
      emit(AlertRulesState(rules: saved, saved: saved, isLoading: false, notice: 'Alert settings saved.'));
    } on ApiException catch (error) {
      emit(AlertRulesState(rules: rules, saved: state.saved, isLoading: false, error: error.message));
    }
  }
}
