<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Extension;

use OrillaCart\Extension\Privacy\ReservedAddress;
use PHPUnit\Framework\TestCase;

final class ReservedAddressTest extends TestCase
{
    public function testAnAddressAtANameKeptForTestsIsNobodys(): void
    {
        $is = array_map(ReservedAddress::is(...), ['a@example.com', 'a@EXAMPLE.org', 'a@mail.example.net', 'a@shop.test', 'a@localhost']);
        self::assertSame([true, true, true, true, true], $is);
        $is = array_map(ReservedAddress::is(...), ['a@myexample.com', 'a@example.com.eu', 'a@latest', 'a@shop.eu', 'example.com@shop.eu', '']);
        self::assertSame([false, false, false, false, false, false], $is);
    }
}
