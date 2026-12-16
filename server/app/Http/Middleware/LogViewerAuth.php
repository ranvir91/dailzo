<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * HTTP Basic Auth for the /logs route, deliberately separate from the
 * Atlas/Octa session login (see config/logging.php's 'viewer' credentials)
 * so an admin can still read error logs while debugging a broken portal
 * login. Credentials are required to be set — if either is blank, every
 * request is rejected rather than falling back to a guessable default.
 */
class LogViewerAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $expectedUser = (string) config('logging.viewer.username');
        $expectedPass = (string) config('logging.viewer.password');

        [$providedUser, $providedPass] = $this->credentialsFromRequest($request);

        $authorized = $expectedUser !== '' && $expectedPass !== ''
            && hash_equals($expectedUser, $providedUser)
            && hash_equals($expectedPass, $providedPass);

        if (! $authorized) {
            return response('Unauthorized', 401, ['WWW-Authenticate' => 'Basic realm="Logs"']);
        }

        return $next($request);
    }

    /**
     * $request->getUser()/getPassword() depend on Symfony having already
     * populated PHP_AUTH_USER/PHP_AUTH_PW from $_SERVER['HTTP_AUTHORIZATION'].
     * Some shared-hosting setups (seen on GoDaddy cPanel running PHP via
     * suPHP/CGI behind an internal mod_rewrite redirect) only expose the
     * header as REDIRECT_HTTP_AUTHORIZATION, which Symfony never looks at —
     * this worked locally (plain php artisan serve / php-fpm) but silently
     * rejected every request on that host. Decode the raw header ourselves
     * as a fallback so auth doesn't depend on the host's exact rewrite
     * behavior for forwarding Authorization.
     *
     * @return array{0: string, 1: string}
     */
    private function credentialsFromRequest(Request $request): array
    {
        $user = (string) $request->getUser();
        $pass = (string) $request->getPassword();
        if ($user !== '' || $pass !== '') {
            return [$user, $pass];
        }

        $header = $this->authorizationHeader($request);

        if (! str_starts_with($header, 'Basic ')) {
            return ['', ''];
        }

        $decoded = base64_decode(substr($header, 6), true);
        if ($decoded === false || ! str_contains($decoded, ':')) {
            return ['', ''];
        }

        return explode(':', $decoded, 2);
    }

    /**
     * On a domain whose own .htaccess redirects into a subdirectory before
     * Laravel's own .htaccess rewrites to index.php (the layout this app is
     * deployed under on GoDaddy, see docs/deployment-godaddy.md), each
     * internal Apache redirect prepends another "REDIRECT_" to every
     * $_SERVER key — so the header can show up as REDIRECT_HTTP_AUTHORIZATION,
     * REDIRECT_REDIRECT_HTTP_AUTHORIZATION, or deeper, depending on how many
     * rewrites ran. getallheaders() (available for every SAPI, not just
     * mod_apache, since PHP 7.3) reads the header the server actually
     * received regardless of that nesting, so try it first; the $_SERVER
     * scan below is a defensive fallback for hosts where even that is
     * unavailable.
     */
    private function authorizationHeader(Request $request): string
    {
        if (function_exists('getallheaders')) {
            foreach (getallheaders() as $name => $value) {
                if (strcasecmp($name, 'Authorization') === 0) {
                    return (string) $value;
                }
            }
        }

        foreach ($request->server->all() as $key => $value) {
            if (preg_match('/^(?:REDIRECT_)*HTTP_AUTHORIZATION$/', $key)) {
                return (string) $value;
            }
        }

        return '';
    }
}
