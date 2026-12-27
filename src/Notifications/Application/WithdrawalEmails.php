<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Notifications\Application\Dto\EmailRegarding;
use OrillaCart\Returns\Application\WithdrawalLinks;
use OrillaCart\Returns\Domain\Event\WithdrawalDeclared;
use Psr\Log\LoggerInterface;

/**
 * The acknowledgement of a withdrawal, on a durable medium and at once, as the law asks: what the consumer
 * declared, and the date and time it was sent. It goes to the address they gave, and to the order's own when that
 * is another, so an order's owner hears of a withdrawal someone else made. The shop cannot turn it off, and one the mail
 * system refused is sent again later.
 */
final readonly class WithdrawalEmails
{
    public function __construct(
        private EmailWriter $writer,
        private Mailer $mailer,
        private WithdrawalLinks $links,
        private LoggerInterface $logger,
    ) {}

    /** @throws EmailNotSent when the mail system refused one */
    public function acknowledge(WithdrawalDeclared $withdrawal): void
    {
        $context = [
            'number' => $withdrawal->orderNumber,
            'name' => $withdrawal->name,
            'items' => $withdrawal->items,
            'declared_at' => $withdrawal->declaredAt,
            'items_named_at' => $withdrawal->itemsNamedAt,
            'confirmation_email' => $withdrawal->confirmationEmail,
            'downloads' => $withdrawal->downloads,
        ];
        $to = array_values(array_unique(array_map(strtolower(...), [$withdrawal->confirmationEmail, $withdrawal->orderEmail])));
        foreach ($to as $address) {
            try {
                // Only the order's own address gets the link: it is there to show who reads that mail.
                $asks = $withdrawal->proofToken !== null && $address === strtolower($withdrawal->orderEmail);
                $email = $this->writer->write($asks ? 'withdrawal-to-confirm' : 'withdrawal-received', $address, $withdrawal->locale, $asks ? fn(): array => [...$context, 'link' => $this->links->url($withdrawal->proofToken)] : $context, EmailRegarding::order($withdrawal->orderNumber));
            } catch (EmailNotWritten $e) {
                $this->logger->error('The acknowledgement of the withdrawal from order {order} could not be written: {message}', ['order' => $withdrawal->orderNumber, 'message' => $e->getMessage(), 'exception' => $e]);

                return;
            }
            if (!$this->mailer->send($email)) {
                throw new EmailNotSent('The acknowledgement of the withdrawal was not sent: the mail system refused it.');
            }
        }
    }
}
