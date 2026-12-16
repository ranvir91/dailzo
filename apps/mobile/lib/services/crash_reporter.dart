import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;

import '../config/app_env.dart';

/// Fire-and-forget reporting of uncaught errors (and, separately,
/// non-fatal console warnings) to the server's /logs/mobile endpoint (see
/// ClientLogController), wired up in main()'s FlutterError.onError /
/// PlatformDispatcher.onError / debugPrint override. Best effort only — any
/// failure to reach the server is swallowed so a broken connection never
/// masks the real error from the user.
class CrashReporter {
  static void report(Object error, StackTrace? stack) {
    unawaited(_send(error.toString(), stack?.toString(), 'error'));
  }

  /// For console lines that never throw (e.g. a plugin's own debugPrint
  /// warning) — these otherwise only ever show up in `flutter run`'s
  /// console and never reach the server's logs at all.
  static void reportWarning(String message) {
    unawaited(_send(message, null, 'warning'));
  }

  static Future<void> _send(String message, String? stack, String level) async {
    try {
      await http
          .post(
            Uri.parse('${AppEnv.baseUrl}/logs/mobile'),
            headers: {'Content-Type': 'application/json'},
            body: jsonEncode({
              'message': message,
              'stack': stack,
              'level': level,
            }),
          )
          .timeout(const Duration(seconds: 5));
    } catch (_) {
      // Best effort only — never let reporting itself throw.
    }
  }
}
