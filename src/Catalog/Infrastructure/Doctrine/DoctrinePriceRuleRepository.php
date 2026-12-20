<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Catalog\Domain\PriceRule;
use OrillaCart\Catalog\Domain\PriceRuleRepository;
use OrillaCart\Shared\Persistence\Doctrine\KeptForTheRequest;

/**
 * The shop's price rules. The active ones are read once per request, as every price a page shows asks for them;
 * a save or a delete reads them anew.
 */
final class DoctrinePriceRuleRepository implements PriceRuleRepository
{
    use KeptForTheRequest;

    private const string CACHE_KEY = 'price_rules_active';

    public function __construct(private readonly EntityManagerInterface $entityManager) {}

    public function all(): array
    {
        /** @var list<PriceRule> */
        return $this->entityManager->getRepository(PriceRule::class)->findBy([], ['name' => 'ASC', 'id' => 'ASC']);
    }

    public function active(): array
    {
        /** @var list<PriceRule> */
        return $this->kept(fn(): mixed => $this->entityManager->getRepository(PriceRule::class)->findBy(['active' => true], ['id' => 'ASC']));
    }

    public function find(int $id): ?PriceRule
    {
        return $this->entityManager->find(PriceRule::class, $id);
    }

    public function save(PriceRule $rule): void
    {
        $this->entityManager->persist($rule);
        $this->entityManager->flush();
        $this->forget();
    }

    public function delete(PriceRule $rule): void
    {
        $this->entityManager->remove($rule);
        $this->entityManager->flush();
        $this->forget();
    }
}
