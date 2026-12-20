<?php

declare(strict_types=1);

namespace OrillaCart\Audit\Application;

use OrillaCart\Audit\Application\Dto\ChangeLogPageView;
use OrillaCart\Audit\Application\Dto\ChangeLogQuery;
use OrillaCart\Audit\Application\Dto\ChangeRecordView;
use OrillaCart\Audit\Application\Dto\RecordedChange;
use OrillaCart\Audit\Domain\ChangeRecord;
use OrillaCart\Audit\Domain\ChangeRecordRepository;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shared\Security\SecretKeys;
use OrillaCart\Shared\Users\UserNames;
use Psr\Clock\ClockInterface;

/**
 * The shop's change log: each change a shop manager made through the shop's API, kept for KEEP_DAYS. What was
 * sent is kept as sent, but for secrets, which are blanked out: settings declared secret by the gateway, shipping
 * method or extension the change was for, keys named as secrets (SecretKeys), and in a map of `settings` every
 * setting the request did not declare plain, as one not declared could be a secret.
 */
final readonly class ChangeLog
{
    public const int KEEP_DAYS = 365;
    private const int MOST_BYTES = 8000;

    public function __construct(
        private ChangeRecordRepository $records,
        private UserNames $users,
        private ClockInterface $clock,
        private Transactions $transactions,
    ) {}

    public function record(RecordedChange $change): void
    {
        [$userId, $method, $route, $path, $via, $keyName] = [$change->userId, $change->method, $change->route, $change->path, $change->via, $change->keyName];
        $values = self::blank($change->values);
        $encoded = json_encode($values);
        if ($encoded === false || \strlen($encoded) > self::MOST_BYTES) {
            $values = ['_' => 'Too long to keep.'];
        }
        $name = $userId === null ? '' : ($this->users->names([$userId])[$userId] ?? '');
        $area = explode('/', trim($route, '/'))[0] ?? '';
        $record = new ChangeRecord($userId, mb_substr($name, 0, 100), mb_substr($area, 0, 64), mb_substr("{$method} {$route}", 0, 200), mb_substr($path, 0, 255), $values, $this->clock->now(), $via, $keyName === null ? null : mb_substr($keyName, 0, 100));
        $this->transactions->run(function () use ($record): void {
            $this->records->save($record);
        });
    }

    public function page(ChangeLogQuery $query): ChangeLogPageView
    {
        [$records, $total] = $this->records->search($query->area, $query->userId, ($query->page - 1) * $query->perPage, $query->perPage);

        return new ChangeLogPageView(
            array_map(ChangeRecordView::of(...), $records),
            $total,
            $query->page,
            max(1, (int) ceil($total / $query->perPage)),
            $this->records->areas(),
        );
    }

    /**
     * A privacy request erased someone: what was sent about them goes from the records made on their order or
     * account, and from those that mention their email. Who changed what, and when, stays.
     *
     * @param list<string> $paths the routes of what was theirs: "/orders/12", "/customers/3"
     *
     * @return int how many records were changed
     */
    public function forget(array $paths, ?string $email = null): int
    {
        // In the eraser's transaction where there is one; in its own where a caller has none (PLAN 1190).
        return $this->transactions->run(fn(): int => $this->records->replaceValues($paths, $email, ['_' => 'Erased, as a privacy request asked.']));
    }

    /** @return int how many records older than KEEP_DAYS went */
    public function forgetOld(): int
    {
        return $this->transactions->run(fn(): int => $this->records->removeOlderThan($this->clock->now()->modify('-' . self::KEEP_DAYS . ' days')));
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function blank(array $values, bool $settings = false): array
    {
        return SecretKeys::blanked($values, $settings);
    }
}
