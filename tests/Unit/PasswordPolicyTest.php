<?php

namespace Tests\Unit;

use App\Services\PasswordPolicy;
use Tests\TestCase;

class PasswordPolicyTest extends TestCase
{
    public function test_strong_password_has_no_problems(): void
    {
        $this->assertSame([], PasswordPolicy::problems('Tr0ng-Mat-Khau-2025', 'user@example.com'));
    }

    public function test_short_password_reported(): void
    {
        $this->assertNotEmpty(PasswordPolicy::problems('Ab1!'));
    }

    public function test_password_containing_email_reported(): void
    {
        $this->assertNotEmpty(PasswordPolicy::problems('user-Xyz-9988!', 'user@example.com'));
    }
}
