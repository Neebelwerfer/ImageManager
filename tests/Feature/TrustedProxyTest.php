<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** M8: the app runs behind Caddy on the Pi, so the forwarded client address must be the one the app sees. */
class TrustedProxyTest extends TestCase
{
    public function test_the_forwarded_client_address_is_used_when_a_proxy_forwards_it(): void
    {
        Route::get('/_test-ip', fn () => request()->ip());

        $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.1'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.9'])
            ->get('/_test-ip')
            ->assertOk()
            ->assertSeeText('203.0.113.9');
    }

    public function test_without_a_forwarded_header_the_direct_address_is_used(): void
    {
        Route::get('/_test-ip', fn () => request()->ip());

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->get('/_test-ip')
            ->assertSeeText('198.51.100.7');
    }
}
