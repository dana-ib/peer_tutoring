import 'package:flutter_test/flutter_test.dart';
import 'package:peer_tutoring/main.dart';

void main() {
  testWidgets('App builds without a runtime exception', (tester) async {
    await tester.pumpWidget(const PeerTutoringApp());
    await tester.pump();
    expect(find.byType(PeerTutoringApp), findsOneWidget);
  });
}
