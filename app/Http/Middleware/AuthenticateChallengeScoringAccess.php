<?php

namespace App\Http\Middleware;

use App\Models\ChallengeScoringAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateChallengeScoringAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $authorization = (string) $request->header('Authorization', '');
        if (! preg_match('/\\AScoring ([a-f0-9]{64})\\z/D', $authorization, $matches)) {
            abort(401, 'A valid Challenge scoring capability is required.');
        }

        $providedHash = hash('sha256', $matches[1]);
        $access = ChallengeScoringAccess::query()->where('token_hash', $providedHash)->first();
        abort_unless($access && hash_equals((string) $access->token_hash, $providedHash), 401, 'A valid Challenge scoring capability is required.');

        $request->attributes->set('challenge_scoring_access', $access);
        $request->attributes->set('challenge_scoring_token_hash', $providedHash);

        return $next($request);
    }
}
