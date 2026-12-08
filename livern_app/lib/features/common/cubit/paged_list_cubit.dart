import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/network/api_exception.dart';
import '../../../data/models/event.dart';

final class PagedListState<T> extends Equatable {
  const PagedListState({
    this.items = const [],
    this.page = 0,
    this.hasMore = true,
    this.isLoading = false,
    this.total = 0,
    this.error,
  });

  final List<T> items;
  final int page;
  final bool hasMore;
  final bool isLoading;
  final int total;
  final String? error;

  bool get isFirstLoad => page == 0 && isLoading;

  @override
  List<Object?> get props => [items, page, hasMore, isLoading, total, error];
}

/// "Show more" screens for server-paginated lists (alerts, activity log): loads the next
/// page as the user scrolls.
class PagedListCubit<T> extends Cubit<PagedListState<T>> {
  PagedListCubit(this._fetchPage) : super(PagedListState<T>());

  final Future<PageResult<T>> Function(int page) _fetchPage;

  Future<void> refresh() async {
    emit(PagedListState<T>());
    await loadMore();
  }

  Future<void> loadMore() async {
    if (state.isLoading || !state.hasMore) {
      return;
    }
    emit(PagedListState<T>(items: state.items, page: state.page, total: state.total, isLoading: true));
    try {
      final result = await _fetchPage(state.page + 1);
      emit(
        PagedListState<T>(
          items: [...state.items, ...result.items],
          page: result.currentPage,
          hasMore: result.hasMore,
          total: result.total,
        ),
      );
    } on ApiException catch (error) {
      emit(
        PagedListState<T>(
          items: state.items,
          page: state.page,
          total: state.total,
          hasMore: true,
          error: error.message,
        ),
      );
    }
  }
}
