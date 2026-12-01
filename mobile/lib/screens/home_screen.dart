import 'package:flutter/material.dart';
import '../core/config.dart';
import '../core/theme.dart';
import '../models/local_models.dart';
import '../services/api_client.dart';
import '../services/local_database.dart';
import '../services/sync_engine.dart';
import 'collection_detail_screen.dart';
import 'login_screen.dart';
import 'new_collection_screen.dart';
import 'qr_scanner_screen.dart';
import '../widgets/server_url_dialog.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> with WidgetsBindingObserver {
  int _tabIndex = 0;

  String _collectorName = 'Collector';
  String _collectorPhone = '';
  int? _collectorId;
  String? _collectorIdNumber;
  String? _assignedArea;
  String? _vehicleDetails;
  String? _lastMasterSync;
  String _search = '';
  String _queueFilter = 'all';

  int _pendingEvents = 0;
  int _pendingPhotos = 0;
  int _todayCount = 0;
  double _todayLiters = 0;
  double _density = 0.92;
  LocalDailyTrip? _todayTrip;

  List<OfflineCollection> _collections = [];
  List<LocalVendor> _vendors = [];
  List<LocalContainer> _containers = [];
  List<ServerCollectionSummary> _serverHistory = [];
  bool _loadingServerHistory = false;
  bool _wasSyncing = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    SyncEngine.instance.addListener(_onSyncUpdate);
    SyncEngine.instance.initMonitoring();
    _loadData();
    _loadServerHistory();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    SyncEngine.instance.removeListener(_onSyncUpdate);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      SyncEngine.instance.checkConnectivityAndSync();
      _loadData();
    }
  }

  void _onSyncUpdate() {
    if (!mounted) return;
    final nowSyncing = SyncEngine.instance.isSyncing;
    final finishedSync = _wasSyncing && !nowSyncing;
    _wasSyncing = nowSyncing;
    _loadData();
    if (finishedSync) {
      _loadServerHistory();
    }
  }

  Future<void> _loadData() async {
    final collectorId = await AppConfig.getCollectorId();
    final name = await AppConfig.getCollectorName();
    final phone = await AppConfig.getCollectorPhone();
    final idNumber = await AppConfig.getCollectorIdNumber();
    final area = await AppConfig.getCollectorArea();
    final vehicle = await AppConfig.getCollectorVehicle();
    final masterSync = await LocalDatabase.instance.getLastMasterSync();
    final density = await LocalDatabase.instance.getConfiguredDensity();
    final todayDate = DateTime.now().toUtc().toIso8601String().substring(0, 10);
    final todayTrip = await LocalDatabase.instance.getTripForDate(todayDate, collectorId: collectorId);
    final stats = await LocalDatabase.instance.getDashboardStats(collectorId: collectorId);
    final collections = await LocalDatabase.instance.getCollections(collectorId: collectorId);
    final vendors = await LocalDatabase.instance.getVendors();
    final containers = await LocalDatabase.instance.getContainers();

    if (!mounted) return;
    setState(() {
      _collectorId = collectorId;
      _collectorName = name ?? 'Collector';
      _collectorPhone = phone ?? '';
      _collectorIdNumber = idNumber;
      _assignedArea = area;
      _vehicleDetails = vehicle;
      _lastMasterSync = masterSync;
      _density = density;
      _todayTrip = todayTrip;
      _pendingEvents = stats.pendingEvents;
      _pendingPhotos = stats.pendingPhotos;
      _todayCount = stats.todayCount;
      _todayLiters = stats.todayLiters;
      _collections = collections;
      _vendors = vendors;
      _containers = containers;
    });
  }

  Future<void> _loadServerHistory() async {
    if (!SyncEngine.instance.isOnline || _loadingServerHistory) return;
    if (mounted) setState(() => _loadingServerHistory = true);
    try {
      final list = await ApiClient().fetchMyHistory();
      if (!mounted) return;
      setState(() => _serverHistory = list);
    } catch (_) {
      // Offline or session issue; local SQLite history remains available.
    } finally {
      if (mounted) setState(() => _loadingServerHistory = false);
    }
  }

  Future<void> _triggerSync() async {
    await SyncEngine.instance.refreshMasterData();
    final res = await SyncEngine.instance.syncAllPending();
    await _loadData();
    await _loadServerHistory();
    if (!mounted) return;

    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          res.authError ?? 'Sync done: ${res.syncedEvents} completed, ${res.failedEvents} pending.',
        ),
      ),
    );
  }

  Future<void> _quickQrToNewCollection() async {
    final scan = await Navigator.of(context).push<QrScanResult>(
      MaterialPageRoute(builder: (_) => const QrScannerScreen()),
    );
    if (scan == null || !mounted) return;
    FocusManager.instance.primaryFocus?.unfocus();
    final created = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => NewCollectionScreen(
          preScannedContainer: scan.container,
          preScanMethod: scan.scanMethod,
          preFallbackReason: scan.fallbackReason,
        ),
      ),
    );
    if (!mounted) return;
    await _loadData();
    if (!SyncEngine.instance.isSyncing) {
      _loadServerHistory();
    }
    if (created == true && mounted) {
      _showSavedCollectionSnackBar();
    }
  }

  Future<void> _startNewCollection({LocalVendor? vendor}) async {
    FocusManager.instance.primaryFocus?.unfocus();
    final created = await Navigator.of(context).push<bool>(
      MaterialPageRoute(builder: (_) => NewCollectionScreen(preSelectedVendor: vendor)),
    );
    if (!mounted) return;
    await _loadData();
    if (!SyncEngine.instance.isSyncing) {
      _loadServerHistory();
    }
    if (created == true && mounted) {
      _showSavedCollectionSnackBar();
    }
  }

  void _showSavedCollectionSnackBar() {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          SyncEngine.instance.isOnline
              ? 'Collection saved — syncing in background...'
              : 'Collection saved offline — will auto-sync when online.',
        ),
      ),
    );
  }

  Future<void> _openDailyTripDialog() async {
    final todayDate = DateTime.now().toUtc().toIso8601String().substring(0, 10);
    final result = await showDialog<({double distanceKm, double fuelCost})>(
      context: context,
      builder: (_) => _DailyTripDialog(
        todayDate: todayDate,
        initialDistanceKm: _todayTrip?.totalDistanceKm ?? 0,
        initialFuelCost: _todayTrip?.fuelTripCost ?? 0,
      ),
    );

    if (result != null) {
      final trip = LocalDailyTrip(
        collectorId: _collectorId,
        tripDate: todayDate,
        totalDistanceKm: result.distanceKm,
        fuelTripCost: result.fuelCost,
        collectorPay: 0,
        syncStatus: 'pending',
      );
      await LocalDatabase.instance.upsertLocalTrip(trip);
      await SyncEngine.instance.enqueueImmediateSync();
      if (SyncEngine.instance.isOnline) {
        SyncEngine.instance.syncAllPending();
      }
      await _loadData();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text("Today's trip distance & fuel saved.")),
        );
      }
    }
  }

  Future<void> _openServerUrlDialog() async {
    final updated = await showServerUrlDialog(context);
    if (updated && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Server URL updated.')),
      );
    }
  }

  Future<void> _openProfileSheet() async {
    await showModalBottomSheet<void>(
      context: context,
      backgroundColor: UcoColors.card,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (ctx) => Padding(
        padding: const EdgeInsets.all(22),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                CircleAvatar(
                  radius: 22,
                  backgroundColor: UcoColors.charcoal,
                  child: Text(
                    _collectorName.isNotEmpty ? _collectorName[0].toUpperCase() : 'C',
                    style: const TextStyle(color: UcoColors.lime, fontWeight: FontWeight.w800),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(_collectorName, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
                      Text(
                        [
                          if (_collectorPhone.isNotEmpty) _collectorPhone,
                          ?_collectorIdNumber,
                        ].join(' • '),
                        style: const TextStyle(fontSize: 12, color: UcoColors.mutedInk),
                      ),
                    ],
                  ),
                ),
              ],
            ),
            if (_assignedArea != null || _vehicleDetails != null) ...[
              const SizedBox(height: 12),
              Wrap(
                spacing: 8,
                runSpacing: 6,
                children: [
                  if (_assignedArea != null) _miniBadge('Route: $_assignedArea', UcoColors.softLimeBg),
                  if (_vehicleDetails != null) _miniBadge(_vehicleDetails!, UcoColors.surfaceLow),
                ],
              ),
            ],
            const SizedBox(height: 16),
            ListTile(
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
              tileColor: UcoColors.surfaceLow,
              leading: const Icon(Icons.cloud_download_outlined),
              title: const Text('Refresh Vendors & Containers', style: TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
              onTap: () async {
                Navigator.pop(ctx);
                final ok = await SyncEngine.instance.refreshMasterData();
                await _loadData();
                if (!mounted) return;
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(content: Text(ok ? 'Master data refreshed.' : 'Could not refresh (offline?).')),
                );
              },
            ),
            const SizedBox(height: 10),
            ListTile(
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
              tileColor: UcoColors.surfaceLow,
              leading: const Icon(Icons.dns_outlined),
              title: const Text('Configure Server URL', style: TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
              onTap: () {
                Navigator.pop(ctx);
                _openServerUrlDialog();
              },
            ),
            const SizedBox(height: 10),
            ListTile(
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
              tileColor: const Color(0xFFFFDAD6),
              leading: const Icon(Icons.logout, color: UcoColors.danger),
              title: const Text('Sign Out', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 14, color: UcoColors.danger)),
              subtitle: _pendingEvents > 0
                  ? Text('Warning: $_pendingEvents pickup(s) still pending upload!', style: const TextStyle(fontSize: 11))
                  : null,
              onTap: () async {
                Navigator.pop(ctx);
                if (_pendingEvents > 0 && mounted) {
                  final choice = await showDialog<String>(
                    context: context,
                    builder: (dCtx) => AlertDialog(
                      title: const Text('Unsynced Pickups Pending'),
                      content: Text(
                        '$_pendingEvents pickup(s) have not finished uploading to the server. Sync before signing out so another user cannot access this session.',
                      ),
                      actions: [
                        TextButton(
                          onPressed: () => Navigator.pop(dCtx, 'cancel'),
                          child: const Text('Cancel'),
                        ),
                        TextButton(
                          onPressed: () => Navigator.pop(dCtx, 'sync'),
                          child: const Text('Sync Now'),
                        ),
                        FilledButton(
                          style: FilledButton.styleFrom(backgroundColor: UcoColors.danger),
                          onPressed: () => Navigator.pop(dCtx, 'logout'),
                          child: const Text('Sign Out Anyway'),
                        ),
                      ],
                    ),
                  );
                  if (choice == 'sync') {
                    await _triggerSync();
                    return;
                  }
                  if (choice != 'logout') return;
                }
                await ApiClient().logout();
                await AppConfig.clearSession();
                if (!mounted) return;
                Navigator.of(context).pushReplacement(
                  MaterialPageRoute(builder: (_) => const LoginScreen()),
                );
              },
            ),
          ],
        ),
      ),
    );
  }

  IconData _tierIcon(String tier) {
    switch (tier.toLowerCase()) {
      case 'hotel':
        return Icons.hotel_outlined;
      case 'restaurant':
        return Icons.restaurant_outlined;
      default:
        return Icons.storefront_outlined;
    }
  }

  String _routeSubtitle() {
    if (_assignedArea != null && _assignedArea!.isNotEmpty) {
      return _vehicleDetails != null ? 'Route: $_assignedArea • $_vehicleDetails' : 'Route: $_assignedArea';
    }
    if (_vehicleDetails != null && _vehicleDetails!.isNotEmpty) {
      return 'Vehicle: $_vehicleDetails';
    }
    return 'Field Operations';
  }

  @override
  Widget build(BuildContext context) {
    final isOnline = SyncEngine.instance.isOnline;

    return Scaffold(
      backgroundColor: UcoColors.canvas,
      body: SafeArea(
        bottom: false,
        child: Stack(
          children: [
            IndexedStack(
              index: _tabIndex,
              children: [
                _buildHomeTab(isOnline),
                _buildVendorsTab(),
                _buildQueueTab(isOnline),
                _buildHistoryTab(),
              ],
            ),

            // Floating Electric Lime CTA + 4-Tab Pill Nav (Stitch layout)
            Positioned(
              left: 18,
              right: 18,
              bottom: 14,
              child: SafeArea(
                top: false,
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    if (_tabIndex == 0 || _tabIndex == 1) ...[
                      InkWell(
                        onTap: () => _startNewCollection(),
                        borderRadius: BorderRadius.circular(999),
                        child: Container(
                          height: 54,
                          width: double.infinity,
                          decoration: BoxDecoration(
                            color: UcoColors.lime,
                            borderRadius: BorderRadius.circular(999),
                            boxShadow: UcoColors.limeButtonShadow,
                          ),
                          child: const Row(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              Icon(Icons.add, color: UcoColors.ink, size: 22),
                              SizedBox(width: 8),
                              Text(
                                'New Collection',
                                style: TextStyle(
                                  color: UcoColors.ink,
                                  fontSize: 15,
                                  fontWeight: FontWeight.w800,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                      const SizedBox(height: 12),
                    ],
                    Container(
                      height: 64,
                      padding: const EdgeInsets.symmetric(horizontal: 8),
                      decoration: BoxDecoration(
                        color: UcoColors.card.withValues(alpha: 0.96),
                        borderRadius: BorderRadius.circular(999),
                        boxShadow: UcoColors.softCardShadow,
                        border: Border.all(color: UcoColors.border),
                      ),
                      child: Row(
                        mainAxisAlignment: MainAxisAlignment.spaceAround,
                        children: [
                          _navItem(0, Icons.home_rounded, 'Home'),
                          _navItem(1, Icons.storefront_outlined, 'Vendors'),
                          _navItem(2, Icons.sync_rounded, 'Sync', badgeCount: _pendingEvents),
                          _navItem(3, Icons.history_rounded, 'History'),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _navItem(int idx, IconData icon, String label, {int badgeCount = 0}) {
    final active = _tabIndex == idx;
    return GestureDetector(
      onTap: () {
        setState(() => _tabIndex = idx);
        if (idx == 3 && _serverHistory.isEmpty) {
          _loadServerHistory();
        }
      },
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 180),
        padding: EdgeInsets.symmetric(horizontal: active ? 16 : 12, vertical: 10),
        decoration: BoxDecoration(
          color: active ? UcoColors.charcoal : Colors.transparent,
          borderRadius: BorderRadius.circular(999),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Stack(
              clipBehavior: Clip.none,
              children: [
                Icon(icon, size: 22, color: active ? UcoColors.lime : UcoColors.mutedInk),
                if (badgeCount > 0)
                  Positioned(
                    right: -3,
                    top: -3,
                    child: Container(
                      width: 8,
                      height: 8,
                      decoration: const BoxDecoration(color: UcoColors.amber, shape: BoxShape.circle),
                    ),
                  ),
              ],
            ),
            if (active) ...[
              const SizedBox(width: 6),
              Text(
                label,
                style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700),
              ),
            ],
          ],
        ),
      ),
    );
  }

  Widget _buildHomeTab(bool isOnline) {
    final visible = _collections.where((c) {
      if (_search.trim().isEmpty) return true;
      final q = _search.trim().toLowerCase();
      return c.vendorName.toLowerCase().contains(q) || c.containerQrCode.toLowerCase().contains(q);
    }).toList();

    return RefreshIndicator(
      onRefresh: _triggerSync,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(18, 12, 18, 165),
        children: [
          // Header
          Row(
            children: [
              GestureDetector(
                onTap: _openProfileSheet,
                child: Stack(
                  clipBehavior: Clip.none,
                  children: [
                    CircleAvatar(
                      radius: 22,
                      backgroundColor: UcoColors.charcoal,
                      child: Text(
                        _collectorName.isNotEmpty ? _collectorName[0].toUpperCase() : 'C',
                        style: const TextStyle(color: UcoColors.lime, fontWeight: FontWeight.w800),
                      ),
                    ),
                    Positioned(
                      right: 0,
                      bottom: 0,
                      child: Container(
                        width: 12,
                        height: 12,
                        decoration: BoxDecoration(
                          color: isOnline ? UcoColors.lime : UcoColors.amber,
                          shape: BoxShape.circle,
                          border: Border.all(color: UcoColors.canvas, width: 2),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(_collectorName, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
                    Row(
                      children: [
                        const Icon(Icons.location_on_outlined, size: 13, color: UcoColors.mutedInk),
                        const SizedBox(width: 3),
                        Expanded(
                          child: Text(
                            _routeSubtitle(),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(fontSize: 12, color: UcoColors.mutedInk),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
              Container(
                decoration: BoxDecoration(
                  color: UcoColors.card,
                  shape: BoxShape.circle,
                  boxShadow: UcoColors.softCardShadow,
                ),
                child: Stack(
                  children: [
                    IconButton(
                      icon: const Icon(Icons.notifications_none_rounded, color: UcoColors.ink),
                      onPressed: () => setState(() => _tabIndex = 2),
                    ),
                    if (_pendingEvents > 0)
                      const Positioned(
                        right: 11,
                        top: 11,
                        child: CircleAvatar(radius: 4, backgroundColor: UcoColors.lime),
                      ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 16),

          // Search & Quick QR Scan
          Row(
            children: [
              Expanded(
                child: Container(
                  decoration: BoxDecoration(
                    color: UcoColors.card,
                    borderRadius: BorderRadius.circular(999),
                    boxShadow: UcoColors.softCardShadow,
                  ),
                  child: TextField(
                    onChanged: (v) => setState(() => _search = v),
                    decoration: InputDecoration(
                      filled: true,
                      fillColor: UcoColors.card,
                      hintText: 'Search synced pickups or QR...',
                      prefixIcon: const Icon(Icons.search, color: UcoColors.mutedInk),
                      border: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(999),
                        borderSide: BorderSide.none,
                      ),
                    ),
                  ),
                ),
              ),
              const SizedBox(width: 10),
              InkWell(
                onTap: _quickQrToNewCollection,
                borderRadius: BorderRadius.circular(18),
                child: Container(
                  width: 52,
                  height: 52,
                  decoration: BoxDecoration(
                    color: UcoColors.card,
                    borderRadius: BorderRadius.circular(18),
                    boxShadow: UcoColors.softCardShadow,
                  ),
                  child: const Icon(Icons.qr_code_scanner, color: UcoColors.ink),
                ),
              ),
            ],
          ),
          const SizedBox(height: 16),

          if (SyncEngine.instance.authBlockedMessage != null)
            Container(
              margin: const EdgeInsets.only(bottom: 14),
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                color: const Color(0xFFFFDAD6),
                borderRadius: BorderRadius.circular(18),
              ),
              child: Text(
                'Sync Paused: ${SyncEngine.instance.authBlockedMessage} Local pickups remain safe.',
                style: const TextStyle(fontSize: 12, color: Color(0xFF93000A), fontWeight: FontWeight.w600),
              ),
            ),

          // Stitch Hero Gradient Card with Vector Route Painter
          ClipRRect(
            borderRadius: BorderRadius.circular(26),
            child: Container(
              decoration: BoxDecoration(
                gradient: UcoColors.heroGradient,
                boxShadow: UcoColors.softCardShadow,
              ),
              child: Stack(
                children: [
                  Positioned.fill(
                    child: CustomPaint(painter: _HeroRoutePainter()),
                  ),
                  Padding(
                    padding: const EdgeInsets.all(20),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Row(
                              children: [
                                Container(
                                  width: 9,
                                  height: 9,
                                  decoration: BoxDecoration(
                                    color: isOnline ? UcoColors.lime : UcoColors.amber,
                                    shape: BoxShape.circle,
                                  ),
                                ),
                                const SizedBox(width: 7),
                                Text(
                                  isOnline ? 'SYNC STATUS: ONLINE' : 'OFFLINE MODE',
                                  style: const TextStyle(
                                    color: Colors.white,
                                    fontSize: 11,
                                    fontWeight: FontWeight.w700,
                                    letterSpacing: 0.6,
                                  ),
                                ),
                              ],
                            ),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                              decoration: BoxDecoration(
                                color: UcoColors.charcoalSurface,
                                borderRadius: BorderRadius.circular(999),
                              ),
                              child: Text(
                                '$_pendingEvents Pending Sync',
                                style: TextStyle(
                                  color: _pendingEvents > 0 ? UcoColors.amber : UcoColors.lime,
                                  fontSize: 11,
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 12),
                        Text(
                          _pendingEvents == 0
                              ? 'All Field Pickups Synced'
                              : '$_pendingEvents Event(s) • $_pendingPhotos Photo(s) Queued',
                          style: const TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.w800),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          '${_vendors.length} Vendors • ${_containers.length} QR Containers Cached',
                          style: const TextStyle(color: Color(0xFFC8CCC3), fontSize: 12, fontWeight: FontWeight.w500),
                        ),
                        const SizedBox(height: 16),
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Expanded(
                              child: Text(
                                _lastMasterSync != null
                                    ? 'Synced: ${_lastMasterSync!.substring(0, 16).replaceFirst('T', ' ')}'
                                    : 'Tap Sync Now to update registry',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(color: Color(0xFFA3A6A0), fontSize: 11),
                              ),
                            ),
                            const SizedBox(width: 8),
                            ElevatedButton.icon(
                              style: ElevatedButton.styleFrom(
                                backgroundColor: UcoColors.lime,
                                foregroundColor: UcoColors.ink,
                                elevation: 0,
                                shape: const StadiumBorder(),
                                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                              ),
                              onPressed: SyncEngine.instance.isSyncing ? null : _triggerSync,
                              icon: const Icon(Icons.sync, size: 17),
                              label: Text(
                                SyncEngine.instance.isSyncing ? 'Syncing...' : 'Sync Now',
                                style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 13),
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 14),

          // 2-Column Stitch KPI Cards
          Row(
            children: [
              Expanded(
                child: _KpiCard(
                  label: "Today's Pickups",
                  value: _todayCount.toString().padLeft(2, '0'),
                  subLabel: '${_vendors.length} synced vendors',
                  icon: Icons.local_shipping_outlined,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: _KpiCard(
                  label: 'Total Collected',
                  value: '${_todayLiters.toStringAsFixed(0)} L',
                  subLabel: '≈ ${ucoKgFromLiters(_todayLiters, _density).toStringAsFixed(1)} kg',
                  icon: Icons.water_drop_outlined,
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),

          // Daily Trip & Route Costs Quick Bar
          InkWell(
            onTap: _openDailyTripDialog,
            borderRadius: BorderRadius.circular(20),
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
              decoration: BoxDecoration(
                color: UcoColors.card,
                borderRadius: BorderRadius.circular(20),
                boxShadow: UcoColors.softCardShadow,
              ),
              child: Row(
                children: [
                  const CircleAvatar(
                    radius: 18,
                    backgroundColor: UcoColors.softLimeBg,
                    child: Icon(Icons.route_outlined, color: UcoColors.ink, size: 18),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text("Today's Trip (Distance & Fuel)", style: TextStyle(fontWeight: FontWeight.w800, fontSize: 13)),
                        Text(
                          _todayTrip != null
                              ? '${_todayTrip!.totalDistanceKm.toStringAsFixed(1)} km • Fuel ${_todayTrip!.fuelTripCost.toStringAsFixed(0)}'
                              : 'Tap to log daily distance & fuel spend',
                          style: const TextStyle(fontSize: 11, color: UcoColors.mutedInk),
                        ),
                      ],
                    ),
                  ),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                    decoration: BoxDecoration(
                      color: UcoColors.charcoal,
                      borderRadius: BorderRadius.circular(999),
                    ),
                    child: const Text('Update', style: TextStyle(color: UcoColors.lime, fontSize: 11, fontWeight: FontWeight.w700)),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 20),

          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              const Text('Recent Pickups', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
              GestureDetector(
                onTap: () {
                  setState(() => _tabIndex = 3);
                  _loadServerHistory();
                },
                child: const Text(
                  'View all',
                  style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: UcoColors.limeDeep),
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),

          if (visible.isEmpty)
            Container(
              padding: const EdgeInsets.all(26),
              decoration: BoxDecoration(
                color: UcoColors.card,
                borderRadius: BorderRadius.circular(22),
                boxShadow: UcoColors.softCardShadow,
              ),
              child: Column(
                children: [
                  const Text(
                    'No local pickups captured on this phone yet.',
                    textAlign: TextAlign.center,
                    style: TextStyle(color: UcoColors.mutedInk, fontSize: 13, fontWeight: FontWeight.w600),
                  ),
                  const SizedBox(height: 6),
                  Text(
                    _vendors.isEmpty
                        ? 'Tap Sync Now to download assigned vendors & containers.'
                        : '${_vendors.length} vendor(s) ready — tap "+ New Collection" below.',
                    textAlign: TextAlign.center,
                    style: const TextStyle(color: UcoColors.mutedInk, fontSize: 12),
                  ),
                ],
              ),
            )
          else
            ...visible.take(6).map(_localPickupCard),
        ],
      ),
    );
  }

  Widget _localPickupCard(OfflineCollection c) {
    final synced = c.syncStatus == 'completed';
    final hasFlag = c.gpsMismatchFlag ||
        c.gpsLowAccuracyFlag ||
        c.containerMismatchFlag ||
        c.containerOverloadFlag ||
        c.inactiveContainerFlag ||
        c.inactiveVendorFlag ||
        c.weighbridgeMismatchFlag ||
        c.volumeAboveExpectedFlag;
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      decoration: BoxDecoration(
        color: UcoColors.card,
        borderRadius: BorderRadius.circular(20),
        boxShadow: UcoColors.softCardShadow,
      ),
      child: ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
        leading: CircleAvatar(
          radius: 21,
          backgroundColor: UcoColors.surfaceLow,
          child: Icon(_tierIcon(c.vendorTier), color: UcoColors.ink, size: 20),
        ),
        title: Text(c.vendorName, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
        subtitle: Text(
          'CTN: ${c.containerQrCode}${hasFlag ? ' • Flagged' : ''}',
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: TextStyle(fontSize: 12, color: hasFlag ? UcoColors.amber : UcoColors.mutedInk),
        ),
        trailing: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          crossAxisAlignment: CrossAxisAlignment.end,
          children: [
            Text(
              '${c.volumeLiters.toStringAsFixed(0)} L • ${c.fieldFfaPercent != null ? '${c.fieldFfaPercent}% FFA' : '${ucoKgFromLiters(c.volumeLiters).toStringAsFixed(0)} kg'}',
              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: UcoColors.ink),
            ),
            const SizedBox(height: 4),
            Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                CircleAvatar(radius: 4, backgroundColor: synced ? UcoColors.lime : UcoColors.amber),
                const SizedBox(width: 5),
                Text(
                  synced ? 'Synced' : 'Pending',
                  style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: UcoColors.mutedInk),
                ),
              ],
            ),
          ],
        ),
        onTap: () => Navigator.of(context).push(
          MaterialPageRoute(builder: (_) => CollectionDetailScreen(collection: c)),
        ),
      ),
    );
  }

  Widget _buildVendorsTab() {
    final filtered = _vendors.where((v) {
      final q = _search.trim().toLowerCase();
      if (q.isEmpty) return true;
      return v.name.toLowerCase().contains(q) ||
          v.vendorCode.toLowerCase().contains(q) ||
          (v.areaZone ?? '').toLowerCase().contains(q);
    }).toList()
      ..sort((a, b) {
        final aMine = _collectorId != null && a.assignedCollectorId == _collectorId ? 0 : 1;
        final bMine = _collectorId != null && b.assignedCollectorId == _collectorId ? 0 : 1;
        if (aMine != bMine) return aMine.compareTo(bMine);
        return a.name.toLowerCase().compareTo(b.name.toLowerCase());
      });

    return RefreshIndicator(
      onRefresh: _triggerSync,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(18, 14, 18, 165),
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              const Text('Assigned Route Vendors', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
              Text('${filtered.length} Active', style: const TextStyle(fontSize: 12, color: UcoColors.mutedInk, fontWeight: FontWeight.w600)),
            ],
          ),
          const SizedBox(height: 12),
          Container(
            decoration: BoxDecoration(
              color: UcoColors.card,
              borderRadius: BorderRadius.circular(999),
              boxShadow: UcoColors.softCardShadow,
            ),
            child: TextField(
              onChanged: (v) => setState(() => _search = v),
              decoration: InputDecoration(
                filled: true,
                fillColor: UcoColors.card,
                hintText: 'Search route vendor name or code...',
                prefixIcon: const Icon(Icons.search, color: UcoColors.mutedInk),
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(999), borderSide: BorderSide.none),
              ),
            ),
          ),
          const SizedBox(height: 14),
          if (filtered.isEmpty)
            Container(
              padding: const EdgeInsets.all(28),
              decoration: BoxDecoration(color: UcoColors.card, borderRadius: BorderRadius.circular(22), boxShadow: UcoColors.softCardShadow),
              child: const Text(
                'No assigned route vendors found. Pull down to refresh from server.',
                textAlign: TextAlign.center,
                style: TextStyle(color: UcoColors.mutedInk, fontSize: 13),
              ),
            )
          else
            ...filtered.map((v) {
              final isMyRoute = _assignedArea != null && v.areaZone == _assignedArea;
              return Container(
                margin: const EdgeInsets.only(bottom: 12),
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  color: UcoColors.card,
                  borderRadius: BorderRadius.circular(22),
                  boxShadow: UcoColors.softCardShadow,
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        CircleAvatar(
                          radius: 20,
                          backgroundColor: UcoColors.lime,
                          child: Icon(_tierIcon(v.tier), color: UcoColors.ink, size: 20),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(v.name, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 14)),
                              Text(
                                '${v.vendorCode} • ${v.areaZone ?? v.address ?? 'Assigned Route'}',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(fontSize: 12, color: UcoColors.mutedInk),
                              ),
                            ],
                          ),
                        ),
                        FilledButton(
                          style: FilledButton.styleFrom(
                            backgroundColor: UcoColors.charcoal,
                            foregroundColor: UcoColors.lime,
                            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                            shape: const StadiumBorder(),
                          ),
                          onPressed: () => _startNewCollection(vendor: v),
                          child: const Text('Collect', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    Wrap(
                      spacing: 6,
                      runSpacing: 6,
                      children: [
                        if (_collectorId != null && v.assignedCollectorId == _collectorId)
                          _miniBadge('Assigned to You', UcoColors.lime),
                        if (isMyRoute) _miniBadge('My Route', UcoColors.softLimeBg),
                        _miniBadge(v.tier.toUpperCase(), UcoColors.surfaceLow),
                        _miniBadge(
                          'MOU: ${v.mouStatus.replaceAll('_', ' ')}',
                          v.mouStatus == 'mou_active' ? UcoColors.softLimeBg : const Color(0xFFFEF3C7),
                        ),
                        _miniBadge(
                          'ISCC: ${v.isccDeclarationStatus}',
                          v.isccDeclarationStatus == 'active' ? UcoColors.softLimeBg : UcoColors.surfaceLow,
                        ),
                        if (v.expectedMonthlyVolume != null)
                          _miniBadge('Target: ${v.expectedMonthlyVolume!.toStringAsFixed(0)} ${v.expectedVolumeUnit}', UcoColors.surfaceLow),
                        if (v.produces10PlusTonnesMonthly)
                          _miniBadge('10+ t/mo', UcoColors.softLimeBg),
                        if (v.hasAnimalOrigin)
                          _miniBadge('Animal Origin', const Color(0xFFFFDAD6)),
                      ],
                    ),
                  ],
                ),
              );
            }),
        ],
      ),
    );
  }

  Widget _buildQueueTab(bool isOnline) {
    final pendingAll = _collections.where((c) => c.syncStatus != 'completed').toList();
    final filtered = pendingAll.where((e) {
      if (_queueFilter == 'failed') return e.syncStatus == 'failed';
      if (_queueFilter == 'pending') return e.syncStatus != 'failed';
      return true;
    }).toList();

    return RefreshIndicator(
      onRefresh: _triggerSync,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(18, 14, 18, 110),
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              const Text('Offline Sync Queue', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                decoration: BoxDecoration(color: UcoColors.charcoal, borderRadius: BorderRadius.circular(999)),
                child: Text(
                  isOnline ? 'Online' : 'Offline',
                  style: TextStyle(color: isOnline ? UcoColors.lime : UcoColors.amber, fontSize: 11, fontWeight: FontWeight.w700),
                ),
              ),
            ],
          ),
          const SizedBox(height: 14),
          Container(
            padding: const EdgeInsets.all(20),
            decoration: BoxDecoration(
              gradient: UcoColors.heroGradient,
              borderRadius: BorderRadius.circular(24),
              boxShadow: UcoColors.softCardShadow,
            ),
            child: Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('${pendingAll.length} Events Queued', style: const TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.w800)),
                      const SizedBox(height: 4),
                      Text('$_pendingPhotos Photos Pending Upload', style: const TextStyle(color: Color(0xFFA3A6A0), fontSize: 12)),
                    ],
                  ),
                ),
                ElevatedButton.icon(
                  style: ElevatedButton.styleFrom(
                    backgroundColor: UcoColors.lime,
                    foregroundColor: UcoColors.ink,
                    shape: const StadiumBorder(),
                  ),
                  onPressed: SyncEngine.instance.isSyncing ? null : _triggerSync,
                  icon: const Icon(Icons.sync, size: 18),
                  label: Text(SyncEngine.instance.isSyncing ? 'Syncing...' : 'Retry All', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 12)),
                ),
              ],
            ),
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              _areaFilterPill('All (${pendingAll.length})', _queueFilter == 'all', () => setState(() => _queueFilter = 'all')),
              _areaFilterPill('Pending', _queueFilter == 'pending', () => setState(() => _queueFilter = 'pending')),
              _areaFilterPill('Failed', _queueFilter == 'failed', () => setState(() => _queueFilter = 'failed')),
            ],
          ),
          const SizedBox(height: 12),
          if (filtered.isEmpty)
            Container(
              padding: const EdgeInsets.all(28),
              decoration: BoxDecoration(color: UcoColors.card, borderRadius: BorderRadius.circular(22), boxShadow: UcoColors.softCardShadow),
              child: const Text(
                'Queue is empty — all captured pickups are synced.',
                textAlign: TextAlign.center,
                style: TextStyle(color: UcoColors.mutedInk, fontSize: 13),
              ),
            )
          else
            ...filtered.map((item) {
              final eventSynced = item.syncStatus == 'event_synced';
              final uploadedCount = item.photos.where((p) => p.uploadStatus == 'uploaded').length;
              return Container(
                margin: const EdgeInsets.only(bottom: 12),
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  color: UcoColors.card,
                  borderRadius: BorderRadius.circular(22),
                  boxShadow: UcoColors.softCardShadow,
                ),
                child: InkWell(
                  onTap: () => Navigator.of(context).push(
                    MaterialPageRoute(builder: (_) => CollectionDetailScreen(collection: item)),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Expanded(child: Text(item.vendorName, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 14))),
                          Text('${item.volumeLiters.toStringAsFixed(1)} L', style: const TextStyle(fontWeight: FontWeight.w800)),
                        ],
                      ),
                      const SizedBox(height: 4),
                      Text('CTN: ${item.containerQrCode} • ${item.collectedAt}', style: const TextStyle(fontSize: 11, color: UcoColors.mutedInk)),
                      const SizedBox(height: 10),
                      Wrap(
                        spacing: 8,
                        children: [
                          _miniBadge(eventSynced ? 'Event Synced ✓' : 'Event Pending', eventSynced ? UcoColors.lime : UcoColors.surfaceLow),
                          _miniBadge(
                            'Photos $uploadedCount/${item.photos.length}',
                            uploadedCount == item.photos.length ? UcoColors.lime : const Color(0xFFFEF3C7),
                          ),
                        ],
                      ),
                      if (item.syncError != null) ...[
                        const SizedBox(height: 8),
                        Text(item.syncError!, style: const TextStyle(fontSize: 11, color: UcoColors.danger)),
                        if (item.syncStatus == 'failed' && item.serverEventId == null)
                          Align(
                            alignment: Alignment.centerRight,
                            child: TextButton.icon(
                              style: TextButton.styleFrom(
                                foregroundColor: UcoColors.danger,
                                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 2),
                                tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                              ),
                              onPressed: () async {
                                final ok = await showDialog<bool>(
                                  context: context,
                                  builder: (dCtx) => AlertDialog(
                                    title: const Text('Discard Rejected Draft?'),
                                    content: Text(
                                      'Server rejected this unsynced pickup for ${item.vendorName}. Remove it from the offline retry queue?',
                                    ),
                                    actions: [
                                      TextButton(onPressed: () => Navigator.pop(dCtx, false), child: const Text('Keep')),
                                      FilledButton(
                                        style: FilledButton.styleFrom(backgroundColor: UcoColors.danger),
                                        onPressed: () => Navigator.pop(dCtx, true),
                                        child: const Text('Discard'),
                                      ),
                                    ],
                                  ),
                                );
                                if (ok == true) {
                                  await LocalDatabase.instance.discardFailedUnsyncedDraft(item.clientEventUuid);
                                  await _loadData();
                                }
                              },
                              icon: const Icon(Icons.delete_outline, size: 15),
                              label: const Text('Discard Rejected Draft', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700)),
                            ),
                          ),
                      ],
                    ],
                  ),
                ),
              );
            }),
        ],
      ),
    );
  }

  Widget _buildHistoryTab() {
    final localUuids = _collections.map((e) => e.clientEventUuid).toSet();
    final remoteOnly = _serverHistory.where((s) => !localUuids.contains(s.clientEventUuid)).toList();

    return RefreshIndicator(
      onRefresh: () async {
        await _loadData();
        await _loadServerHistory();
      },
      child: ListView(
        padding: const EdgeInsets.fromLTRB(18, 14, 18, 110),
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              const Text('Collection History', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
              if (_loadingServerHistory)
                const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
              else
                IconButton(
                  icon: const Icon(Icons.refresh),
                  onPressed: _loadServerHistory,
                ),
            ],
          ),
          const SizedBox(height: 8),
          if (_collections.isEmpty && remoteOnly.isEmpty)
            Container(
              padding: const EdgeInsets.all(28),
              decoration: BoxDecoration(color: UcoColors.card, borderRadius: BorderRadius.circular(22), boxShadow: UcoColors.softCardShadow),
              child: const Text(
                'No pickups recorded yet. Pull down to sync history from server.',
                textAlign: TextAlign.center,
                style: TextStyle(color: UcoColors.mutedInk, fontSize: 13),
              ),
            )
          else ...[
            ..._collections.map(_localPickupCard),
            ...remoteOnly.map((s) {
              final hasFlag = s.gpsMismatchFlag ||
                  s.gpsLowAccuracyFlag ||
                  s.containerMismatchFlag ||
                  s.containerOverloadFlag ||
                  s.inactiveContainerFlag ||
                  s.inactiveVendorFlag ||
                  s.weighbridgeMismatchFlag ||
                  s.volumeAboveExpectedFlag;
              return Container(
                margin: const EdgeInsets.only(bottom: 10),
                decoration: BoxDecoration(
                  color: UcoColors.card,
                  borderRadius: BorderRadius.circular(20),
                  boxShadow: UcoColors.softCardShadow,
                ),
                child: ListTile(
                  onTap: () => Navigator.of(context).push(
                    MaterialPageRoute(
                      builder: (_) => CollectionDetailScreen(collection: s.toReadOnlyCollection()),
                    ),
                  ),
                  contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
                  leading: CircleAvatar(
                    radius: 21,
                    backgroundColor: UcoColors.surfaceLow,
                    child: Icon(_tierIcon(s.vendorTier), color: UcoColors.ink, size: 20),
                  ),
                  title: Text(s.vendorName, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
                  subtitle: Text(
                    'CTN: ${s.containerQrCode} • ${s.photosCount} photo(s)${hasFlag ? ' • Flagged' : ''}',
                    style: TextStyle(fontSize: 12, color: hasFlag ? UcoColors.amber : UcoColors.mutedInk),
                  ),
                  trailing: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      Text(
                        '${s.volumeLiters.toStringAsFixed(0)} L • ${s.volumeKg.toStringAsFixed(0)} kg',
                        style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w800),
                      ),
                      const SizedBox(height: 4),
                      const Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          CircleAvatar(radius: 4, backgroundColor: UcoColors.lime),
                          SizedBox(width: 5),
                          Text('Server', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: UcoColors.mutedInk)),
                        ],
                      ),
                    ],
                  ),
                ),
              );
            }),
          ],
        ],
      ),
    );
  }

  Widget _areaFilterPill(String label, bool active, VoidCallback onTap) {
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: ChoiceChip(
        label: Text(label),
        selected: active,
        selectedColor: UcoColors.charcoal,
        backgroundColor: UcoColors.card,
        labelStyle: TextStyle(
          color: active ? UcoColors.lime : UcoColors.ink,
          fontWeight: FontWeight.w700,
          fontSize: 12,
        ),
        shape: const StadiumBorder(),
        side: const BorderSide(color: UcoColors.border),
        onSelected: (_) => onTap(),
      ),
    );
  }

  Widget _miniBadge(String text, Color bg) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(999)),
      child: Text(text, style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w700, color: UcoColors.ink)),
    );
  }
}

