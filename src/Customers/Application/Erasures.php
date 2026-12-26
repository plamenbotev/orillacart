<?php

declare(strict_types=1);

namespace OrillaCart\Customers\Application;

use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Privacy\AskedBeforeErasing;
use Psr\Clock\ClockInterface;

/**
 * A person's erasure from start to end (design 94): every add-on forgets them first, and only then does the shop. It is a
 * job (FinishErasure), done once all have. Whoever asks for it waits for its first try, made at once; the job is there
 * before that and is taken back when it succeeds, so one that failed, or was cut off, is tried again without anybody asking.
 */
final readonly class Erasures
{
    /** Longer than the first try takes, which would otherwise be made twice at once. */
    private const string FIRST_RETRY = '+10 minutes';

    public function __construct(
        private PersonalData $data,
        private AskedBeforeErasing $addOns,
        private Jobs $jobs,
        private ClockInterface $clock,
    ) {}

    /**
     * A page of it; the first asks the add-ons.
     *
     * @return array{removed: bool, retained: bool, messages: list<string>, done: bool}
     *
     * @throws RuleViolation when an add-on did not forget the person: nothing of the shop's own was erased
     */
    public function erase(string $email, int $page): array
    {
        $key = FinishErasure::keyOf($email);
        if ($page === 1) {
            $this->jobs->pushUnlessQueued(FinishErasure::TYPE, ['email' => $email], $key, $this->clock->now()->modify(self::FIRST_RETRY));
            $this->addOns->eraseFirst($email);
        }
        $result = $this->data->erase($email, $page);
        if ($result['done']) {
            $this->jobs->cancel(FinishErasure::TYPE, $key);
        }

        return $result;
    }
}
