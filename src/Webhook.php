<?php

namespace SquidWeb\CentralAi;

use Illuminate\Http\Request;

/**
 * Verifies Central AI webhooks: `X-CAI-Signature: t=<unix>,v1=<hex>` with
 * v1 = HMAC-SHA256(secret, "<t>.<body>"), at most five minutes old.
 *
 *     $payload = Webhook::verify($request); // throws on an invalid signature
 *     $job = new Job($payload['job']);      // event job.succeeded or job.failed
 */
class Webhook
{
    public const TOLERANCE_SECONDS = 300;

    /**
     * @return array<string, mixed> the payload: {event, job} or {event, batch}
     *
     * @throws CentralAiException
     */
    public static function verify(Request $request, ?string $secret = null): array
    {
        $secret ??= (string) config('central-ai.webhook_secret');
        $body = $request->getContent();

        if ($secret === '' || ! self::isValid($secret, $body, (string) $request->header('X-CAI-Signature'))) {
            throw new CentralAiException('invalid_signature', 'The webhook signature is invalid.', 401);
        }

        $payload = json_decode($body, true);

        if (! is_array($payload)) {
            throw new CentralAiException('invalid_payload', 'The webhook body is not JSON.', 400);
        }

        return $payload;
    }

    public static function isValid(string $secret, string $body, string $header, ?int $now = null): bool
    {
        $parts = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$k] = $v;
        }

        if (! isset($parts['t'], $parts['v1']) || ! ctype_digit($parts['t'])) {
            return false;
        }

        if (abs(($now ?? time()) - (int) $parts['t']) > self::TOLERANCE_SECONDS) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $parts['t'].'.'.$body, $secret), $parts['v1']);
    }
}
