<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use OrillaCart\Agents\Application\UsedSignatures;
use OrillaCart\Jobs\Application\JobQueue;
use OrillaCart\Search\Application\SearchIndex;
use OrillaCart\Shipping\Application\DeliveryBookings;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

/**
 * The fakes are as strict as the real thing (design 79, PLAN 1068): a port with a real and a fake side has one
 * contract, an abstract test in tests/Fixtures, run on the fake in the unit tests and on the real side in the
 * integration tests. A fake whose behaviour drifts from the real one then fails where both are held to it.
 */
final class PortContractsTest extends TestCase
{
    /** The ports whose fakes stand in for the real thing in most unit tests: each has its contract. */
    private const array HELD = [JobQueue::class, ClockInterface::class, DeliveryBookings::class, UsedSignatures::class, SearchIndex::class];

    public function testEveryContractRunsOnTheFakeAndOnTheRealSide(): void
    {
        $unrun = [];
        foreach (self::contracts() as $contract => $port) {
            $short = substr($contract, (int) strrpos($contract, '\\') + 1);
            foreach (['Unit', 'Integration'] as $suite) {
                if (self::subclassesIn($suite, $short) === []) {
                    $unrun[] = "{$short} ({$port}) has no test in tests/{$suite}";
                }
            }
        }

        self::assertGreaterThanOrEqual(\count(self::HELD), \count(self::contracts()), 'the test finds the contracts');
        self::assertSame([], $unrun, 'a contract runs on the fake (tests/Unit) and on the real side (tests/Integration)');
    }

    public function testThePortsWhoseFakesTheUnitTestsLeanOnHaveAContract(): void
    {
        self::assertSame([], array_values(array_diff(self::HELD, self::contracts())), 'write an abstract *Contract test in tests/Fixtures for the port, as JobQueueContract is');
    }

    /**
     * @return array<class-string, string> each contract in tests/Fixtures, with the port its first abstract method returns
     */
    private static function contracts(): array
    {
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2) . '/Fixtures', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || !str_ends_with($file->getFilename(), 'Contract.php')) {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            if (preg_match('/^namespace ([^;]+);/m', $source, $namespace) !== 1 || preg_match('/^abstract class (\w+Contract) extends TestCase/m', $source, $class) !== 1) {
                continue;
            }
            /** @var class-string $contract */
            $contract = $namespace[1] . '\\' . $class[1];
            foreach (new \ReflectionClass($contract)->getMethods() as $method) {
                $type = $method->getReturnType();
                if ($method->isAbstract() && $type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                    $found[$contract] = $type->getName();

                    break;
                }
            }
        }

        return $found;
    }

    /**
     * @return list<string> the test files of the suite that extend the contract
     */
    private static function subclassesIn(string $suite, string $contract): array
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2) . '/' . $suite, \FilesystemIterator::SKIP_DOTS));
        $found = [];
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php' && preg_match('/^final class \w+ extends ' . $contract . '\b/m', (string) file_get_contents($file->getPathname())) === 1) {
                $found[] = $file->getFilename();
            }
        }

        return $found;
    }
}
