<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Domain;

use Doctrine\ORM\Mapping as ORM;
use OrillaCart\Shared\Domain\References;

/**
 * A company the product pages name under the EU's product safety rules (design 96): the maker of products, or the
 * responsible person in the EU of a maker elsewhere. Kept once and named by many products, and by what it makes: the
 * products of some brands, of some categories, or all that no other maker is named for.
 */
#[ORM\Entity]
#[ORM\Table(name: 'product_makers')]
class Maker
{
    public const int MAX_NAME_LENGTH = 200;
    public const int MAX_ADDRESS_LENGTH = 500;
    public const int MAX_CONTACT_LENGTH = 200;

    /** Counted up by every save: a save of a copy changed meanwhile by someone else is refused (design 79). */
    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    private int $version = 1;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: self::MAX_NAME_LENGTH)]
    private string $name;

    #[ORM\Column(length: self::MAX_ADDRESS_LENGTH)]
    private string $address;

    #[ORM\Column(length: 2)]
    private string $country;

    #[ORM\Column(length: self::MAX_CONTACT_LENGTH)]
    private string $contact;

    #[ORM\Column(nullable: true)]
    #[References('product_makers')]
    private ?int $responsibleId;

    /** @var list<int> */
    #[ORM\Column(type: 'json')]
    private array $brandIds;

    /** @var list<int> */
    #[ORM\Column(type: 'json')]
    private array $categoryIds;

    #[ORM\Column]
    private bool $makesTheRest;

    /**
     * @throws CatalogRuleViolation
     */
    public function __construct(MakerDraft $draft)
    {
        $this->change($draft);
    }

    /**
     * @throws CatalogRuleViolation for a name, address or contact left out, or a maker responsible for itself
     */
    public function change(MakerDraft $draft): void
    {
        $name = trim($draft->name);
        $address = trim(str_replace("\r\n", "\n", $draft->address));
        $contact = trim($draft->contact);
        if ($name === '' || $address === '') {
            throw new CatalogRuleViolation('A maker has a name and a postal address, which the product pages show.', 'orillacart_maker_incomplete');
        }
        if (!self::isContact($contact)) {
            throw new CatalogRuleViolation('Give an email address, or a web page that starts with https:// or http://.', 'orillacart_maker_contact');
        }
        if ($draft->responsibleId !== null && $draft->responsibleId === $this->id) {
            throw new CatalogRuleViolation('A maker outside the EU needs another company in the EU as its responsible person.', 'orillacart_maker_responsible_for_itself');
        }
        $this->name = $name;
        $this->address = $address;
        $this->country = $draft->country;
        $this->contact = $contact;
        $this->responsibleId = $draft->responsibleId;
        $this->brandIds = array_values(array_unique($draft->brandIds));
        $this->categoryIds = array_values(array_unique($draft->categoryIds));
        $this->makesTheRest = $draft->makesTheRest;
    }

    /** An email address or a web page: what the page may link to, and nothing else. */
    private static function isContact(string $contact): bool
    {
        return filter_var($contact, FILTER_VALIDATE_EMAIL) !== false
            || (preg_match('~\Ahttps?://[^\s<>"\']+\z~i', $contact) === 1 && filter_var($contact, FILTER_VALIDATE_URL) !== false);
    }

    public function id(): int
    {
        return $this->id ?? throw new \LogicException('The maker is not saved yet.');
    }

    public function name(): string
    {
        return $this->name;
    }

    public function address(): string
    {
        return $this->address;
    }

    public function country(): string
    {
        return $this->country;
    }

    public function contact(): string
    {
        return $this->contact;
    }

    public function responsibleId(): ?int
    {
        return $this->responsibleId;
    }

    /** @return list<int> */
    public function brandIds(): array
    {
        return $this->brandIds;
    }

    /** @return list<int> */
    public function categoryIds(): array
    {
        return $this->categoryIds;
    }

    public function makesTheRest(): bool
    {
        return $this->makesTheRest;
    }
}
