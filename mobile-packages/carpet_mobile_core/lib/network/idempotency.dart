import 'dart:convert';
import 'dart:math';

/// One logical write that may be retried (Phase 15, QF2): order placement,
/// order payments. The server replays the first result for a repeated
/// `Idempotency-Key`, so a retry after a timeout never writes twice.
///
/// The key stays the same while the submitted payload is unchanged — every
/// retry of that write reuses it — and is replaced when the payload changes
/// (a different write) or after [completed] (the write is done).
class IdempotentSubmission {
  IdempotentSubmission({Random? random}) : _random = random ?? Random.secure();

  final Random _random;
  String? _key;
  String? _payload;

  /// The key for submitting [payload] now.
  String keyFor(Object? payload) {
    final encoded = jsonEncode(payload);
    if (_key == null || encoded != _payload) {
      _key = newKey(_random);
      _payload = encoded;
    }

    return _key!;
  }

  /// The write succeeded: the next submission is a new one.
  void completed() {
    _key = null;
    _payload = null;
  }

  /// A random UUID v4 (the API accepts 16–100 of `A–Z a–z 0–9 - _`).
  static String newKey([Random? random]) {
    final r = random ?? Random.secure();
    final bytes = List<int>.generate(16, (_) => r.nextInt(256));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    final hex = bytes.map((b) => b.toRadixString(16).padLeft(2, '0')).join();

    return '${hex.substring(0, 8)}-${hex.substring(8, 12)}-${hex.substring(12, 16)}-${hex.substring(16, 20)}-${hex.substring(20)}';
  }
}
