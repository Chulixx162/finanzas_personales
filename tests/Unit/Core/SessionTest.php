<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Session;
use PHPUnit\Framework\TestCase;

final class SessionTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testRemainingSecondsReturnsZeroWhenUnauthenticated(): void
    {
        $this->assertSame(0, Session::remainingSeconds(1800, 10000));
    }

    public function testRemainingSecondsTracksElapsedInactivity(): void
    {
        Session::set('user_id', 7);
        Session::touchActivity(10000);

        $this->assertSame(1200, Session::remainingSeconds(1800, 10600));
        $this->assertSame(0, Session::remainingSeconds(1800, 12500));
    }

    public function testExpireIfInactiveClearsSessionAndSetsExpiredFlag(): void
    {
        Session::set('user_id', 7);
        Session::touchActivity(10000);

        $this->assertFalse(Session::expireIfInactive(1800, 11800));
        $this->assertTrue(Session::has('user_id'));

        $this->assertTrue(Session::expireIfInactive(1800, 11801));
        $this->assertFalse(Session::has('user_id'));
        $this->assertTrue((bool) Session::get('sesion_expirada'));
    }
}
