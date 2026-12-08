import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/states.dart';
import '../../../data/models/event.dart';
import '../cubit/paged_list_cubit.dart';

/// The "Show more" page for server-paginated lists: loads more as the user scrolls.
class PagedListPage<T> extends StatelessWidget {
  const PagedListPage({
    super.key,
    required this.title,
    required this.fetchPage,
    required this.itemBuilder,
    this.emptyText = 'Nothing here yet.',
  });

  final String title;
  final Future<PageResult<T>> Function(int page) fetchPage;
  final Widget Function(BuildContext context, T item) itemBuilder;
  final String emptyText;

  @override
  Widget build(BuildContext context) => BlocProvider(
    create: (_) => PagedListCubit<T>(fetchPage)..loadMore(),
    child: Scaffold(
      appBar: AppBar(title: Text(title)),
      body: BlocBuilder<PagedListCubit<T>, PagedListState<T>>(
        builder: (context, state) {
          final cubit = context.read<PagedListCubit<T>>();
          if (state.isFirstLoad) {
            return const LoadingView();
          }
          if (state.items.isEmpty && state.error != null) {
            return ErrorView(message: state.error!, onRetry: cubit.refresh);
          }
          if (state.items.isEmpty) {
            return Center(
              child: Text(emptyText, style: const TextStyle(color: AppColors.muted)),
            );
          }

          return RefreshIndicator(
            onRefresh: cubit.refresh,
            child: NotificationListener<ScrollNotification>(
              onNotification: (notification) {
                if (notification.metrics.extentAfter < 400) {
                  cubit.loadMore();
                }

                return false;
              },
              child: ListView.separated(
                padding: const EdgeInsets.only(bottom: Gap.xl),
                itemCount: state.items.length + 1,
                separatorBuilder: (_, index) => const Divider(indent: Gap.l, endIndent: Gap.l),
                itemBuilder: (context, index) {
                  if (index < state.items.length) {
                    return ColoredBox(color: AppColors.surface, child: itemBuilder(context, state.items[index]));
                  }

                  return Padding(
                    padding: const EdgeInsets.all(Gap.l),
                    child: Center(
                      child: state.isLoading
                          ? const CircularProgressIndicator()
                          : state.error != null
                          ? TextButton(onPressed: cubit.loadMore, child: const Text('Load more'))
                          : Text(
                              state.hasMore ? '' : 'Showing all ${state.total}',
                              style: const TextStyle(color: AppColors.muted, fontSize: 12),
                            ),
                    ),
                  );
                },
              ),
            ),
          );
        },
      ),
    ),
  );
}
