import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;

import '../config/app_env.dart';

/// Fire-and-forget reporting of uncaught errors to the server's
/// /logs/delivery endpoint (see ClientLogController), wired up in main()'s
/// FlutterError.onError / PlatformDispatcher.onError. Best effort only — any
/// failure to reach the server is swallowed so a broken connection never
/// masks the real error from the user.
class CrashReporter {
  static void report(Object error, StackTrace? stack) {
    unawaited(_send(error, stack));
  }

  static Future<void> _send(Object error, StackTrace? stack) async {
    try {
      await http
          .post(
            Uri.parse('${AppEnv.baseUrl}/logs/delivery'),
            headers: {'Content-Type': 'application/json'},
            body: jsonEncode({
              'message': error.toString(),
              'stack': stack?.toString(),
            }),
          )
          .timeout(const Duration(seconds: 5));
    } catch (_) {
      // Best effort only — never let reporting itself throw.
    }
  }
}
