<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Counts each request before checking its limit. Laravel checks first and counts after, so requests sent at the same
 * moment could all pass before any of them was counted.
 *
 * This needs a cache store that counts atomically, such as the default database store or Redis, but not the file store.
 */
class ThrottleConcurrentRequests extends ThrottleRequests
{
    /**
     * @param  Request  $request
     * @param  array<int, object{key: string, maxAttempts: int, decaySeconds: int, afterCallback: callable|null, responseCallback: callable|null}>  $limits
     * @return Response
     */
    protected function handleRequest($request, Closure $next, array $limits)
    {
        // Refuse before counting: a request that one limit refuses must not use up the others, which may last longer.
        foreach ($limits as $limit) {
            if ($this->limiter->tooManyAttempts($limit->key, $limit->maxAttempts)) {
                throw $this->buildException($request, $limit->key, $limit->maxAttempts, $limit->responseCallback);
            }
        }

        foreach ($limits as $limit) {
            // A limit with an after callback can't be counted before there is a response.
            if (! $limit->afterCallback && $this->countStarted($limit->key.':started', $limit->decaySeconds) > $limit->maxAttempts) {
                throw $this->buildException($request, $limit->key, $limit->maxAttempts, $limit->responseCallback);
            }
        }

        return parent::handleRequest($request, $next, $limits);
    }

    /**
     * Count a request. RateLimiter::hit() isn't used because simultaneous first requests can make it start again at 1.
     */
    private function countStarted(string $key, int $seconds): int
    {
        /** @var string|null $store */
        $store = config('cache.limiter');
        $cache = Cache::store($store);

        $added = $cache->add($key, 0, $seconds);
        $count = (int) $cache->increment($key);

        // The count may have expired between the two, which would leave this one without an expiry.
        if (! $added && $count === 1) {
            $cache->touch($key, $seconds);
        }

        return $count;
    }
}
