<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Notifications\Application\Dto\EmailRegarding;
use OrillaCart\Notifications\Application\Messages\EmailMessage;
use Psr\Log\LoggerInterface;

/** Writes an email and sends it now, for whoever waits to hear whether it went; what kept it from going is logged. */
final readonly class EmailDelivery
{
    public function __construct(
        private EmailWriter $writer,
        private Mailer $mailer,
        private LoggerInterface $logger,
    ) {}

    /** Where the shop's own emails go. */
    public function shopAddress(): string
    {
        return $this->writer->shopAddress();
    }

    /**
     * @param string|EmailMessage                                   $email   as EmailWriter::write() takes it
     * @param string|null                                          $locale  the reader's language; null for the site's
     * @param array<string, mixed>|\Closure(): array<string, mixed> $context called in that language
     *
     * @return bool whether the mail system took it
     */
    public function send(string|EmailMessage $email, string $to, ?string $locale, array|\Closure $context, ?EmailRegarding $regarding = null): bool
    {
        // Without the address: a log is no place for a customer's.
        $name = $email instanceof EmailMessage ? $email->name : $email;
        try {
            $written = $this->writer->write($email, $to, $locale, $context, $regarding);
        } catch (EmailNotWritten $e) {
            $this->logger->error('The {kind} email could not be written: {message}', ['kind' => $name, 'message' => $e->getMessage(), 'exception' => $e]);

            return false;
        }
        if (!$this->mailer->send($written)) {
            // A subscriber-only send can return false without calling the mail system.
            if ($written->subscribers === null) {
                $this->logger->warning('The {kind} email was not sent: the mail system refused it.', ['kind' => $name]);
            }

            return false;
        }

        return true;
    }
}
