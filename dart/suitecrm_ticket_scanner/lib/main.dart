import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:http/http.dart' as http;
import 'package:mobile_scanner/mobile_scanner.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'ticket_token.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const TicketScannerApp());
}

class TicketScannerApp extends StatelessWidget {
  const TicketScannerApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'SuiteCRM Ticket Scanner',
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(
          seedColor: const Color(0xFF1E3A8A),
          brightness: Brightness.light,
        ),
        useMaterial3: true,
      ),
      home: const ScannerScreen(),
    );
  }
}

/// Data model representing the response from `crmevent_scan_ticket`
class ScanResult {
  final bool valid;
  final bool alreadyScanned;
  final String barcode;
  final String? message;
  final Map<String, dynamic> rawData;

  ScanResult({
    required this.valid,
    required this.alreadyScanned,
    required this.barcode,
    this.message,
    required this.rawData,
  });

  factory ScanResult.fromJson(String barcode, Map<String, dynamic> json) {
    return ScanResult(
      valid: json['valid'] == true,
      alreadyScanned: json['already_scanned'] == true,
      barcode: barcode,
      message: json['message']?.toString() ?? json['error']?.toString(),
      rawData: json,
    );
  }
}

/// API Client for SuiteCRM CRMEvent endpoint
class SuiteCrmApiService {
  static Future<ScanResult> verifyAndScanTicket({
    required String baseUrl,
    required String apiKey,
    required String barcode,
  }) async {
    // Normalize base URL and append the entryPoint query parameter
    final cleanBase = baseUrl.trim().replaceAll(RegExp(r'/+$'), '');
    final uri =
        Uri.parse('$cleanBase/index.php?entryPoint=crmevent_scan_ticket');

    final response = await http
        .post(
          uri,
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CRMEvent-API-Key': apiKey.trim(),
          },
          body: jsonEncode({'barcode': barcode.trim()}),
        )
        .timeout(const Duration(seconds: 12));

    Map<String, dynamic> bodyJson = {};
    try {
      final decoded = jsonDecode(response.body);
      if (decoded is Map<String, dynamic>) {
        bodyJson = decoded;
      }
    } catch (_) {
      // Non-JSON response (e.g. HTML error page or PHP notice)
      throw Exception(
        'Unexpected server response (HTTP ${response.statusCode}). Verify SuiteCRM URL and Quick Repair.',
      );
    }

    if (response.statusCode >= 200 && response.statusCode < 300) {
      return ScanResult.fromJson(barcode, bodyJson);
    } else if (response.statusCode == 401 || response.statusCode == 403) {
      throw Exception('Unauthorized: Check your X-CRMEvent-API-Key.');
    } else {
      final errMsg = bodyJson['message'] ??
          bodyJson['error'] ??
          'Server returned HTTP ${response.statusCode}';
      return ScanResult(
        valid: false,
        alreadyScanned: bodyJson['already_scanned'] == true,
        barcode: barcode,
        message: errMsg.toString(),
        rawData: bodyJson,
      );
    }
  }
}

class ScannerScreen extends StatefulWidget {
  const ScannerScreen({super.key});

  @override
  State<ScannerScreen> createState() => _ScannerScreenState();
}

class _ScannerScreenState extends State<ScannerScreen> {
  final MobileScannerController _cameraController = MobileScannerController(
    detectionSpeed: DetectionSpeed.normal,
    facing: CameraFacing.back,
  );

  String _baseUrl = '';
  String _apiKey = '';
  String _pkiPublicKey = '';
  String _pkiKeyId = '';
  bool _isProcessing = false;
  bool _torchEnabled = false;
  final List<ScanResult> _recentScans = [];

  @override
  void initState() {
    super.initState();
    _loadConfig();
  }

  @override
  void dispose() {
    _cameraController.dispose();
    super.dispose();
  }

  Future<void> _loadConfig() async {
    final prefs = await SharedPreferences.getInstance();
    setState(() {
      _baseUrl = prefs.getString('suitecrm_url') ?? '';
      _apiKey = prefs.getString('suitecrm_api_key') ?? '';
      _pkiPublicKey = prefs.getString('pki_public_key') ?? '';
      _pkiKeyId = prefs.getString('pki_key_id') ?? '';
    });
  }

  bool get _isConfigured => _baseUrl.isNotEmpty && _apiKey.isNotEmpty;

