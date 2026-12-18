<?php

namespace Tests\Unit;

use App\Support\Like;
use PHPUnit\Framework\TestCase;

class LikeTest extends TestCase
{
    public function test_wildcards_are_escaped(): void
    {
        $this->assertSame('100\\%', Like::escape('100%'));
        $this->assertSame('a\\_b', Like::escape('a_b'));
        $this->assertSame('\\[x]', Like::escape('[x]'));
        $this->assertSame('\\\\', Like::escape('\\'));
    }

    public function test_plain_text_unchanged(): void
    {
        $this->assertSame('laptop gaming', Like::escape('laptop gaming'));
    }
}
