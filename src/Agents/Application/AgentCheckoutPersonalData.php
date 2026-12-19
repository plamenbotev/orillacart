<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

use OrillaCart\Agents\Domain\AgentCheckout;
use OrillaCart\Agents\Domain\AgentCheckoutRepository;
use OrillaCart\Customers\Application\PersonalDataSource;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\Clock\ClockInterface;

/**
 * The checkouts a shopper's agent prepared for a person (PLAN 671): the email, name, phone and address the agent
 * gave are kept with the session until a day after it ends. A privacy request finds them by the email, in the
 * person's export, and erases them (ForgetErasedBuyers): the session then holds nothing of the buyer, and one
 * still open ends.
 */
final readonly class AgentCheckoutPersonalData implements PersonalDataSource
{
    public function __construct(private AgentCheckoutRepository $sessions, private ClockInterface $clock, private Transactions $transactions) {}

    public function personalData(string $email, ?int $customerId): array
    {
        $items = [];
        foreach ($this->of($email) as $session) {
            $buyer = $session->buyer();
            $data = [
                ['name' => 'Prepared', 'value' => $session->createdAt()->format(\DATE_ATOM)],
                ['name' => 'By the agent', 'value' => $session->agent()],
                ['name' => 'Email', 'value' => $buyer['email'] ?? ''],
                ['name' => 'Name', 'value' => trim(($buyer['first_name'] ?? '') . ' ' . ($buyer['last_name'] ?? ''))],
                ['name' => 'Phone', 'value' => $buyer['phone_number'] ?? ''],
                ['name' => 'Address', 'value' => implode(', ', array_filter($session->address() ?? [], static fn(string $part): bool => $part !== ''))],
                ['name' => 'Said by the agent before an address', 'value' => implode(', ', $session->context())],
                ['name' => 'What the agent says brought you', 'value' => implode(', ', array_map(static fn(string $name, string $value): string => $name . '=' . $value, array_keys($session->attribution()), $session->attribution()))],
            ];
            $items[] = [
                'group' => 'orillacart-agent-checkouts',
                'label' => 'Checkouts an AI agent prepared',
                'id' => 'orillacart-agent-checkout-' . $session->id(),
                'data' => array_values(array_filter($data, static fn(array $field): bool => $field['value'] !== '')),
            ];
        }

        return $items;
    }

    public function forgetPerson(string $email): void
    {
        $this->forget($this->of($email));
    }

    /** The session an erased order completed, also when the agent gave another email than the order has. */
    public function forgetOfOrder(int $orderId): void
    {
        $this->forget($this->sessions->ofOrder($orderId));
    }

    /** @param list<AgentCheckout> $sessions */
    private function forget(array $sessions): void
    {
        $this->transactions->run(function () use ($sessions): void {
            foreach ($sessions as $session) {
                $session->forgetBuyer($this->clock->now());
                $this->sessions->save($session);
            }
        });
    }

    /** @return list<AgentCheckout> the sessions whose buyer has the email */
    private function of(string $email): array
    {
        $email = strtolower(trim($email));
        $found = [];
        if ($email === '') {
            return $found;
        }
        foreach ($this->sessions->all() as $session) {
            if (strtolower(trim($session->buyer()['email'] ?? '')) === $email) {
                $found[] = $session;
            }
        }

        return $found;
    }
}
