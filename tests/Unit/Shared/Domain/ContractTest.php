<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Domain;

use OrillaCart\Shared\Domain\Contract;
use OrillaCart\Shared\Domain\ContractBroken;
use PHPUnit\Framework\TestCase;

final class ContractTest extends TestCase
{
    protected function tearDown(): void
    {
        Contract::configure(true);
    }

    public function testABrokenContractThrowsWhenStrict(): void
    {
        Contract::holds(true, 'kept');

        $this->expectException(ContractBroken::class);
        $this->expectExceptionMessage('No mail inside a transaction.');
        Contract::holds(false, 'No mail inside a transaction.');
    }

    public function testOnALiveShopItIsReportedAndTheWorkGoesOn(): void
    {
        $reported = [];
        Contract::configure(false, static function (ContractBroken $broken) use (&$reported): void {
            $reported[] = $broken->getMessage();
        });

        Contract::holds(false, 'No mail inside a transaction.');

        self::assertSame(['No mail inside a transaction.'], $reported);
    }

    public function testWithNowhereToReportItThrows(): void
    {
        Contract::configure(false);

        $this->expectException(ContractBroken::class);
        Contract::holds(false, 'No mail inside a transaction.');
    }
}
