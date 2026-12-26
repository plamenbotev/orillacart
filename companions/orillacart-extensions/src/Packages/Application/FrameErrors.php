<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Data\Transactions;
use OrillaCart\Extension\Limit\Limits;
use OrillaCartExtensions\Packages\Domain\ExtensionRun;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Domain\PackageState;
use Psr\Clock\ClockInterface;

/**
 * What went wrong in an extension's script in a visitor's browser (design 83), among the extension's runs. Whoever
 * opens the page may send it, so it is only words to read: it is no failure of the extension's, and a few
 * an hour are kept, from one visitor fewer still, from one network not many more, and the same words once. They have a
 * share of the list of their own (RunShares), so they push nothing else out of it.
 */
final readonly class FrameErrors
{
    public const string GUARD = 'extension_frame_errors';
    public const int AN_HOUR = 30;
    private const int OF_ONE = 5;
    private const int OF_A_NETWORK = 10;
    private const int MOST_MESSAGE = 500;

    public function __construct(
        private PackageRepository $packages,
        private RunLog $runs,
        private Limits $limits,
        private Transactions $transactions,
        private ClockInterface $clock,
    ) {}

    /** @param string $place the script and its line: "gifts/gift.js:12" */
    public function report(string $extension, string $message, string $place): void
    {
        if ($message === '' || $this->packages->find($extension)?->state() !== PackageState::Enabled
            || $this->limits->hit(self::GUARD, "ext:{$extension}|" . $this->limits->visitor(), self::OF_ONE) !== null
            || $this->limits->hit(self::GUARD, "ext:{$extension}|" . $this->limits->network(), self::OF_A_NETWORK) !== null
            || $this->limits->hit(self::GUARD, "ext:{$extension}|" . hash('sha256', $place . "\n" . $message), 1) !== null
            || $this->limits->hit(self::GUARD, "ext:{$extension}") !== null) {
            return;
        }
        $this->transactions->run(fn() => $this->runs->record($extension, trim('script ' . $place), ExtensionRun::BROWSER, mb_substr($message, 0, self::MOST_MESSAGE), [], $this->clock->now()));
    }
}
