import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import '../core/theme.dart';
import '../models/local_models.dart';
import '../services/local_database.dart';

class QrScanResult {
  final LocalContainer container;
  final String scanMethod; // qr_scan | manual_fallback
  final String? fallbackReason;

  const QrScanResult({
    required this.container,
    required this.scanMethod,
    this.fallbackReason,
  });
}

class QrScannerScreen extends StatefulWidget {
  final int? selectedVendorId;

  const QrScannerScreen({super.key, this.selectedVendorId});

  @override
  State<QrScannerScreen> createState() => _QrScannerScreenState();
}

class _QrScannerScreenState extends State<QrScannerScreen>
    with SingleTickerProviderStateMixin, WidgetsBindingObserver {
  final MobileScannerController _scannerController = MobileScannerController(
    facing: CameraFacing.back,
    detectionSpeed: DetectionSpeed.normal,
    autoStart: false,
  );
  late final AnimationController _scanAnimCtrl;
  late final DateTime _openedAt;
  bool _torchOn = false;
  bool _processing = false;
  bool _matched = false;
  bool _startingCamera = false;
  String? _cameraStartError;
  LocalContainer? _matchedContainer;
  String? _statusMessage;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _openedAt = DateTime.now();
    _scanAnimCtrl = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 1400),
    )..repeat(reverse: true);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        _startScanner();
      }
    });
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && mounted && !_matched) {
      final scannerState = _scannerController.value;
      if (!scannerState.isRunning &&
          (scannerState.error != null || _cameraStartError != null)) {
        _startScanner(forceReset: true);
      }
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _scanAnimCtrl.dispose();
    _scannerController.dispose();
    super.dispose();
  }

  Future<void> _forceResetCameraSession() async {
    await _scannerController.stop();
    try {
      await const MethodChannel('dev.steenbakker.mobile_scanner/scanner/method')
          .invokeMethod<void>('stop', <String, Object?>{'force': true});
    } catch (_) {}
    await Future<void>.delayed(const Duration(milliseconds: 150));
  }

  Future<void> _startScanner({bool forceReset = false}) async {
    if (_startingCamera || !mounted) return;
    _startingCamera = true;
    if (_cameraStartError != null && mounted) {
      setState(() => _cameraStartError = null);
    }
    try {
      if (forceReset) {
        await _forceResetCameraSession();
        if (!mounted) return;
      }
      await _scannerController.start();
      if (!mounted) return;
      if (_scannerController.value.error?.errorCode ==
          MobileScannerErrorCode.controllerAlreadyInitialized) {
        await _forceResetCameraSession();
        if (!mounted) return;
        await _scannerController.start();
      }
    } catch (e) {
      if (mounted) {
        setState(() => _cameraStartError = 'Could not start camera: $e');
      }
    } finally {
      _startingCamera = false;
    }
  }

  String _describeScannerError(MobileScannerException error) {
    final details = error.errorDetails?.message?.trim();
    switch (error.errorCode) {
      case MobileScannerErrorCode.permissionDenied:
        return 'Camera permission was denied. Enable Camera access for UCO Trace in Settings, then tap Retry Camera.';
      case MobileScannerErrorCode.unsupported:
        return 'Back camera or barcode scanner is unavailable on this device. Use Manual Fallback below.';
      case MobileScannerErrorCode.controllerAlreadyInitialized:
        return 'Camera session is busy. Tap Retry Camera to reset it.';
      case MobileScannerErrorCode.controllerDisposed:
        return 'Scanner closed unexpectedly. Reopen or tap Retry Camera.';
      case MobileScannerErrorCode.controllerUninitialized:
        return 'Camera is still initializing. Tap Retry Camera.';
      case MobileScannerErrorCode.genericError:
        if (details != null && details.isNotEmpty) {
          return 'Camera scanner failed ($details).';
        }
        return 'Camera scanner could not start. Tap Retry Camera or use Manual Fallback below.';
    }
  }

  Future<void> _toggleTorch() async {
    final state = _scannerController.value;
    if (!state.isRunning || state.torchState == TorchState.unavailable) {
      return;
    }
    try {
      await _scannerController.toggleTorch();
      if (mounted) {
        setState(() => _torchOn = !_torchOn);
      }
    } catch (_) {
      if (mounted) {
        setState(() => _statusMessage = 'Flashlight unavailable on this camera.');
      }
    }
  }

  Future<void> _onDetect(BarcodeCapture capture) async {
    if (_processing) return;
    final first = capture.barcodes.firstOrNull;
    final code = (first?.rawValue ?? first?.displayValue)?.trim();
    if (code == null || code.isEmpty) return;

    setState(() {
      _processing = true;
      _statusMessage = 'Scanning $code...';
    });

    try {
      // Ensure the scanner animation is briefly visible even when QR is already in view.
      final elapsedMs = DateTime.now().difference(_openedAt).inMilliseconds;
      if (elapsedMs < 350) {
        await Future<void>.delayed(Duration(milliseconds: 350 - elapsedMs));
      }
      if (!mounted) return;

      final container = await LocalDatabase.instance.findContainerByQr(code);
      if (!mounted) return;

      if (container == null) {
        setState(() {
          _processing = false;
          _matched = false;
          _matchedContainer = null;
          _statusMessage = 'Unknown QR "$code" — use registered container or fallback.';
        });
        return;
      }

      HapticFeedback.mediumImpact();
      setState(() {
        _matched = true;
        _matchedContainer = container;
        _statusMessage = 'Verified: ${container.qrCode} • ${container.qualiplastTier}';
      });

      await Future<void>.delayed(const Duration(milliseconds: 650));
      if (!mounted) return;

      await _scannerController.stop();
      if (!mounted) return;
      Navigator.of(context).pop(
        QrScanResult(container: container, scanMethod: 'qr_scan'),
      );
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _processing = false;
        _matched = false;
        _statusMessage = 'Scan lookup failed: $e';
      });
    }
  }

  /// Required fallback when QR sticker is oily/damaged in the field.
  Future<void> _openManualFallback() async {
    final containers = await LocalDatabase.instance.getContainers(vendorId: widget.selectedVendorId);
    if (!mounted) return;

    if (containers.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('No cached containers available. Refresh master data first.')),
      );
      return;
    }

    final outcome = await showModalBottomSheet<QrScanResult>(
      context: context,
      isScrollControlled: true,
      backgroundColor: UcoColors.card,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (_) => _ManualFallbackSheet(containers: containers),
    );

    if (outcome != null && mounted) {
      await _scannerController.stop();
      // Let the modal bottom sheet route finish deactivating its focus scope before popping.
      await Future<void>.delayed(const Duration(milliseconds: 280));
      if (mounted) {
        Navigator.of(context).pop(outcome);
      }
    }
  }

  Widget _buildCameraErrorView(String message) {
    return ColoredBox(
      color: Colors.black,
      child: Center(
        child: Container(
          margin: const EdgeInsets.symmetric(horizontal: 24),
          padding: const EdgeInsets.all(20),
          decoration: BoxDecoration(
            color: UcoColors.charcoal,
            borderRadius: BorderRadius.circular(20),
            border: Border.all(color: Colors.white24),
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(Icons.videocam_off_outlined, color: UcoColors.lime, size: 40),
              const SizedBox(height: 12),
              Text(
                message,
                textAlign: TextAlign.center,
                style: const TextStyle(color: Colors.white, fontSize: 13, height: 1.4),
              ),
              const SizedBox(height: 16),
              Wrap(
                spacing: 10,
                runSpacing: 8,
                alignment: WrapAlignment.center,
                children: [
                  FilledButton.icon(
                    style: FilledButton.styleFrom(
                      backgroundColor: UcoColors.lime,
                      foregroundColor: UcoColors.ink,
                    ),
                    onPressed: () => _startScanner(forceReset: true),
                    icon: const Icon(Icons.refresh, size: 18),
                    label: const Text('Retry Camera', style: TextStyle(fontWeight: FontWeight.w700)),
                  ),
                  OutlinedButton.icon(
                    style: OutlinedButton.styleFrom(
                      foregroundColor: Colors.white,
                      side: const BorderSide(color: Colors.white38),
                    ),
                    onPressed: _openManualFallback,
                    icon: const Icon(Icons.edit_note, size: 18),
                    label: const Text('Manual Fallback'),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.black,
      body: Stack(
        children: [
          if (_cameraStartError != null)
            _buildCameraErrorView(_cameraStartError!)
          else
            MobileScanner(
              controller: _scannerController,
              onDetect: _onDetect,
              onDetectError: (error, _) {
                if (mounted) {
                  setState(() => _statusMessage = 'Could not read frame: $error');
                }
              },
              errorBuilder: (_, error, _) => _buildCameraErrorView(_describeScannerError(error)),
            ),
          SafeArea(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      CircleAvatar(
                        backgroundColor: UcoColors.charcoal.withValues(alpha: 0.85),
                        child: IconButton(
                          icon: const Icon(Icons.close, color: Colors.white),
                          onPressed: () => Navigator.of(context).pop(),
                        ),
                      ),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                        decoration: BoxDecoration(
                          color: UcoColors.charcoal.withValues(alpha: 0.85),
                          borderRadius: BorderRadius.circular(999),
                        ),
                        child: const Text(
                          'Scan Container QR',
                          style: TextStyle(color: Colors.white, fontWeight: FontWeight.w600, fontSize: 13),
                        ),
                      ),
                      const SizedBox(width: 40),
                    ],
                  ),
                  ValueListenableBuilder<MobileScannerState>(
                    valueListenable: _scannerController,
                    builder: (_, scannerState, _) {
                      if (_cameraStartError != null || scannerState.error != null) {
                        return const SizedBox.shrink();
                      }
                      return Center(
                        child: ClipRRect(
                          borderRadius: BorderRadius.circular(24),
                          child: Container(
                            width: 248,
                            height: 248,
                            decoration: BoxDecoration(
                              color: _matched ? UcoColors.lime.withValues(alpha: 0.16) : Colors.transparent,
                              border: Border.all(
                                color: UcoColors.lime,
                                width: _matched ? 4 : 3,
                              ),
                              borderRadius: BorderRadius.circular(24),
                            ),
                            child: Stack(
                              children: [
                                if (!_matched)
                                  AnimatedBuilder(
                                    animation: _scanAnimCtrl,
                                    builder: (_, _) {
                                      final topPos = 12.0 + (_scanAnimCtrl.value * 212.0);
                                      return Positioned(
                                        left: 14,
                                        right: 14,
                                        top: topPos,
                                        child: Container(
                                          height: 3,
                                          decoration: BoxDecoration(
                                            color: UcoColors.lime,
                                            borderRadius: BorderRadius.circular(999),
                                            boxShadow: [
                                              BoxShadow(
                                                color: UcoColors.lime.withValues(alpha: 0.85),
                                                blurRadius: 12,
                                                spreadRadius: 2,
                                              ),
                                            ],
                                          ),
                                        ),
                                      );
                                    },
                                  )
                                else
                                  Center(
                                    child: Container(
                                      margin: const EdgeInsets.symmetric(horizontal: 18),
                                      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                                      decoration: BoxDecoration(
                                        color: UcoColors.charcoal.withValues(alpha: 0.92),
                                        borderRadius: BorderRadius.circular(18),
                                        border: Border.all(color: UcoColors.lime, width: 1.5),
                                      ),
                                      child: Column(
                                        mainAxisSize: MainAxisSize.min,
                                        children: [
                                          const CircleAvatar(
                                            radius: 18,
                                            backgroundColor: UcoColors.lime,
                                            child: Icon(Icons.check_rounded, color: UcoColors.ink, size: 22),
                                          ),
                                          const SizedBox(height: 8),
                                          Text(
                                            _matchedContainer?.qrCode ?? 'QR Matched',
                                            textAlign: TextAlign.center,
                                            style: const TextStyle(
                                              color: UcoColors.lime,
                                              fontWeight: FontWeight.w800,
                                              fontSize: 13,
                                            ),
                                          ),
                                          if (_matchedContainer != null)
                                            Text(
                                              _matchedContainer!.qualiplastTier,
                                              textAlign: TextAlign.center,
                                              style: const TextStyle(
                                                color: Colors.white,
                                                fontSize: 11,
                                                fontWeight: FontWeight.w600,
                                              ),
                                            ),
                                        ],
                                      ),
                                    ),
                                  ),
                              ],
                            ),
                          ),
                        ),
                      );
                    },
                  ),
                  Column(
                    children: [
                      if (_statusMessage != null)
                        Container(
                          margin: const EdgeInsets.only(bottom: 12),
                          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                          decoration: BoxDecoration(
                            color: UcoColors.charcoal,
                            borderRadius: BorderRadius.circular(14),
                          ),
                          child: Text(
                            _statusMessage!,
                            style: const TextStyle(color: Colors.white, fontSize: 12),
                            textAlign: TextAlign.center,
                          ),
                        ),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                        decoration: BoxDecoration(
                          color: UcoColors.charcoal,
                          borderRadius: BorderRadius.circular(999),
                        ),
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            TextButton.icon(
                              onPressed: _toggleTorch,
                              icon: Icon(
                                _torchOn ? Icons.flashlight_on : Icons.flashlight_off,
                                color: _torchOn ? UcoColors.lime : Colors.white,
                              ),
                              label: Text(
                                _torchOn ? 'Flash On' : 'Flash Off',
                                style: const TextStyle(color: Colors.white, fontSize: 12),
                              ),
                            ),
                            TextButton.icon(
                              onPressed: _openManualFallback,
                              icon: const Icon(Icons.edit_note, color: UcoColors.lime),
                              label: const Text(
                                'QR Unreadable?',
                                style: TextStyle(color: UcoColors.lime, fontWeight: FontWeight.w700, fontSize: 12),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _ManualFallbackSheet extends StatefulWidget {
  final List<LocalContainer> containers;

  const _ManualFallbackSheet({required this.containers});

  @override
  State<_ManualFallbackSheet> createState() => _ManualFallbackSheetState();
}

class _ManualFallbackSheetState extends State<_ManualFallbackSheet> {
  final _formKey = GlobalKey<FormState>();
  final _reasonCtrl = TextEditingController();
  late LocalContainer _selected;

  @override
  void initState() {
    super.initState();
    _selected = widget.containers.first;
  }

  @override
  void dispose() {
    _reasonCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(
        left: 20,
        right: 20,
        top: 20,
        bottom: MediaQuery.of(context).viewInsets.bottom + 24,
      ),
      child: Form(
        key: _formKey,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Text(
              'Unreadable QR Fallback',
              style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800),
            ),
            const SizedBox(height: 4),
            const Text(
              'Select the container manually and enter why the QR could not be scanned (logged for audit).',
              style: TextStyle(fontSize: 12, color: UcoColors.mutedInk),
            ),
            const SizedBox(height: 16),
            DropdownButtonFormField<LocalContainer>(
              initialValue: _selected,
              items: widget.containers
                  .map(
                    (c) => DropdownMenuItem(
                      value: c,
                      child: Text(
                        '${c.qrCode} • ${c.qualiplastTier}${c.custodyState == 'collected' ? ' (In Transit)' : ''}',
                      ),
                    ),
                  )
                  .toList(),
              onChanged: (v) {
                if (v != null) setState(() => _selected = v);
              },
              decoration: const InputDecoration(labelText: 'Select Container'),
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _reasonCtrl,
              maxLines: 2,
              decoration: const InputDecoration(
                labelText: 'Mandatory Reason *',
                hintText: 'e.g. QR sticker covered in oil / torn',
              ),
              validator: (v) => (v == null || v.trim().length < 5)
                  ? 'Please enter a clear reason (min 5 chars)'
                  : null,
            ),
            const SizedBox(height: 18),
            ElevatedButton(
              style: ElevatedButton.styleFrom(
                backgroundColor: UcoColors.charcoal,
                foregroundColor: Colors.white,
                padding: const EdgeInsets.symmetric(vertical: 14),
                shape: const StadiumBorder(),
              ),
              onPressed: () {
                if (!_formKey.currentState!.validate()) return;
                final reason = _reasonCtrl.text.trim();
                FocusManager.instance.primaryFocus?.unfocus();
                Navigator.of(context).pop(
                  QrScanResult(
                    container: _selected,
                    scanMethod: 'manual_fallback',
                    fallbackReason: reason,
                  ),
                );
              },
              child: const Text('Confirm Manual Fallback', style: TextStyle(fontWeight: FontWeight.w700)),
            ),
          ],
        ),
      ),
    );
  }
}
