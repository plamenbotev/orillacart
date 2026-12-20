<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Forms;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Forms\Domain\FormUpload;
use OrillaCart\Forms\Domain\FormUploadRepository;
use OrillaCart\Shared\Domain\IssuedTokens;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the files shoppers send with a form does, MySQL's and the tests' alike (PLAN 1160): found by
 * the token the sender holds or by its digest, one upload to a token, what a sender sent since a moment counted, an
 * order's in the order they came, and those no order took found and counted for the clean-up.
 */
abstract class FormUploadRepositoryContract extends TestCase
{
    /** Senders no shopper is. */
    protected const string SENDER = 'contract-1160-';

    abstract protected function uploads(): FormUploadRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    /** The test's n-th order, which its uploads name: the real side makes a real one. */
    abstract protected function order(int $which = 0): int;

    public function testAnUploadIsFoundByItsTokenOrItsDigestAndATokenIsOnesOnly(): void
    {
        $token = bin2hex(random_bytes(16));
        $id = $this->saved($token, 'ann', 100, '2030-01-01 10:00:00');
        $this->forget();
        $uploads = $this->uploads();

        $found = self::kept($uploads->withToken($token));
        self::assertSame([$id, 'contract.pdf', 'application/pdf', 100, '2030-01-01 10:00:00'], [$found->id(), $found->filename(), $found->mimeType(), $found->size(), $found->createdAt()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);
        self::assertSame($id, $uploads->withTokenHash(IssuedTokens::digest($token))?->id());
        self::assertSame($id, $uploads->find($id)?->id());
        self::assertNull($uploads->withToken(bin2hex(random_bytes(16))));
        self::assertNull($uploads->withTokenHash(IssuedTokens::digest(bin2hex(random_bytes(16)))));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->saved($token, 'bob', 1, '2030-01-01 10:00:00');
    }

    public function testWhatASenderSentSinceAMomentIsCounted(): void
    {
        $this->saved(bin2hex(random_bytes(16)), 'ann', 100, '2030-01-01 09:59:59');
        $this->saved(bin2hex(random_bytes(16)), 'ann', 200, '2030-01-01 10:00:00');
        $this->saved(bin2hex(random_bytes(16)), 'ann', 400, '2030-01-01 11:00:00');
        $this->saved(bin2hex(random_bytes(16)), 'bob', 800, '2030-01-01 11:00:00');
        $this->forget();
        $uploads = $this->uploads();

        self::assertSame(600, $uploads->sentBy(self::SENDER . 'ann', new \DateTimeImmutable('2030-01-01 10:00:00 UTC')), 'from the moment on, the sender\'s only');
        self::assertSame(600, $uploads->sentBy(self::SENDER . 'ann', new \DateTimeImmutable('2030-01-01 12:00:00 Europe/Sofia')), 'the same moment in another zone');
        self::assertSame(0, $uploads->sentBy(self::SENDER . 'cid', new \DateTimeImmutable('2000-01-01 00:00:00 UTC')));
    }

    public function testAnOrdersUploadsAndThoseNoOrderTook(): void
    {
        $uploads = $this->uploads();
        $order = $this->order();
        $other = $this->order(1);
        $old = $this->saved(bin2hex(random_bytes(16)), 'ann', 1, '2030-01-01 08:00:00');
        $new = $this->saved(bin2hex(random_bytes(16)), 'ann', 2, '2030-01-01 12:00:00');
        $heldLong = $this->saved(bin2hex(random_bytes(16)), 'ann', 4, '2030-01-01 08:00:00', heldAt: '2030-01-01 09:00:00');
        $heldNow = $this->saved(bin2hex(random_bytes(16)), 'ann', 8, '2030-01-01 08:00:00', heldAt: '2030-01-01 11:00:00');
        $first = $this->saved(bin2hex(random_bytes(16)), 'ann', 16, '2030-01-01 08:00:00', $order);
        $second = $this->saved(bin2hex(random_bytes(16)), 'ann', 32, '2030-01-01 08:00:00', $order);
        $this->saved(bin2hex(random_bytes(16)), 'ann', 64, '2030-01-01 08:00:00', $other);
        $this->forget();

        self::assertSame([$first, $second], self::ids($uploads->ofOrder($order)), 'in the order they came');
        $untaken = $this->own($uploads->untakenBefore(new \DateTimeImmutable('2030-01-01 10:00:00 UTC'), new \DateTimeImmutable('2030-01-01 10:00:00 UTC'), 1000));
        self::assertSame([$old, $heldLong], $untaken, 'sent before and never in a cart, or last held before; in the order they came');
        self::assertSame([], array_intersect([$new, $heldNow], $untaken), 'not one sent since, nor one held since');

        $taken = self::kept($uploads->find($old));
        $taken->takenBy($order);
        $back = self::kept($uploads->find($second));
        $back->givenBack(new \DateTimeImmutable('2030-01-01 13:00:00 UTC'));
        $this->inTransaction(static function () use ($uploads, $taken, $back): void {
            $uploads->save($taken);
            $uploads->save($back);
        });
        $this->forget();
        self::assertSame([$old, $first], self::ids($uploads->ofOrder($order)));
        self::assertSame(self::kept($uploads->find($second))->heldAt()?->getTimestamp(), new \DateTimeImmutable('2030-01-01 13:00:00 UTC')->getTimestamp(), 'given back, held again');

        $this->inTransaction(static fn() => $uploads->remove(self::kept($uploads->find($first))));
        $this->forget();
        self::assertNull($uploads->find($first));
    }

    /**
     * The sizes of what no order took (those in carts or not) and of what no cart or order took: a site may hold
     * others', so the test counts what its own add.
     */
    public function testTheBytesNoOrderTookAreCounted(): void
    {
        $uploads = $this->uploads();
        $untaken = $uploads->untakenBytes();
        $unordered = $uploads->unorderedBytes();
        $this->saved(bin2hex(random_bytes(16)), 'ann', 1, '2030-01-01 08:00:00');
        $this->saved(bin2hex(random_bytes(16)), 'ann', 2, '2030-01-01 08:00:00', heldAt: '2030-01-01 09:00:00');
        $this->saved(bin2hex(random_bytes(16)), 'ann', 4, '2030-01-01 08:00:00', $this->order());
        $this->forget();

        self::assertSame([$untaken + 1, $unordered + 3], [$uploads->untakenBytes(), $uploads->unorderedBytes()]);
    }

    /** An upload is saved and removed in one of the shop's transactions only, as the real store flushes. */
    public function testAWriteNeedsATransaction(): void
    {
        $uploads = $this->uploads();
        $kept = self::kept($uploads->find($this->saved(bin2hex(random_bytes(16)), 'ann', 1, '2030-01-01 08:00:00')));
        $outside = bin2hex(random_bytes(16));
        $refused = 0;
        foreach ([static fn() => $uploads->save(new FormUpload($outside, 'k', 'f.pdf', 'application/pdf', 1, new \DateTimeImmutable('2030-01-01 08:00:00 UTC'), self::SENDER . 'ann')), static fn() => $uploads->remove($kept)] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }
        $this->forget();

        self::assertSame(2, $refused, 'a save and a remove outside a transaction are refused');
        self::assertNull($this->uploads()->withToken($outside), 'the refused save kept nothing');
        self::assertNotNull($this->uploads()->find($kept->id()), 'the refused remove took nothing away');
    }

    /** @return int the upload's id */
    private function saved(#[\SensitiveParameter] string $token, string $sender, int $size, string $sent, ?int $order = null, ?string $heldAt = null): int
    {
        $uploads = $this->uploads();
        $upload = new FormUpload($token, 'contract/' . $token, 'contract.pdf', 'application/pdf', $size, new \DateTimeImmutable($sent . ' UTC'), self::SENDER . $sender);
        if ($heldAt !== null) {
            $upload->hold(new \DateTimeImmutable($heldAt . ' UTC'));
        }
        if ($order !== null) {
            $upload->takenBy($order);
        }
        $this->inTransaction(static fn() => $uploads->save($upload));

        return $upload->id();
    }

    /**
     * @param list<FormUpload> $uploads
     *
     * @return list<int>
     */
    private static function ids(array $uploads): array
    {
        return array_map(static fn(FormUpload $upload): int => $upload->id(), $uploads);
    }

    /**
     * @param list<FormUpload> $uploads
     *
     * @return list<int> the ids of the test's own, in the order given
     */
    private function own(array $uploads): array
    {
        return self::ids(array_values(array_filter($uploads, static fn(FormUpload $upload): bool => str_starts_with($upload->storageKey(), 'contract/'))));
    }

    private static function kept(?FormUpload $found): FormUpload
    {
        self::assertNotNull($found, 'saved, and found');

        return $found;
    }
}
