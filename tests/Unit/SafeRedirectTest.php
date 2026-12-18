<?php

namespace Tests\Unit;

use App\Support\SafeRedirect;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SafeRedirectTest extends TestCase
{
    public static function unsafeTargets(): array
    {
        return [
            'external' => ['https://evil.example/'],
            'protocol-relative' => ['//evil.example'],
            'backslash host' => ['/\\evil.example'],
            'javascript' => ['javascript:alert(1)'],
            'empty' => [''],
            'null' => [null],
        ];
    }

    #[DataProvider('unsafeTargets')]
    public function test_external_or_unsafe_targets_rejected(?string $target): void
    {
        $this->assertFalse(SafeRedirect::ok($target));
    }

    public function test_local_path_accepted(): void
    {
        $this->assertTrue(SafeRedirect::ok('/gio-hang'));
    }
}
