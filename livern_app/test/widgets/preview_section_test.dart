import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:livern_app/core/widgets/preview_section.dart';

Widget _host(Widget child) => MaterialApp(
  home: Scaffold(body: SingleChildScrollView(child: child)),
);

void main() {
  testWidgets('shows only the latest five rows and a Show more button with the full count', (tester) async {
    var viewAllTapped = false;
    await tester.pumpWidget(
      _host(
        PreviewSection<String>(
          title: 'Alerts',
          items: const ['a1', 'a2', 'a3', 'a4', 'a5', 'a6', 'a7'],
          itemBuilder: (context, item) => Text(item),
          onViewAll: () => viewAllTapped = true,
        ),
      ),
    );

    expect(find.text('a1'), findsOneWidget);
    expect(find.text('a5'), findsOneWidget);
    expect(find.text('a6'), findsNothing);
    await tester.tap(find.text('Show more (7)'));
    expect(viewAllTapped, isTrue);
  });

  testWidgets('hides Show more when everything already fits', (tester) async {
    await tester.pumpWidget(
      _host(
        PreviewSection<String>(
          title: 'Doors',
          items: const ['front', 'back'],
          itemBuilder: (context, item) => Text(item),
          onViewAll: () {},
        ),
      ),
    );

    expect(find.textContaining('Show more'), findsNothing);
  });

  testWidgets('uses the server total for paginated lists', (tester) async {
    await tester.pumpWidget(
      _host(
        PreviewSection<String>(
          title: 'Recent activity',
          items: const ['e1', 'e2', 'e3'],
          totalCount: 1282,
          itemBuilder: (context, item) => Text(item),
          onViewAll: () {},
        ),
      ),
    );

    expect(find.text('Show more (1282)'), findsOneWidget);
  });

  testWidgets('shows the empty text when there is nothing', (tester) async {
    await tester.pumpWidget(
      _host(
        PreviewSection<String>(
          title: 'Open alerts',
          items: const [],
          emptyText: 'All good. No open alerts.',
          itemBuilder: (context, item) => Text(item),
          onViewAll: () {},
        ),
      ),
    );

    expect(find.text('All good. No open alerts.'), findsOneWidget);
    expect(find.textContaining('Show more'), findsNothing);
  });
}
