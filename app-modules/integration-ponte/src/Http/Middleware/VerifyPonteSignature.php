<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationPonte\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets through only what Ponte signed (Standard Webhooks convention). The signed content is
 * `{webhook-id}.{webhook-timestamp}.{raw body}`, so it proves the sender, the moment and that
 * nobody rewrote the body on the way.
 *
 * Every failure answers the same 401, a missing secret included: it tells a prober nothing, and
 * Ponte only turns the connection on after a badly signed call gets exactly that status.
 */
final class VerifyPonteSignature
{
    /**
     * Either direction: clocks drift both ways, and a signature from the future is as suspect
     * as a stale one.
     */
    public const int TOLERANCE_SECONDS = 300;

    private const string SECRET_PREFIX = 'whsec_';

    public function handle(Request $request, Closure $next): Response
    {
        $id = (string) $request->header('webhook-id');
        $timestamp = (string) $request->header('webhook-timestamp');
        $signatures = (string) $request->header('webhook-signature');
        $key = $this->key((string) config('ponte.connection_secret'));

        abort_if($key === null || $id === '', 401);
        abort_unless($this->isFresh($timestamp), 401);

        // getContent() is the body exactly as it arrived. Re-encoding the parsed input would
        // change bytes Ponte signed.
        $signed = hash_hmac('sha256', $id . '.' . $timestamp . '.' . $request->getContent(), $key, binary: true);

        abort_unless($this->isListed('v1,' . base64_encode($signed), $signatures), 401);

        return $next($request);
    }

    /**
     * The key is the secret's base64 part, decoded. An empty or malformed secret gives no key:
     * hashing with an empty one would accept anybody who guesses that it is empty.
     */
    private function key(string $secret): ?string
    {
        $key = base64_decode(Str::chopStart($secret, self::SECRET_PREFIX), strict: true);

        return in_array($key, [false, ''], true) ? null : $key;
    }

    private function isFresh(string $timestamp): bool
    {
        return preg_match('/^\d{1,12}$/', $timestamp) === 1
            && abs(now()->getTimestamp() - (int) $timestamp) <= self::TOLERANCE_SECONDS;
    }

    /**
     * For 24 hours after a secret is rotated in Ponte the header holds two signatures, one per
     * secret, separated by a space. One match is enough, so the secret can be swapped here
     * without losing a call.
     */
    private function isListed(string $expected, string $signatures): bool
    {
        foreach (explode(' ', $signatures) as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}
