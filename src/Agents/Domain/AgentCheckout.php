<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Domain;

use Doctrine\ORM\Mapping as ORM;

/**
 * A shopper's agent's checkout session (UCP, design 75): one of the shop's carts, which the shop prices as its own
 * checkout does, with the buyer and the address the agent gave and the way to ship it chose. The buyer pays at the
 * shop's checkout, through the session's link: the order placed from the cart completes it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'agent_checkouts')]
#[ORM\Index(name: 'agent_checkout_cart', columns: ['cart_id'])]
#[ORM\Index(name: 'agent_checkout_expires', columns: ['expires_at'])]
#[ORM\Index(name: 'agent_checkout_order', columns: ['order_id'])]
class AgentCheckout
{
    public const string INCOMPLETE = 'incomplete';
    public const string REQUIRES_ESCALATION = 'requires_escalation';
    public const string COMPLETED = 'completed';
    public const string CANCELED = 'canceled';
    /** How long a session lasts: UCP's default. */
    public const string LASTS = 'PT6H';
    public const string ID_PATTERN = 'chk_[a-f0-9]{32}';

    /** Counted up by every save: a save of a copy changed meanwhile by someone else is refused (design 79). */
    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    private int $version = 1;

    #[ORM\Column(length: 30)]
    private string $status = self::INCOMPLETE;

    /** @var array{email?: string, first_name?: string, last_name?: string, phone_number?: string} */
    #[ORM\Column(type: 'sealed_json')]
    private array $buyer = [];

    /** @var array<string, string>|null where it ships, as UCP writes an address */
    #[ORM\Column(type: 'sealed_json', nullable: true)]
    private ?array $address = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $shippingOption = null;

    #[ORM\Column(nullable: true)]
    private ?int $orderId = null;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;

    /**
     * Whether a customer logged in with its cart: the cart is then their account's, which may hold what they put
     * in it themselves, and no longer the agent's to read or change.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $claimed = false;

    /**
     * The session as the agent last saw it (its lines, totals and fulfilment): what it is answered once claimed.
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(type: 'sealed_json', nullable: true)]
    private ?array $shown = null;

    /**
     * What the agent said of the buyer before an address is known (UCP's context): hints, used while nothing
     * surer is given.
     *
     * @var array{currency?: string, language?: string, address_country?: string, address_region?: string, postal_code?: string}|null
     */
    #[ORM\Column(type: 'sealed_json', nullable: true)]
    private ?array $context = null;

    /**
     * What the agent says brought the buyer (UCP's attribution: campaign and click ids), as it sent it.
     *
     * @var array<string, string>|null
     */
    #[ORM\Column(type: 'sealed_json', nullable: true)]
    private ?array $attribution = null;

    /**
     * Still a cart (UCP's cart capability, PLAN 676): lines an agent gathers before a checkout is asked for. A
     * checkout made from it is this same session, one step on, so the two cannot drift apart.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $cart = false;

    /** When the buyer opened the agent's link and took the cart: once, for the counts (PLAN 695). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $handedAt = null;

    /** The account link the session was made through (design 76): only that link's token opens it. */
    #[ORM\Column(nullable: true)]
    private ?int $linkId = null;

    /** The customer of that link: the session's cart is read and priced as theirs. */
    #[ORM\Column(nullable: true)]
    private ?int $customerId = null;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 40)]
        private string $id,
        #[ORM\Column]
        private int $cartId,
        #[\SensitiveParameter]
        #[ORM\Column(type: 'sealed_string', length: 255)]
        private string $cartToken,
        /** The agent's profile it named (UCP-Agent). */
        #[ORM\Column(length: 500)]
        private string $agent,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
        if (preg_match('/^' . self::ID_PATTERN . '$/', $id) !== 1) {
            throw new \InvalidArgumentException('A checkout session id is chk_ and 32 hex digits.');
        }
        $this->updatedAt = $createdAt;
        $this->expiresAt = $createdAt->add(new \DateInterval(self::LASTS));
    }

    /** The session as a cart, before any checkout was asked for. */
    public static function cart(int $cartId, #[\SensitiveParameter] string $cartToken, string $agent, \DateTimeImmutable $now): self
    {
        $session = new self(self::newId(), $cartId, $cartToken, $agent, $now);
        $session->cart = true;

        return $session;
    }

    /** Made through a buyer's account link: theirs to price, and that link's alone to open. */
    public function linkedTo(int $linkId, int $customerId): void
    {
        $this->linkId = $linkId;
        $this->customerId = $customerId;
    }

    public function linkId(): ?int
    {
        return $this->linkId;
    }

    public function customerId(): ?int
    {
        return $this->customerId;
    }

    public function isCart(): bool
    {
        return $this->cart;
    }

    /** The id the agent knows it by as a cart, whatever it has become since: cart_ and the session's digits. */
    public function cartId(): string
    {
        return 'cart_' . substr($this->id, 4);
    }

    /** The session's id for a cart's: null for what is not written as one. */
    public static function idOfCart(string $cartId): ?string
    {
        return preg_match('/^cart_[a-f0-9]{32}$/D', $cartId) === 1 ? 'chk_' . substr($cartId, 5) : null;
    }

    /** A checkout was made from the cart: its time starts anew. */
    public function leftCartStage(\DateTimeImmutable $now): void
    {
        $this->cart = false;
        $this->expiresAt = $now->add(new \DateInterval(self::LASTS));
        $this->updatedAt = $now;
    }

    public static function newId(): string
    {
        return 'chk_' . bin2hex(random_bytes(16));
    }

    public function id(): string
    {
        return $this->id;
    }

    /** The shop's cart the session works in. */
    public function shopCartId(): int
    {
        return $this->cartId;
    }

    public function cartToken(): string
    {
        return $this->cartToken;
    }

    public function isClaimed(): bool
    {
        return $this->claimed;
    }

    /** @return array<string, mixed>|null */
    public function shown(): ?array
    {
        return $this->shown;
    }

    /**
     * What the agent was shown, kept for when the cart is no longer its to read.
     *
     * @param array<string, mixed> $shown
     */
    public function show(array $shown): void
    {
        if (!$this->claimed) {
            $this->shown = $shown;
        }
    }

    /**
     * A customer logged in with its cart (CartClaimed): the session follows the cart it became, whose order
     * completes it, and keeps no token to it, as the token it had reaches nothing.
     */
    public function claim(int $cartId, \DateTimeImmutable $now): void
    {
        $this->cartId = $cartId;
        $this->claimed = true;
        $this->cartToken = '';
        $this->updatedAt = $now;
    }

    public function status(\DateTimeImmutable $now): string
    {
        return $this->expiresAt <= $now && !$this->isFinal() ? self::CANCELED : $this->status;
    }

    public function isFinal(): bool
    {
        return \in_array($this->status, [self::COMPLETED, self::CANCELED], true);
    }

    /** @return array{email?: string, first_name?: string, last_name?: string, phone_number?: string} */
    public function buyer(): array
    {
        return $this->buyer;
    }

    /** @return array<string, string>|null */
    public function address(): ?array
    {
        return $this->address;
    }

    public function shippingOption(): ?string
    {
        return $this->shippingOption;
    }

    public function orderId(): ?int
    {
        return $this->orderId;
    }

    public function expiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    /**
     * What the agent set: the buyer, where it ships, the way chosen.
     *
     * @param array{email?: string, first_name?: string, last_name?: string, phone_number?: string} $buyer
     * @param array<string, string>|null                                                              $address
     *
     * @throws \LogicException for a session that is done
     */
    public function set(array $buyer, ?array $address, ?string $shippingOption, \DateTimeImmutable $now): void
    {
        $this->open($now);
        $this->buyer = $buyer;
        $this->address = $address;
        $this->shippingOption = $shippingOption;
        $this->updatedAt = $now;
    }

    /** Worked out from what it holds, each time it is read or changed. */
    public function become(string $status, \DateTimeImmutable $now): void
    {
        if (!$this->isFinal()) {
            $this->status = $status;
            $this->updatedAt = $now;
        }
    }

    /** @return bool whether this is the first time the buyer took it */
    public function handed(\DateTimeImmutable $now): bool
    {
        if ($this->handedAt !== null) {
            return false;
        }
        $this->handedAt = $now;

        return true;
    }

    /** The order the buyer placed from its cart, at the shop's checkout. */
    public function ordered(int $orderId, \DateTimeImmutable $now): void
    {
        $this->orderId = $orderId;
        $this->status = self::COMPLETED;
        $this->updatedAt = $now;
    }

    public function cancel(\DateTimeImmutable $now): void
    {
        $this->open($now);
        $this->status = self::CANCELED;
        $this->updatedAt = $now;
    }

    /**
     * Long done, it stays for its order alone (PLAN 1019): which platform's session the order came from, so the
     * agent can still ask how it stands and be told, and what the agent said brought the buyer. What it gave of
     * the buyer goes, as the order has its own.
     */
    public function keepForItsOrder(\DateTimeImmutable $now): void
    {
        $this->buyer = [];
        $this->address = null;
        $this->shown = null;
        $this->context = null;
        $this->updatedAt = $now;
    }

    /**
     * A privacy request erased the buyer: what the agent gave of them goes, with the session as it was shown (its
     * fulfilment names the address), and a session still open ends, as there is no one left to hand it to.
     */
    public function forgetBuyer(\DateTimeImmutable $now): void
    {
        $this->buyer = [];
        $this->address = null;
        $this->shown = null;
        $this->context = null;
        $this->attribution = null;
        if (!$this->isFinal()) {
            $this->status = self::CANCELED;
        }
        $this->updatedAt = $now;
    }

    /**
     * Keeps the agent's hints and what it says brought the buyer; null leaves what the session has.
     *
     * @param array{currency?: string, language?: string, address_country?: string, address_region?: string, postal_code?: string}|null $context
     * @param array<string, string>|null                                                                             $attribution
     *
     * @throws \LogicException for a session that is done
     */
    public function hinted(?array $context, ?array $attribution, \DateTimeImmutable $now): void
    {
        $this->open($now);
        $this->context = $context ?? $this->context;
        $this->attribution = $attribution ?? $this->attribution;
    }

    /** @return array{currency?: string, language?: string, address_country?: string, address_region?: string, postal_code?: string} */
    public function context(): array
    {
        return $this->context ?? [];
    }

    /** @return array<string, string> */
    public function attribution(): array
    {
        return $this->attribution ?? [];
    }

    public function agent(): string
    {
        return $this->agent;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    private function open(\DateTimeImmutable $now): void
    {
        if ($this->isFinal() || $this->expiresAt <= $now) {
            throw new \LogicException('The checkout session is ' . $this->status($now) . '.');
        }
    }
}