class _HeroRoutePainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    final gridPaint = Paint()
      ..color = Colors.white.withValues(alpha: 0.05)
      ..strokeWidth = 1;

    for (double y = size.height * 0.25; y < size.height; y += size.height * 0.28) {
      canvas.drawLine(Offset(0, y), Offset(size.width, y), gridPaint);
    }
    for (double x = size.width * 0.18; x < size.width; x += size.width * 0.22) {
      canvas.drawLine(Offset(x, 0), Offset(x, size.height), gridPaint);
    }

    final routePath = Path()
      ..moveTo(size.width * 0.46, size.height * 0.80)
      ..cubicTo(
        size.width * 0.60,
        size.height * 0.74,
        size.width * 0.64,
        size.height * 0.48,
        size.width * 0.76,
        size.height * 0.44,
      )
      ..cubicTo(
        size.width * 0.85,
        size.height * 0.40,
        size.width * 0.88,
        size.height * 0.22,
        size.width * 0.92,
        size.height * 0.18,
      );

    final glowPaint = Paint()
      ..color = UcoColors.lime.withValues(alpha: 0.22)
      ..style = PaintingStyle.stroke
      ..strokeWidth = 7
      ..strokeCap = StrokeCap.round;
    canvas.drawPath(routePath, glowPaint);

    final linePaint = Paint()
      ..color = UcoColors.lime.withValues(alpha: 0.85)
      ..style = PaintingStyle.stroke
      ..strokeWidth = 2.4
      ..strokeCap = StrokeCap.round;
    canvas.drawPath(routePath, linePaint);

    final startDot = Offset(size.width * 0.46, size.height * 0.80);
    final endDot = Offset(size.width * 0.92, size.height * 0.18);

    canvas.drawCircle(startDot, 4, Paint()..color = UcoColors.lime.withValues(alpha: 0.55));
    canvas.drawCircle(endDot, 11, Paint()..color = UcoColors.lime.withValues(alpha: 0.18));
    canvas.drawCircle(endDot, 5, Paint()..color = UcoColors.lime);
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

