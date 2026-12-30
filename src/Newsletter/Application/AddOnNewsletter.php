<?php

declare(strict_types=1);

namespace OrillaCart\Newsletter\Application;

use OrillaCart\Extension\Marketing\Newsletter as NewsletterForAddOns;
use OrillaCart\Extension\Marketing\Subscription;
use OrillaCart\Newsletter\Domain\Subscriber;
use OrillaCart\Newsletter\Domain\SubscriberRepository;

/** The newsletter as the extension API shows it to add-ons. */
final readonly class AddOnNewsletter implements NewsletterForAddOns
{
    private const int MOST = 500;

    public function __construct(private Newsletter $newsletter, private SubscriberRepository $subscribers) {}

    public function isSubscribed(string $email): bool
    {
        return $this->newsletter->isSubscribed($email);
    }

    public function find(int $id): ?Subscription
    {
        $subscriber = $this->subscribers->find($id);

        return $subscriber === null ? null : self::subscription($subscriber);
    }

    public function subscribers(int $after = 0, int $limit = 100): array
    {
        if ($limit < 1 || $limit > self::MOST) {
            throw new \InvalidArgumentException(\sprintf('A page holds 1 to %d subscribers, not %d.', self::MOST, $limit));
        }

        return array_map(self::subscription(...), $this->subscribers->subscribed($after, $limit));
    }

    private static function subscription(Subscriber $subscriber): Subscription
    {
        return new Subscription($subscriber->id(), $subscriber->email(), $subscriber->firstName(), $subscriber->lastName(), $subscriber->customerId(), $subscriber->isSubscribed(), $subscriber->subscribedAt());
    }
}
