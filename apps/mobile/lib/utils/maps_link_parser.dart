import 'package:http/http.dart' as http;

/// Extracts a latitude/longitude pair out of a Google Maps link the user
/// pastes in (e.g. from the Maps app's "Share" button). This only ever does
/// plain string parsing plus, for short links, a redirect lookup over plain
/// HTTP — never a Maps/Geocoding/Places API call, so it costs nothing.
class MapsLinkResult {
  MapsLinkResult({this.latitude, this.longitude, this.error});

  final double? latitude;
  final double? longitude;
  final String? error;

  bool get hasLocation => latitude != null && longitude != null;
}

Future<MapsLinkResult> extractLatLngFromMapsLink(String rawLink) async {
  final link = rawLink.trim();
  if (link.isEmpty) {
    return MapsLinkResult(error: 'Paste a Google Maps link first.');
  }

  var uri = Uri.tryParse(link);
  if (uri == null || !uri.hasScheme) {
    return MapsLinkResult(error: 'That does not look like a valid link.');
  }

  // Shortened share links (maps.app.goo.gl / goo.gl/maps) carry no
  // coordinates in the URL itself — they only reveal them after the
  // redirect resolves, so follow it (plain HTTP, not a Maps API call).
  if (uri.host.contains('goo.gl')) {
    try {
      final resolved = await _resolveRedirect(uri);
      if (resolved != null) uri = resolved;
    } catch (_) {
      return MapsLinkResult(
        error: 'Could not open that short link. Try sharing the full map link instead.',
      );
    }
  }

  final coords = _coordsFromUri(uri);
  if (coords == null) {
    return MapsLinkResult(error: 'Could not find a location in that link.');
  }
  return MapsLinkResult(latitude: coords.$1, longitude: coords.$2);
}

Future<Uri?> _resolveRedirect(Uri start) async {
  final client = http.Client();
  try {
    var current = start;
    for (var i = 0; i < 5; i++) {
      final request = http.Request('GET', current)..followRedirects = false;
      final streamed = await client.send(request);
      final location = streamed.headers['location'];
      if (!streamed.isRedirect || location == null) {
        return current;
      }
      final next = Uri.tryParse(location);
      if (next == null) return current;
      current = next.hasScheme ? next : current.resolveUri(next);
    }
    return current;
  } finally {
    client.close();
  }
}

(double, double)? _coordsFromUri(Uri uri) {
  final text = uri.toString();

  // .../maps/place/Some+Place/@12.971599,77.594566,17z/...
  final atMatch = RegExp(r'@(-?\d+\.\d+),(-?\d+\.\d+)').firstMatch(text);
  if (atMatch != null) {
    final pair = _parsePair(atMatch.group(1), atMatch.group(2));
    if (pair != null) return pair;
  }

  // Embedded data blob: .../data=!...!3d12.971599!4d77.594566!...
  final dataMatch = RegExp(r'!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)').firstMatch(text);
  if (dataMatch != null) {
    final pair = _parsePair(dataMatch.group(1), dataMatch.group(2));
    if (pair != null) return pair;
  }

  // ?q=12.97,77.59  /  ?query=12.97,77.59  /  ?ll=12.97,77.59
  for (final key in const ['q', 'query', 'll']) {
    final value = uri.queryParameters[key];
    if (value == null) continue;
    final parts = value.split(',');
    if (parts.length == 2) {
      final pair = _parsePair(parts[0], parts[1]);
      if (pair != null) return pair;
    }
  }

  return null;
}

(double, double)? _parsePair(String? latText, String? lngText) {
  final lat = double.tryParse(latText?.trim() ?? '');
  final lng = double.tryParse(lngText?.trim() ?? '');
  if (lat == null || lng == null) return null;
  if (lat < -90 || lat > 90 || lng < -180 || lng > 180) return null;
  return (lat, lng);
}
