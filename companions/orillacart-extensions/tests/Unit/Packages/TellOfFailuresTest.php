<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Data\Transactions;
use OrillaCart\Extension\Notifications\Emails;
use OrillaCart\Extension\Registry;
use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\Dto\InstallPackage;
use OrillaCartExtensions\Packages\Application\FailureMailSetting;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\TellOfFailures;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Tests\Fixtures\Packages\FakeSiteWords;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryFailures;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryPackageRepository;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/** The owner hears by email that an extension fails: once a day for each, which functions, and never what was said. */
final class TellOfFailuresTest extends TestCase
{
    /** @var \ArrayObject<int, array{string, string, string}> to whom, the subject and the text of each email */
    private \ArrayObject $sent;
    private bool $wanted = true;

    protected function setUp(): void
    {
        $this->sent = new \ArrayObject();
    }

    public function testAnEmailADayForEachExtensionNamesWhatFailedAndNotWhy(): void
    {
        $clock = new MockClock('2026-12-26 10:00:00');
        $transactions = new ImmediateTransactions();
        $failures = new InMemoryFailures($transactions);
        $catalog = HostCatalog::of([]);
        $packages = new PackageService(new InMemoryPackageRepository($transactions), new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), $clock, new NullLogger(), $transactions, failures: $failures, settingRules: PlainSettingRules::make());
        $packages->install(new InstallPackage('notes', 'Notes <3', ['main.ocs' => 'extension "notes" { name: "Notes <3" }']));
        $telling = $this->telling($failures, $packages, $transactions, $clock);

        $telling->tell();
        self::assertCount(0, $this->sent);

        $packages->failed('notes', 'on order_paid', 'No parcel shop for ann@example.com');
        $packages->couldNotStart('notes', 'Unknown function');
        $telling->tell();
        self::assertCount(1, $this->sent);
        self::assertSame(['owner@example.com', 'The extension "Notes <3" failed'], \array_slice($this->sent[0] ?? [], 0, 2));
        self::assertStringContainsString('<li>on order_paid</li>', $this->sent[0][2] ?? '');
        self::assertStringContainsString('<li>It could not start.</li>', $this->sent[0][2] ?? '');
        self::assertStringContainsString('Notes &lt;3', $this->sent[0][2] ?? '');
        self::assertStringNotContainsString('ann@example.com', $this->sent[0][2] ?? '');

        $clock->modify('+2 hours');
        $packages->failed('notes', 'job send', 'again');
        $telling->tell();
        self::assertCount(1, $this->sent, 'once a day');

        $clock->modify('+23 hours');
        $telling->tell();
        self::assertCount(2, $this->sent);
        self::assertStringContainsString('<li>job send</li>', $this->sent[1][2] ?? '');
        self::assertStringNotContainsString('order_paid', $this->sent[1][2] ?? '', 'told before');

        $clock->modify('+2 days');
        $packages->failed('notes', 'job send', 'again');
        $this->wanted = false;
        $telling->tell();
        self::assertCount(2, $this->sent, 'the owner chose not to be written to');
    }

    private function telling(InMemoryFailures $failures, PackageService $packages, Transactions $transactions, MockClock $clock): TellOfFailures
    {
        $emails = self::createStub(Emails::class);
        $emails->method('send')->willReturnCallback(function (string $to, string $subject, string $html) use ($transactions): bool {
            self::assertInstanceOf(ImmediateTransactions::class, $transactions);
            self::assertSame(0, $transactions->depth, 'nothing is sent inside a transaction');
            $this->sent[] = [$to, $subject, $html];

            return true;
        });
        $registry = self::createStub(Registry::class);
        $registry->method('emails')->willReturn($emails);
        $registry->method('transactions')->willReturn($transactions);
        $mail = self::createStub(FailureMailSetting::class);
        $mail->method('wanted')->willReturnCallback(fn(): bool => $this->wanted);
        $mail->method('address')->willReturn('owner@example.com');

        return new TellOfFailures($failures, $mail, $packages, new FakeSiteWords(), $registry, $clock, new NullLogger());
    }
}
