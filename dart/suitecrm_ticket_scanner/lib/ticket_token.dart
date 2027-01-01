import 'dart:convert';
import 'dart:typed_data';

import 'package:cryptography/cryptography.dart';
import 'package:http/http.dart' as http;

/// Parsed CRMEvent signed ticket token: EVT2.<keyId>.<b64url(json)>.<b64url(sig)>
class TicketToken {
  final String keyId;
  final String payloadSegment;
  final Uint8List signature;
  final Map<String, dynamic> payload;

  TicketToken._({
    required this.keyId,
    required this.payloadSegment,
    required this.signature,
    required this.payload,
  });

  String get ticketId => (payload['t'] ?? '').toString();
  bool get isSigned => true;

  /// Returns null when [raw] is not an EVT2 token. Legacy EV- ids are not
  /// tokens and return null here (callers treat them as unsigned).
  static TicketToken? parse(String raw) {
    final parts = raw.trim().split('.');
    if (parts.length != 4 || parts[0] != 'EVT2') return null;

    final payloadBytes = _b64UrlDecode(parts[2]);
    final sigBytes = _b64UrlDecode(parts[3]);
    if (payloadBytes == null || sigBytes == null) return null;

    Map<String, dynamic> payload;
    try {
      final decoded = jsonDecode(utf8.decode(payloadBytes));
      if (decoded is! Map<String, dynamic>) return null;
      payload = decoded;
    } catch (_) {
      return null;
    }

    return TicketToken._(
      keyId: parts[1],
      payloadSegment: parts[2],
      signature: sigBytes,
      payload: payload,
    );
  }

  /// Verifies the Ed25519 signature over the payload segment using the
  /// organization's public key (hex, as returned by crmevent_pki).
  Future<bool> verify(String publicKeyHex) {
    final pubBytes = _hexDecode(publicKeyHex);
    if (pubBytes == null || pubBytes.length != 32) return Future.value(false);

    final algo = Ed25519();
    final publicKey = SimplePublicKey(pubBytes, type: KeyPairType.ed25519);
    return algo.verify(
      ascii.encode(payloadSegment),
      signature: Signature(signature, publicKey: publicKey),
    );
  }

  /// Fetches the organization's Ed25519 public key from the public
  /// crmevent_pki entry point. Returns (keyId, publicKeyHex) or null.
  static Future<({String keyId, String publicKey})?> fetchPublicKey(
      String baseUrl) async {
    final cleanBase = baseUrl.trim().replaceAll(RegExp(r'/+$'), '');
    final uri = Uri.parse('$cleanBase/index.php?entryPoint=crmevent_pki');
    final response = await http
        .get(uri, headers: {'Accept': 'application/json'})
        .timeout(const Duration(seconds: 12));
    if (response.statusCode != 200) return null;
    try {
      final decoded = jsonDecode(response.body);
      if (decoded is Map<String, dynamic> &&
          decoded['public_key'] is String &&
          decoded['key_id'] is String) {
        return (
          keyId: decoded['key_id'] as String,
          publicKey: decoded['public_key'] as String,
        );
      }
    } catch (_) {}
    return null;
  }

  static Uint8List? _b64UrlDecode(String input) {
    try {
      var s = input.replaceAll('-', '+').replaceAll('_', '/');
      while (s.length % 4 != 0) {
        s += '=';
      }
      return base64.decode(s);
    } catch (_) {
      return null;
    }
  }

  static Uint8List? _hexDecode(String hex) {
    if (hex.length % 2 != 0) return null;
    final out = Uint8List(hex.length ~/ 2);
    for (var i = 0; i < out.length; i++) {
      final v = int.tryParse(hex.substring(i * 2, i * 2 + 2), radix: 16);
      if (v == null) return null;
      out[i] = v;
    }
    return out;
  }
}
