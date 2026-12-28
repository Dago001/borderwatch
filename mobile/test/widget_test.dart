import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:borderwatch_mobile/main.dart';
import 'package:borderwatch_mobile/theme/tenant_theme.dart';

void main() {
  testWidgets('defaults to neutral global theme and switches to Nigeria Pilot NDS #007345',
      (WidgetTester tester) async {
    await tester.pumpWidget(const BorderWatchApp());

    expect(find.text('BORDERWATCH'), findsOneWidget);
    expect(find.textContaining('Pilot configuration'), findsNothing);
    expect(find.textContaining('Pending outbox: 0'), findsOneWidget);

    await tester.tap(find.text('NG Pilot'));
    await tester.pumpAndSettle();

    expect(find.text('BORDERWATCH — Nigeria Pilot'), findsOneWidget);
    expect(find.textContaining('NDS #007345'), findsOneWidget);
    expect(
      BorderWatchTenantTheme.nigeriaPilotNds.primaryColor,
      const Color(0xFF007345),
    );
  });

  testWidgets('creates and queues an offline incident report locally',
      (WidgetTester tester) async {
    await tester.pumpWidget(const BorderWatchApp());

    await tester.enterText(
      find.byKey(const Key('offline-title-input')),
      'Offline Patrol Sighting',
    );
    await tester.enterText(
      find.byKey(const Key('offline-description-input')),
      'Recorded offline near border post.',
    );

    await tester.ensureVisible(find.text('Queue for Sync'));
    await tester.tap(find.text('Queue for Sync'));
    await tester.pumpAndSettle();

    await tester.drag(find.byType(ListView), const Offset(0, -300));
    await tester.pumpAndSettle();

    expect(find.text('Offline Patrol Sighting'), findsOneWidget);
    expect(find.textContaining('Pending outbox: 1'), findsOneWidget);
    expect(find.textContaining('State: Queued'), findsOneWidget);
  });

  testWidgets('navigates to Community view and displays resident safety warning',
      (WidgetTester tester) async {
    await tester.pumpWidget(const BorderWatchApp());

    await tester.tap(find.text('Community'));
    await tester.pumpAndSettle();

    expect(find.text('Community Reporting'), findsOneWidget);
    expect(
      find.textContaining('do not confront, follow, detain, or investigate'),
      findsOneWidget,
    );
  });
}