  Future<void> _handleBarcode(String rawCode) async {
    final barcode = rawCode.trim();
    if (barcode.isEmpty || _isProcessing) return;

    if (!_isConfigured) {
      _showSnack('Configure your SuiteCRM URL and API Key first.');
      _openSettings();
      return;
    }

    // Offline Ed25519 verification for signed EVT2 tokens. Unsigned legacy
    // EV- codes and missing keys fall through to server-side verification.
    final token = TicketToken.parse(barcode);
    if (token != null) {
      if (_pkiPublicKey.isEmpty) {
        _showSnack('Signing key not loaded — tap the key icon in Settings to fetch it.');
      } else {
        final signatureOk = await token.verify(_pkiPublicKey);
        if (!signatureOk) {
          if (!mounted) return;
          await _showErrorDialog(barcode, 'Ticket signature is invalid — this QR code was not issued by your SuiteCRM server.');
          if (mounted) {
            setState(() => _isProcessing = false);
            await _cameraController.start();
          }
          return;
        }
      }
    }

    setState(() => _isProcessing = true);
    await _cameraController.stop();
    HapticFeedback.mediumImpact();

    try {
      final result = await SuiteCrmApiService.verifyAndScanTicket(
        baseUrl: _baseUrl,
        apiKey: _apiKey,
        barcode: barcode,
      );

      if (!mounted) return;
      setState(() {
        _recentScans.insert(0, result);
        if (_recentScans.length > 20) _recentScans.removeLast();
      });

      await _showResultDialog(result);
    } catch (e) {
      if (!mounted) return;
      await _showErrorDialog(
          barcode, e.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) {
        setState(() => _isProcessing = false);
        await _cameraController.start();
      }
    }
  }

