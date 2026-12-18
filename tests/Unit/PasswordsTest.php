<?php

namespace Tests\Unit;

use App\Services\Passwords;
use Tests\TestCase;

class PasswordsTest extends TestCase
{
    public function test_hash_is_argon2id_and_verifies(): void
    {
        $hash = Passwords::hash('Tr0ng-Mat-Khau-2025');
        $this->assertStringStartsWith('$argon2id$', $hash);
        $this->assertTrue(Passwords::verify('Tr0ng-Mat-Khau-2025', $hash));
        $this->assertFalse(Passwords::verify('sai-mat-khau', $hash));
    }

    public function test_missing_hash_never_verifies(): void
    {
        $this->assertFalse(Passwords::verify('bat-ky', null));
    }

    public function test_dummy_verify_runs_without_error(): void
    {
        Passwords::dummyVerify();
        $this->addToAssertionCount(1);
    }
}
