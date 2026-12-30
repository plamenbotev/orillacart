<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Coupons;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Coupons\Domain\Coupon;
use OrillaCart\Coupons\Domain\CouponKind;
use OrillaCart\Coupons\Domain\CouponRepository;
use OrillaCart\Coupons\Domain\CouponTerms;
use OrillaCart\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of coupons does, MySQL's and the tests' alike (PLAN 1160): a code is found and kept unique as
 * the database's _ci collation compares it, lists come in the order callers show them, and a locked read needs a
 * transaction. The codes all start with ZZCT, which no shop's own coupon does, so the database's side can tell its
 * own from the site's.
 */
abstract class CouponRepositoryContract extends TestCase
{
    abstract protected function coupons(): CouponRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    public function testACodeIsFoundAsTheDatabaseComparesIt(): void
    {
        $coupons = $this->coupons();
        $cafe = $this->saved(new Coupon(self::terms('ZZCTCAFÉ')));

        self::assertSame(['ZZCTCAFÉ'], array_keys($coupons->findByCodes(['ZZCTCAFÉ'])), 'by its code');
        self::assertSame(['ZZCTCAFÉ'], array_keys($coupons->findByCodes(['ZZCTCAFE'])), 'accents aside, as _ci compares: keyed by the code kept');
        self::assertSame($cafe->id(), $coupons->findByCodes(['zzctcafé'])['ZZCTCAFÉ']->id(), 'letter case aside');
        self::assertSame([], $coupons->findByCodes(['ZZCTNONE']), 'none of that code');
        self::assertSame([], $coupons->findByCodes([]), 'nothing asked for');
        self::assertSame($cafe->id(), $coupons->find($cafe->id())?->id());
        self::assertNull($coupons->find(2_147_483_000), 'a coupon that is not there');
    }

    public function testTwoCouponsNeverShareACode(): void
    {
        $this->saved(new Coupon(self::terms('ZZCTTWICE')));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->saved(new Coupon(self::terms('ZZCTTWÍCE')));
    }

    public function testALockedReadNeedsATransaction(): void
    {
        $coupons = $this->coupons();
        $this->saved(new Coupon(self::terms('ZZCTLOCK')));

        $locked = $this->inTransaction(static fn(): array => $coupons->findByCodes(['ZZCTLOCK'], true));
        self::assertIsArray($locked);
        self::assertSame(['ZZCTLOCK'], array_keys($locked), 'locked in one');
        self::assertSame([], $coupons->findByCodes([], true), 'nothing to lock, nothing asked');
        $this->expectException(\Throwable::class);
        $coupons->findByCodes(['ZZCTLOCK'], true);
    }

    /** A coupon is saved and deleted in one of the shop's transactions only, as the real store flushes (PLAN 1171). */
    public function testAWriteNeedsATransaction(): void
    {
        $coupons = $this->coupons();
        $kept = $this->saved(new Coupon(self::terms('ZZCTWRITE')));
        $id = $kept->id();
        $refused = 0;
        foreach ([static fn() => $coupons->save(new Coupon(self::terms('ZZCTOUTSIDE'))), static fn() => $coupons->delete($kept)] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }

        self::assertSame(2, $refused, 'a save and a delete outside a transaction are refused');
        self::assertSame([], $coupons->findByCodes(['ZZCTOUTSIDE']), 'the refused save kept nothing');
        self::assertSame($id, $coupons->findByCodes(['ZZCTWRITE'])['ZZCTWRITE']->id(), 'the refused delete took nothing away');
    }

    public function testTheSearchFindsCodesAndDescriptionsNewestFirst(): void
    {
        $coupons = $this->coupons();
        $first = $this->saved(new Coupon(self::terms('ZZCTSPRING', 'Zzct the Garden sale')));
        $second = $this->saved(new Coupon(self::terms('ZZCTSUMMER', 'zzct the beach')));
        $automatic = $this->saved(new Coupon(self::terms('ZZCTAUTO', 'Zzct the garden, automatic'), true));

        [$found, $count] = $coupons->search('zzct', 1, 10);
        self::assertSame([$second->id(), $first->id()], self::ids($found), 'codes, newest first, automatic ones apart');
        self::assertSame(2, $count);
        [$found, $count] = $coupons->search(' GARDEN ', 1, 10);
        self::assertContains($first->id(), self::ids($found), 'by the description, letter case aside, the space around left out');
        self::assertNotContains($second->id(), self::ids($found));
        [$found] = $coupons->search('zzct', 2, 1);
        self::assertSame([$first->id()], self::ids($found), 'the second page');
        [$found, $count] = $coupons->search('zzct', 1, 10, true);
        self::assertSame([[$automatic->id()], 1], [self::ids($found), $count], 'the automatic ones');
        [$found] = $coupons->search('zz%ct', 1, 10);
        self::assertSame([], self::ids($found), 'a wildcard is a character searched for');
    }

