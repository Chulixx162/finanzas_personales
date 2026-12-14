<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Csrf;
use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testTokenGenerationAndValidation(): void
    {
        $token = Csrf::token();

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        $this->assertSame($token, Csrf::token());
        $this->assertTrue(Csrf::validate($token));
        $this->assertFalse(Csrf::validate('invalido'));
        $this->assertFalse(Csrf::validate(null));
    }

    public function testRegenerateReplacesPreviousToken(): void
    {
        $first  = Csrf::token();
        $second = Csrf::regenerate();

        $this->assertNotSame($first, $second);
        $this->assertFalse(Csrf::validate($first));
        $this->assertTrue(Csrf::validate($second));
    }

    public function testInputFieldRendersHiddenInputWithEscapedToken(): void
    {
        $token = Csrf::token();
        $html  = Csrf::inputField();

        $this->assertSame('<input type="hidden" name="csrf_token" value="' . $token . '">', $html);
    }
}