  Future<void> _showResultDialog(ScanResult result) async {
    final Color statusColor;
    final IconData statusIcon;
    final String statusTitle;

    if (result.valid && !result.alreadyScanned) {
      statusColor = Colors.green.shade700;
      statusIcon = Icons.check_circle_rounded;
      statusTitle = 'VALID TICKET — CHECKED IN';
      HapticFeedback.heavyImpact();
    } else if (result.alreadyScanned) {
      statusColor = Colors.orange.shade800;
      statusIcon = Icons.warning_amber_rounded;
      statusTitle = 'ALREADY SCANNED';
      HapticFeedback.vibrate();
    } else {
      statusColor = Colors.red.shade700;
      statusIcon = Icons.cancel_rounded;
      statusTitle = 'INVALID TICKET';
      HapticFeedback.vibrate();
    }

    // Extract common registration/ticket fields returned by SuiteCRM
    final registration = result.rawData['registration'];
    final ticket = result.rawData['ticket'];

    await showModalBottomSheet(
      context: context,
      isDismissible: false,
      enableDrag: false,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (ctx) {
        return Padding(
          padding: const EdgeInsets.fromLTRB(24, 24, 24, 32),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(statusIcon, color: statusColor, size: 68),
              const SizedBox(height: 12),
              Text(
                statusTitle,
                textAlign: TextAlign.center,
                style: TextStyle(
                  fontSize: 20,
                  fontWeight: FontWeight.bold,
                  color: statusColor,
                ),
              ),
              const SizedBox(height: 8),
              _signatureBadge(result.rawData['signature']?.toString()),
              const SizedBox(height: 8),
              Container(
                padding:
                    const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                decoration: BoxDecoration(
                  color: Colors.grey.shade100,
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Text(
                  result.barcode,
                  style: const TextStyle(
                    fontFamily: 'monospace',
                    fontSize: 15,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
              if (result.message != null && result.message!.isNotEmpty) ...[
                const SizedBox(height: 12),
                Text(
                  result.message!,
                  textAlign: TextAlign.center,
                  style: const TextStyle(fontSize: 15),
                ),
              ],
              const SizedBox(height: 16),
              if (registration is Map || ticket is Map)
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: statusColor.withValues(alpha: 0.06),
                    borderRadius: BorderRadius.circular(12),
                    border:
                        Border.all(color: statusColor.withValues(alpha: 0.25)),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      if (registration is Map) ...[
                        if (registration['name'] != null)
                          _detailRow(
                              'Registration', registration['name'].toString()),
                        if (registration['status'] != null)
                          _detailRow(
                              'Reg Status', registration['status'].toString()),
                        if (registration['checked_in_at'] != null)
                          _detailRow('Checked In At',
                              registration['checked_in_at'].toString()),
                      ],
                      if (ticket is Map) ...[
                        if (ticket['name'] != null)
                          _detailRow('Ticket', ticket['name'].toString()),
                        if (ticket['attendee_name'] != null)
                          _detailRow(
                              'Attendee', ticket['attendee_name'].toString()),
                        if (ticket['scanned_at'] != null)
                          _detailRow(
                              'First Scanned', ticket['scanned_at'].toString()),
                      ],
                    ],
                  ),
                ),
              const SizedBox(height: 24),
              SizedBox(
                width: double.infinity,
                height: 50,
                child: FilledButton(
                  style: FilledButton.styleFrom(backgroundColor: statusColor),
                  onPressed: () => Navigator.of(ctx).pop(),
                  child: const Text(
                    'Scan Next Ticket',
                    style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600),
                  ),
                ),
              ),
            ],
          ),
        );
      },
    );
  }

  Widget _signatureBadge(String? signature) {
    final IconData icon;
    final Color color;
    final String label;
    switch (signature) {
      case 'valid':
        icon = Icons.verified_user;
        color = Colors.green.shade700;
        label = 'Signature verified (Ed25519)';
        break;
      case 'unsigned':
        icon = Icons.warning_amber;
        color = Colors.orange.shade800;
        label = 'Unsigned legacy ticket';
        break;
      default:
        icon = Icons.gpp_bad;
        color = Colors.red.shade700;
        label = 'Signature unverified';
    }
    return Row(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        Icon(icon, color: color, size: 18),
        const SizedBox(width: 6),
        Text(label, style: TextStyle(color: color, fontSize: 13)),
      ],
    );
  }

  Widget _detailRow(String label, String value) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 3),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 115,
            child: Text(
              '$label:',
              style: TextStyle(
                fontWeight: FontWeight.w600,
                color: Colors.grey.shade700,
                fontSize: 13,
              ),
            ),
          ),
          Expanded(
            child: Text(
              value,
              style: const TextStyle(fontWeight: FontWeight.w500, fontSize: 13),
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _showErrorDialog(String barcode, String errorMessage) async {
    await showDialog(
      context: context,
      barrierDismissible: false,
      builder: (ctx) => AlertDialog(
        title: const Row(
          children: [
            Icon(Icons.cloud_off, color: Colors.red),
            SizedBox(width: 8),
            Text('Connection Error'),
          ],
        ),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('Barcode: $barcode',
                style: const TextStyle(fontWeight: FontWeight.bold)),
            const SizedBox(height: 8),
            Text(errorMessage),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(ctx).pop(),
            child: const Text('Resume Scanner'),
          ),
        ],
      ),
    );
  }

  Future<void> _promptManualEntry() async {
    final controller = TextEditingController();
    await _cameraController.stop();

    if (!mounted) return;
    final enteredCode = await showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Manual Barcode Entry'),
        content: TextField(
          controller: controller,
          autofocus: true,
          textCapitalization: TextCapitalization.characters,
          decoration: const InputDecoration(
            labelText: 'Ticket Barcode',
            hintText: 'EV-0123456789ABCDEF01',
            border: OutlineInputBorder(),
          ),
          onSubmitted: (val) => Navigator.of(ctx).pop(val),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(ctx).pop(),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(ctx).pop(controller.text),
            child: const Text('Verify'),
          ),
        ],
      ),
    );

    if (enteredCode != null && enteredCode.trim().isNotEmpty) {
      await _handleBarcode(enteredCode);
    } else if (mounted) {
      await _cameraController.start();
    }
  }

  Future<void> _openSettings() async {
    await _cameraController.stop();
    if (!mounted) return;

    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => SettingsScreen(
          initialUrl: _baseUrl,
          initialApiKey: _apiKey,
          initialPkiKeyId: _pkiKeyId,
          initialPkiPublicKey: _pkiPublicKey,
        ),
      ),
    );

    await _loadConfig();
    if (mounted) {
      await _cameraController.start();
    }
  }

  void _showSnack(String msg) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Event Check-In'),
        actions: [
          IconButton(
            tooltip: 'Toggle Flashlight',
            icon: Icon(_torchEnabled ? Icons.flash_on : Icons.flash_off),
            onPressed: () async {
              await _cameraController.toggleTorch();
              setState(() => _torchEnabled = !_torchEnabled);
            },
          ),
          IconButton(
            tooltip: 'Manual Barcode Entry',
            icon: const Icon(Icons.keyboard),
            onPressed: _promptManualEntry,
          ),
          IconButton(
            tooltip: 'API Settings',
            icon: Icon(
              Icons.settings,
              color: _isConfigured ? null : Colors.red,
            ),
            onPressed: _openSettings,
          ),
        ],
      ),
      body: Column(
        children: [
          if (!_isConfigured)
            MaterialBanner(
              backgroundColor: Colors.amber.shade100,
              content: const Text(
                'SuiteCRM URL and API Key are required before scanning.',
                style: TextStyle(fontWeight: FontWeight.w500),
              ),
              actions: [
                TextButton(
                  onPressed: _openSettings,
                  child: const Text('CONFIGURE'),
                ),
              ],
            ),
          Expanded(
            flex: 3,
            child: Stack(
              alignment: Alignment.center,
              children: [
                MobileScanner(
                  controller: _cameraController,
                  errorBuilder: (context, error, child) {
                    return Center(
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Text(
                          'Camera Error (${error.errorCode.name}): ${error.errorDetails?.message ?? "Unknown"}',
                          style:
                              const TextStyle(color: Colors.red, fontSize: 14),
                          textAlign: TextAlign.center,
                        ),
                      ),
                    );
                  },
                  onDetect: (capture) {
                    final barcodes = capture.barcodes;
                    if (barcodes.isNotEmpty &&
                        barcodes.first.rawValue != null) {
                      _handleBarcode(barcodes.first.rawValue!);
                    }
                  },
                ),
                // Viewfinder framing guide
                Container(
                  width: 250,
                  height: 250,
                  decoration: BoxDecoration(
                    border: Border.all(
                        color: Colors.white.withValues(alpha: 0.85), width: 3),
                    borderRadius: BorderRadius.circular(16),
                  ),
                ),
                if (_isProcessing)
                  Container(
                    color: Colors.black54,
                    child: const Center(
                      child: CircularProgressIndicator(color: Colors.white),
                    ),
                  ),
              ],
            ),
          ),
          // Recent Scans History Strip
          Expanded(
            flex: 2,
            child: Container(
              color: Colors.grey.shade50,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 12, 16, 6),
                    child: Text(
                      'Recent Scans (${_recentScans.length})',
                      style: TextStyle(
                        fontWeight: FontWeight.bold,
                        color: Colors.grey.shade700,
                      ),
                    ),
                  ),
                  Expanded(
                    child: _recentScans.isEmpty
                        ? Center(
                            child: Text(
                              'Point camera at a ticket QR code',
                              style: TextStyle(color: Colors.grey.shade500),
                            ),
                          )
                        : ListView.separated(
                            itemCount: _recentScans.length,
                            separatorBuilder: (_, __) =>
                                const Divider(height: 1),
                            itemBuilder: (context, index) {
                              final item = _recentScans[index];
                              final IconData icon;
                              final Color color;
                              final String subtitle;

                              if (item.valid && !item.alreadyScanned) {
                                icon = Icons.check_circle;
                                color = Colors.green;
                                subtitle = 'Checked in';
                              } else if (item.alreadyScanned) {
                                icon = Icons.warning_amber;
                                color = Colors.orange;
                                subtitle = 'Already scanned';
                              } else {
                                icon = Icons.error;
                                color = Colors.red;
                                subtitle = item.message ?? 'Invalid';
                              }

                              return ListTile(
                                dense: true,
                                leading: Icon(icon, color: color),
                                title: Text(
                                  item.barcode,
                                  style:
                                      const TextStyle(fontFamily: 'monospace'),
                                ),
                                subtitle: Text(subtitle),
                                onTap: () => _showResultDialog(item),
                              );
                            },
                          ),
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

class SettingsScreen extends StatefulWidget {
  final String initialUrl;
  final String initialApiKey;
  final String initialPkiKeyId;
  final String initialPkiPublicKey;

  const SettingsScreen({
    super.key,
    required this.initialUrl,
    required this.initialApiKey,
    required this.initialPkiKeyId,
    required this.initialPkiPublicKey,
  });

  @override
  State<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends State<SettingsScreen> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _urlController;
  late final TextEditingController _apiKeyController;
  late String _pkiKeyId;
  late String _pkiPublicKey;
  bool _obscureKey = true;
  bool _fetchingKey = false;

  @override
  void initState() {
    super.initState();
    _urlController = TextEditingController(text: widget.initialUrl);
    _apiKeyController = TextEditingController(text: widget.initialApiKey);
    _pkiKeyId = widget.initialPkiKeyId;
    _pkiPublicKey = widget.initialPkiPublicKey;
  }

  @override
  void dispose() {
    _urlController.dispose();
    _apiKeyController.dispose();
    super.dispose();
  }

  Future<void> _fetchPkiKey() async {
    final url = _urlController.text.trim();
    if (url.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Enter the SuiteCRM URL first.')));
      return;
    }
    setState(() => _fetchingKey = true);
    try {
      final result = await TicketToken.fetchPublicKey(url);
      if (result == null) {
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
              content: Text('Could not fetch the signing key. Check the URL.')));
        }
        return;
      }
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString('pki_key_id', result.keyId);
      await prefs.setString('pki_public_key', result.publicKey);
      if (mounted) {
        setState(() {
          _pkiKeyId = result.keyId;
          _pkiPublicKey = result.publicKey;
        });
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(
            content: Text('Signing key loaded (${result.keyId}).')));
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(content: Text('Key fetch failed: $e')));
      }
    } finally {
      if (mounted) setState(() => _fetchingKey = false);
    }
  }

  Future<void> _saveSettings() async {
    if (!_formKey.currentState!.validate()) return;

    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('suitecrm_url', _urlController.text.trim());
    await prefs.setString('suitecrm_api_key', _apiKeyController.text.trim());
    await prefs.setString('pki_key_id', _pkiKeyId);
    await prefs.setString('pki_public_key', _pkiPublicKey);

    if (!mounted) return;
    Navigator.of(context).pop();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('SuiteCRM Connection')),
      body: Padding(
        padding: const EdgeInsets.all(20),
        child: Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              TextFormField(
                controller: _urlController,
                keyboardType: TextInputType.url,
                decoration: const InputDecoration(
                  labelText: 'SuiteCRM Base URL',
                  hintText: 'https://crm.yourdomain.com',
                  helperText: 'Must use HTTPS. Do not include index.php.',
                  border: OutlineInputBorder(),
                ),
                validator: (val) {
                  if (val == null || val.trim().isEmpty) {
                    return 'Enter your SuiteCRM URL';
                  }
                  final uri = Uri.tryParse(val.trim());
                  if (uri == null || !uri.hasScheme || uri.scheme != 'https') {
                    return 'Enter a valid HTTPS URL (e.g., https://crm.example.com)';
                  }
                  return null;
                },
              ),
              const SizedBox(height: 16),
              TextFormField(
                controller: _apiKeyController,
                obscureText: _obscureKey,
                decoration: InputDecoration(
                  labelText: 'X-CRMEvent-API-Key',
                  helperText:
                      'Matches crmevent_checkin_api_key in config_override.php',
                  border: const OutlineInputBorder(),
                  suffixIcon: IconButton(
                    icon: Icon(
                        _obscureKey ? Icons.visibility : Icons.visibility_off),
                    onPressed: () => setState(() => _obscureKey = !_obscureKey),
                  ),
                ),
                validator: (val) {
                  if (val == null || val.trim().isEmpty) {
                    return 'Enter your API key';
                  }
                  return null;
                },
              ),
              const SizedBox(height: 20),
              Row(
                children: [
                  Expanded(
                    child: Text(
                      _pkiPublicKey.isEmpty
                          ? 'Ticket signing key: not loaded'
                          : 'Ticket signing key: $_pkiKeyId',
                      style: TextStyle(
                        fontSize: 13,
                        color: _pkiPublicKey.isEmpty
                            ? Colors.orange.shade800
                            : Colors.green.shade700,
                      ),
                    ),
                  ),
                  FilledButton.tonalIcon(
                    onPressed: _fetchingKey ? null : _fetchPkiKey,
                    icon: _fetchingKey
                        ? const SizedBox(
                            width: 16,
                            height: 16,
                            child: CircularProgressIndicator(strokeWidth: 2))
                        : const Icon(Icons.key, size: 18),
                    label: const Text('Fetch Key'),
                  ),
                ],
              ),
              const SizedBox(height: 24),
              FilledButton.icon(
                onPressed: _saveSettings,
                icon: const Icon(Icons.save),
                label: const Text('Save Configuration'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
