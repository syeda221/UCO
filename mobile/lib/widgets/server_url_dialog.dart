import 'package:flutter/material.dart';
import '../core/config.dart';

/// Opens a dialog to inspect or update the backend API base URL.
Future<bool> showServerUrlDialog(BuildContext context) async {
  final currentUrl = await AppConfig.getBaseUrl();
  if (!context.mounted) return false;

  final updated = await showDialog<bool>(
    context: context,
    builder: (_) => _ServerUrlDialog(initialUrl: currentUrl),
  );
  return updated == true;
}

class _ServerUrlDialog extends StatefulWidget {
  final String initialUrl;

  const _ServerUrlDialog({required this.initialUrl});

  @override
  State<_ServerUrlDialog> createState() => _ServerUrlDialogState();
}

class _ServerUrlDialogState extends State<_ServerUrlDialog> {
  late final TextEditingController _ctrl;
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    _ctrl = TextEditingController(text: widget.initialUrl);
  }

  @override
  void dispose() {
    _ctrl.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (_saving) return;
    setState(() => _saving = true);
    FocusManager.instance.primaryFocus?.unfocus();
    await AppConfig.setBaseUrl(_ctrl.text);
    if (!mounted) return;
    Navigator.of(context).pop(true);
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('API Server URL'),
      content: TextField(
        controller: _ctrl,
        decoration: const InputDecoration(
          hintText: 'https://api.yourdomain.com/api/v1',
        ),
      ),
      actions: [
        TextButton(
          onPressed: _saving
              ? null
              : () {
                  FocusManager.instance.primaryFocus?.unfocus();
                  Navigator.of(context).pop(false);
                },
          child: const Text('Cancel'),
        ),
        FilledButton(
          onPressed: _saving ? null : _save,
          child: const Text('Save'),
        ),
      ],
    );
  }
}
