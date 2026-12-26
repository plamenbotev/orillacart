<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Background\Every;
use OrillaCart\Extension\Background\Interval;
use OrillaCart\Extension\Registry;
use OrillaCartExtensions\Packages\Domain\FailedFunction;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Writes to the owner when an extension fails: which functions, never the message (Failures), and at most once a day
 * for each extension, so no visitor who finds what breaks one fills the owner's inbox.
 */
final readonly class TellOfFailures
{
    public function __construct(
        private Failures $failures,
        private FailureMailSetting $mail,
        private PackageService $packages,
        private SiteWords $words,
        private Registry $shop,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    #[Every(Interval::Hourly)]
    public function tell(): void
    {
        if (!$this->mail->wanted()) {
            return;
        }
        $now = $this->clock->now();
        $quiet = $now->modify('-1 day');
        $failing = array_unique(array_map(static fn(FailedFunction $failed): string => $failed->extension, $this->failures->since($quiet)));
        foreach ($failing as $extension) {
            // Taken first and sent after: two workers at once write one email, and none leaves a transaction.
            $failed = $this->shop->transactions()->run(fn(): array => $this->failures->takeUntold($extension, $quiet, $now));
            $name = $failed === [] ? null : $this->packages->nameOf($extension);
            if ($name !== null) {
                $this->write($name, $failed);
            }
        }
    }

    /** @param list<FailedFunction> $failed */
    private function write(string $name, array $failed): void
    {
        $lines = array_map(fn(FailedFunction $one): string => '<li>' . htmlspecialchars($one->what === FailedFunction::START ? $this->words->text('It could not start.') : $one->what) . '</li>', $failed);
        $html = '<p>' . htmlspecialchars($this->words->text('The extension "%s" failed in your shop. What failed:', [$name])) . '</p><ul>' . implode('', $lines) . '</ul><p>' . htmlspecialchars($this->words->text('It stays enabled. Its page under Settings, Extensions lists its recent runs and why they failed. You get this email at most once a day for each extension.')) . '</p>';
        try {
            if ($this->shop->emails()->send($this->mail->address(), $this->words->text('The extension "%s" failed', [$name]), $html)) {
                return;
            }
            $why = 'the mail was not accepted';
        } catch (\InvalidArgumentException $e) {
            $why = $e->getMessage();
        }
        $this->logger->warning('The owner could not be told by email that the extension "{extension}" failed: {why}', ['extension' => $name, 'why' => $why]);
    }
}
