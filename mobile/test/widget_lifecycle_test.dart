import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _TestTripDialog extends StatefulWidget {
  const _TestTripDialog();

  @override
  State<_TestTripDialog> createState() => _TestTripDialogState();
}

class _TestTripDialogState extends State<_TestTripDialog> {
  final _distCtrl = TextEditingController(text: '10');
  final _fuelCtrl = TextEditingController(text: '20');

  @override
  void dispose() {
    _distCtrl.dispose();
    _fuelCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          TextField(controller: _distCtrl),
          TextField(controller: _fuelCtrl),
        ],
      ),
      actions: [
        TextButton(
          onPressed: () {
            FocusManager.instance.primaryFocus?.unfocus();
            Navigator.of(context).pop(true);
          },
          child: const Text('Save'),
        ),
      ],
    );
  }
}

class _TestManualFallbackSheet extends StatefulWidget {
  const _TestManualFallbackSheet();

  @override
  State<_TestManualFallbackSheet> createState() => _TestManualFallbackSheetState();
}

class _TestManualFallbackSheetState extends State<_TestManualFallbackSheet> {
  final _formKey = GlobalKey<FormState>();
  final _reasonCtrl = TextEditingController();
  String _selected = 'A';

  @override
  void dispose() {
    _reasonCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Form(
      key: _formKey,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          DropdownButtonFormField<String>(
            initialValue: _selected,
            items: const [
              DropdownMenuItem(value: 'A', child: Text('Item A')),
              DropdownMenuItem(value: 'B', child: Text('Item B')),
            ],
            onChanged: (v) {
              if (v != null) setState(() => _selected = v);
            },
          ),
          TextFormField(controller: _reasonCtrl),
          ElevatedButton(
            onPressed: () {
              final reason = _reasonCtrl.text.trim();
              FocusManager.instance.primaryFocus?.unfocus();
              Navigator.of(context).pop('$_selected:$reason');
            },
            child: const Text('Confirm'),
          ),
        ],
      ),
    );
  }
}

void main() {
  testWidgets('Dialog owning controllers disposes cleanly after fade-out', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: Builder(
          builder: (context) => Scaffold(
            body: ElevatedButton(
              onPressed: () async {
                await showDialog<bool>(
                  context: context,
                  builder: (_) => const _TestTripDialog(),
                );
              },
              child: const Text('Open'),
            ),
          ),
        ),
      ),
    );

    await tester.tap(find.text('Open'));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(TextField).first);
    await tester.enterText(find.byType(TextField).first, '25');
    await tester.pump();
    await tester.tap(find.text('Save'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 50));
    await tester.pumpAndSettle();
  });

  testWidgets('BottomSheet with Dropdown + TextFormField pops parent without _dependents assertion', (tester) async {
    String? poppedOutcome;
    await tester.pumpWidget(
      MaterialApp(
        home: Builder(
          builder: (rootCtx) => Scaffold(
            body: ElevatedButton(
              onPressed: () async {
                poppedOutcome = await Navigator.of(rootCtx).push<String>(
                  MaterialPageRoute(
                    builder: (_) => Builder(
                      builder: (pageCtx) => Scaffold(
                        body: ElevatedButton(
                          onPressed: () async {
                            final out = await showModalBottomSheet<String>(
                              context: pageCtx,
                              builder: (_) => const _TestManualFallbackSheet(),
                            );
                            if (out != null && pageCtx.mounted) {
                              await Future<void>.delayed(const Duration(milliseconds: 280));
                              if (pageCtx.mounted) {
                                Navigator.of(pageCtx).pop(out);
                              }
                            }
                          },
                          child: const Text('Fallback'),
                        ),
                      ),
                    ),
                  ),
                );
              },
              child: const Text('OpenPage'),
            ),
          ),
        ),
      ),
    );

    await tester.tap(find.text('OpenPage'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Fallback'));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(DropdownButtonFormField<String>));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Item B').last);
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextFormField), 'Oily QR');
    await tester.tap(find.text('Confirm'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 50));
    await tester.pumpAndSettle();
    expect(poppedOutcome, 'B:Oily QR');
  });

  testWidgets('Form route unfocuses before pop and shows confirmation SnackBar on parent', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: Builder(
          builder: (context) => Scaffold(
            body: ElevatedButton(
              onPressed: () async {
                final saved = await Navigator.of(context).push<bool>(
                  MaterialPageRoute(
                    builder: (_) => Builder(
                      builder: (childCtx) => Scaffold(
                        body: Form(
                          child: ListView(
                            children: [
                              const TextField(),
                              ElevatedButton(
                                onPressed: () async {
                                  FocusManager.instance.primaryFocus?.unfocus();
                                  await Future<void>.delayed(const Duration(milliseconds: 50));
                                  if (childCtx.mounted) {
                                    Navigator.of(childCtx).pop(true);
                                  }
                                },
                                child: const Text('Pop'),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ),
                  ),
                );
                if (saved == true && context.mounted) {
                  ScaffoldMessenger.of(context).showSnackBar(
                    const SnackBar(content: Text('Saved')),
                  );
                }
              },
              child: const Text('Push'),
            ),
          ),
        ),
      ),
    );

    await tester.tap(find.text('Push'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField), '123');
    await tester.pump();
    await tester.tap(find.text('Pop'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 50));
    await tester.pumpAndSettle();
    expect(find.text('Saved'), findsOneWidget);
  });

  testWidgets('BottomSheet search TextField unfocuses before popping selected vendor', (tester) async {
    String? chosen;
    await tester.pumpWidget(
      MaterialApp(
        home: Builder(
          builder: (context) => Scaffold(
            body: ElevatedButton(
              onPressed: () async {
                chosen = await showModalBottomSheet<String>(
                  context: context,
                  isScrollControlled: true,
                  builder: (ctx) => StatefulBuilder(
                    builder: (ctx, setModalState) => Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        TextField(onChanged: (_) => setModalState(() {})),
                        ListTile(
                          title: const Text('Vendor A'),
                          onTap: () {
                            FocusManager.instance.primaryFocus?.unfocus();
                            Navigator.of(ctx).pop('Vendor A');
                          },
                        ),
                      ],
                    ),
                  ),
                );
              },
              child: const Text('Pick'),
            ),
          ),
        ),
      ),
    );

    await tester.tap(find.text('Pick'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField), 'Ven');
    await tester.pump();
    await tester.tap(find.text('Vendor A'));
    await tester.pumpAndSettle();
    expect(chosen, 'Vendor A');
  });
}