class _KpiCard extends StatelessWidget {
  final String label;
  final String value;
  final String subLabel;
  final IconData icon;

  const _KpiCard({
    required this.label,
    required this.value,
    required this.subLabel,
    required this.icon,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: UcoColors.card,
        borderRadius: BorderRadius.circular(22),
        boxShadow: UcoColors.softCardShadow,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(label, style: const TextStyle(fontSize: 12, color: UcoColors.mutedInk, fontWeight: FontWeight.w600)),
              const CircleAvatar(radius: 4, backgroundColor: UcoColors.lime),
            ],
          ),
          const SizedBox(height: 12),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(value, style: const TextStyle(fontSize: 25, fontWeight: FontWeight.w800, height: 1.05)),
                  const SizedBox(height: 3),
                  Text(subLabel, style: const TextStyle(fontSize: 10, color: UcoColors.mutedInk, fontWeight: FontWeight.w600)),
                ],
              ),
              CircleAvatar(
                radius: 18,
                backgroundColor: UcoColors.lime,
                child: Icon(icon, size: 18, color: UcoColors.ink),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _DailyTripDialog extends StatefulWidget {
  final String todayDate;
  final double initialDistanceKm;
  final double initialFuelCost;

  const _DailyTripDialog({
    required this.todayDate,
    required this.initialDistanceKm,
    required this.initialFuelCost,
  });

  @override
  State<_DailyTripDialog> createState() => _DailyTripDialogState();
}

class _DailyTripDialogState extends State<_DailyTripDialog> {
  late final TextEditingController _distCtrl;
  late final TextEditingController _fuelCtrl;

  @override
  void initState() {
    super.initState();
    _distCtrl = TextEditingController(
      text: widget.initialDistanceKm > 0 ? widget.initialDistanceKm.toStringAsFixed(1) : '',
    );
    _fuelCtrl = TextEditingController(
      text: widget.initialFuelCost > 0 ? widget.initialFuelCost.toStringAsFixed(2) : '',
    );
  }

  @override
  void dispose() {
    _distCtrl.dispose();
    _fuelCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text("Today's Trip (${widget.todayDate})"),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          TextField(
            controller: _distCtrl,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            decoration: const InputDecoration(labelText: 'Total Distance Today (km)'),
          ),
          const SizedBox(height: 10),
          TextField(
            controller: _fuelCtrl,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            decoration: const InputDecoration(labelText: 'Total Fuel Cost Today'),
          ),
        ],
      ),
      actions: [
        TextButton(
          onPressed: () {
            FocusManager.instance.primaryFocus?.unfocus();
            Navigator.of(context).pop();
          },
          child: const Text('Cancel'),
        ),
        FilledButton(
          style: FilledButton.styleFrom(backgroundColor: UcoColors.lime, foregroundColor: UcoColors.ink),
          onPressed: () {
            FocusManager.instance.primaryFocus?.unfocus();
            Navigator.of(context).pop((
              distanceKm: parseLocalizedDouble(_distCtrl.text) ?? 0,
              fuelCost: parseLocalizedDouble(_fuelCtrl.text) ?? 0,
            ));
          },
          child: const Text('Save Trip', style: TextStyle(fontWeight: FontWeight.w800)),
        ),
      ],
    );
  }
}