    public function testThoseAddOnsMadeAreFoundByASearchAlone(): void
    {
        $coupons = $this->coupons();
        [, $before] = $coupons->search(null, 1, 1);
        $own = $this->saved(new Coupon(self::terms('ZZCTOWN')));
        $made = $this->saved(new Coupon(self::terms('ZZCTMADE'), madeBy: 'Loyalty'));

        [$listed, $count] = $coupons->search(null, 1, 100);
        self::assertSame($before + 1, $count);
        self::assertSame([$own->id()], array_values(array_intersect([$own->id(), $made->id()], self::ids($listed))));
        self::assertSame([$made->id()], self::ids($coupons->search('zzctmade', 1, 10)[0]));
        self::assertSame(['Loyalty', null], [$coupons->find($made->id())?->madeBy(), $coupons->find($own->id())?->madeBy()]);
    }

    public function testTheAutomaticAndAdvertisedOnesComeOldestFirstWhileSwitchedOn(): void
    {
        $coupons = $this->coupons();
        $old = $this->saved(new Coupon(self::terms('ZZCTOLD', 'Old'), true));
        $off = $this->saved(new Coupon(self::terms('ZZCTOFF', 'Off', active: false), true));
        $new = $this->saved(new Coupon(self::terms('ZZCTNEW', 'New'), true));
        $told = $this->saved(new Coupon(self::terms('ZZCTTOLD'), false, true));
        $this->saved(new Coupon(self::terms('ZZCTHIDDEN')));

        self::assertSame(['ZZCTOLD', 'ZZCTNEW'], self::own($coupons->automaticCodes()));
        self::assertSame([$old->id(), $new->id()], self::ids(self::ownCoupons($coupons->automatic())));
        self::assertSame([$old->id(), $new->id(), $told->id()], self::ids(self::ownCoupons($coupons->advertised())), 'automatic ones are told of unless asked not to; codes only when asked');
        self::assertNotContains($off->id(), self::ids($coupons->advertised()));
    }

    public function testCodesAreReadByIdWithoutTheGoneOnes(): void
    {
        $coupons = $this->coupons();
        $kept = $this->saved(new Coupon(self::terms('ZZCTKEPT', firstOrderOnly: true)));
        $gone = $this->saved(new Coupon(self::terms('ZZCTGONE', firstOrderOnly: true)));
        $other = $this->saved(new Coupon(self::terms('ZZCTOTHER')));
        $goneId = $gone->id();
        $this->inTransaction(static fn() => $coupons->delete($gone));

        self::assertSame([$kept->id() => 'ZZCTKEPT'], $coupons->codesOf([$kept->id(), $goneId, $kept->id(), 2_147_483_000]));
        self::assertSame([], $coupons->codesOf([]));
        self::assertNull($coupons->find($goneId), 'deleted');
        self::assertNotContains($goneId, $coupons->firstOrderOnlyIds());
        self::assertContains($kept->id(), $coupons->firstOrderOnlyIds());
        self::assertNotContains($other->id(), $coupons->firstOrderOnlyIds());
    }

    private function saved(Coupon $coupon): Coupon
    {
        $coupons = $this->coupons();
        $this->inTransaction(static fn() => $coupons->save($coupon));

        return $coupon;
    }

    private static function terms(string $code, string $description = '', bool $active = true, bool $firstOrderOnly = false): CouponTerms
    {
        return new CouponTerms($code, CouponKind::Percent, Money::of('10'), $description, active: $active, firstOrderOnly: $firstOrderOnly);
    }

    /**
     * @param list<Coupon> $coupons
     *
     * @return list<int>
     */
    private static function ids(array $coupons): array
    {
        return array_map(static fn(Coupon $coupon): int => $coupon->id(), $coupons);
    }

    /**
     * @param list<string> $codes
     *
     * @return list<string> this contract's
     */
    private static function own(array $codes): array
    {
        return array_values(array_filter($codes, static fn(string $code): bool => str_starts_with($code, 'ZZCT')));
    }

    /**
     * @param list<Coupon> $coupons
     *
     * @return list<Coupon> this contract's
     */
    private static function ownCoupons(array $coupons): array
    {
        return array_values(array_filter($coupons, static fn(Coupon $coupon): bool => str_starts_with($coupon->code(), 'ZZCT')));
    }
}
