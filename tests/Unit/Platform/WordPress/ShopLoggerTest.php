<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress;

use OrillaCart\Platform\WordPress\Logging\DebugLogLogger;
use OrillaCart\Platform\WordPress\Logging\ProblemRows;
use OrillaCart\Platform\WordPress\Logging\ShopLogger;
use OrillaCart\Shared\Security\LoggedText;
use OrillaCart\Shared\Security\Signatures;
use PHPUnit\Framework\TestCase;

/**
 * What the shop's logger keeps for the shop manager: one row a problem whatever a request put into it, without
 * the emails it was about. How the rows are written, and when, is ProblemRows' (ProblemsTest).
 *
 * @phpstan-import-type Problem from ProblemRows
 */
final class ShopLoggerTest extends TestCase
{
    /** @var list<Problem> */
    private array $kept = [];
    private int $handed = 0;

    protected function tearDown(): void
    {
        ShopLogger::flushAll();
    }

    public function testAMessageWithAnotherValueEachTimeIsOneProblemThatShowsTheLatest(): void
    {
        $logger = $this->logger();
        $logger->warning('VIES could not be reached: {message}', ['message' => 'timeout after 5001 ms']);
        $logger->warning('VIES could not be reached: {message}', ['message' => 'timeout after 5002 ms']);
        $logger->error('PayPal refused /orders/17 (debug id a1b2)');
        $logger->error('PayPal refused /orders/2051 (debug id a1b2)');
        $logger->error('A refund went wrong', ['exception' => new \RuntimeException('PayPal said no to 12')]);
        $logger->error('A refund went wrong', ['exception' => new \RuntimeException('PayPal said no to 13')]);
        $logger->error('A refund went wrong', ['exception' => new \LogicException('Not refundable')]);
        $logger->notice('Only for debug.log');
        $logger->flush();

        self::assertSame(
            [
                ['warning', 'VIES could not be reached: timeout after 5002 ms', 2],
                ['error', 'PayPal refused /orders/2051 (debug id a1b2)', 2],
                ['error', 'A refund went wrong (RuntimeException: PayPal said no to 13)', 2],
                ['error', 'A refund went wrong (LogicException: Not refundable)', 1],
            ],
            array_map(static fn(array $problem): array => [$problem['level'], $problem['message'], $problem['count']], $this->kept),
        );
        self::assertSame(ShopLogger::fingerprint('warning', 'VIES could not be reached: {message}'), $this->kept[0]['fingerprint']);
    }

    public function testAKeptProblemHasNoEmailOrVatNumberButAMarkOfWhomItWasAbout(): void
    {
        $signatures = new Signatures('the site key');
        $logger = $this->logger($signatures);
        $logger->warning('The email {template} to {to} did not go: {reason}', ['template' => 'order_confirmation', 'to' => 'Jane@Example.com', 'reason' => 'SMTP: <jane@example.com> rejected']);
        $logger->warning('VIES did not check {number}: {answer}', ['number' => 'DE123456789', 'answer' => 'MS_UNAVAILABLE']);
        $logger->error('A job failed', ['exception' => new \RuntimeException("No mailbox joe@example.org\nmade up line")]);
        $logger->flush();

        $kept = $this->kept;
        self::assertSame('The email order_confirmation to [email] did not go: SMTP: <[email]> rejected', $kept[0]['message']);
        self::assertSame(LoggedText::aboutMark($signatures, 'jane@example.com'), $kept[0]['about']);
        self::assertSame('VIES did not check [VAT number]: MS_UNAVAILABLE', $kept[1]['message']);
        self::assertSame('', $kept[1]['about']);
        self::assertSame('A job failed (RuntimeException: No mailbox [email] made up line)', $kept[2]['message']);
        self::assertSame(LoggedText::aboutMark($signatures, 'joe@example.org'), $kept[2]['about']);
    }

    public function testABusyRequestHandsWhatWaitsOverOnceFiftyWait(): void
    {
        $logger = $this->logger();
        for ($i = 0; $i < 49; ++$i) {
            $logger->warning('Problem ' . str_repeat('a', $i));
        }
        self::assertSame(0, $this->handed, 'nothing handed over yet');

        $logger->warning('The fiftieth');
        self::assertSame(1, $this->handed);
        self::assertCount(50, $this->kept);
    }

    public function testADatabaseThatIsNotThereLosesTheProblemsAndNothingElse(): void
    {
        $logger = new ShopLogger(new DebugLogLogger(false, static function (): void {}), static fn(): ProblemRows => throw new \RuntimeException('No database'));
        $logger->warning('Lost');
        $logger->flush();

        $this->addToAssertionCount(1);
    }

    private function logger(?Signatures $signatures = null): ShopLogger
    {
        $rows = new class ($this->record(...)) implements ProblemRows {
            public function __construct(private readonly \Closure $keep) {}

            public function keep(array $problems): void
            {
                ($this->keep)($problems);
            }
        };

        return new ShopLogger(new DebugLogLogger(false, static function (): void {}), static fn(): ProblemRows => $rows, $signatures);
    }

    /** @param list<Problem> $problems */
    private function record(array $problems): void
    {
        ++$this->handed;
        $this->kept = [...$this->kept, ...$problems];
    }
}
