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

        $providedUser = (string) $request->getUser();
        $providedPass = (string) $request->getPassword();

        $authorized = $expectedUser !== '' && $expectedPass !== ''
            && hash_equals($expectedUser, $providedUser)
            && hash_equals($expectedPass, $providedPass);

        if (! $authorized) {
            return response('Unauthorized', 401, ['WWW-Authenticate' => 'Basic realm="Logs"']);
        }

        return $next($request);
    }
}
