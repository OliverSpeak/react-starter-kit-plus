<?php

namespace Tests\Feature;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ThrottleConcurrentRequestsTest extends TestCase
{
    public function test_refused_requests_do_not_use_up_a_longer_limit()
    {
        RateLimiter::for('layered', fn () => [Limit::perDay(5)->by('day'), Limit::perMinute(2)->by('minute')]);
        Route::get('layered', fn () => 'ok')->middleware('throttle:layered');

        $this->get('layered')->assertOk();
        $this->get('layered')->assertOk();

        foreach (range(1, 5) as $refused) {
            $this->get('layered')->assertTooManyRequests();
        }

        $this->travel(61)->seconds();

        $this->get('layered')->assertOk();
    }
}
