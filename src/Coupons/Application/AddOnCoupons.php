<?php

declare(strict_types=1);

namespace OrillaCart\Coupons\Application;

use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Extension\Marketing\Coupons;
use OrillaCart\Extension\Marketing\Discount;
use OrillaCart\Extension\Marketing\MadeCoupon;
use OrillaCart\Extension\Marketing\NewCoupon;
use OrillaCart\Shared\Domain\ReadableCode;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Validation\CommandChecks;

/** Coupons as add-ons make them: with a code of the shop's making, and marked as whose they are. */
final readonly class AddOnCoupons implements Coupons
{
    /** Of 32 characters: a million million thousand codes, too many to try. */
    private const int CODE_LENGTH = 10;

    public function __construct(private CouponService $coupons, private CommandChecks $checks) {}

    public function create(NewCoupon $coupon): MadeCoupon
    {
        if (preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._:-]{0,63}\z/u', $coupon->madeBy) !== 1) {
            throw new \InvalidArgumentException('Say which add-on makes the coupon, in up to 64 letters, digits, spaces, dots, dashes, underscores and colons.');
        }
        if ($coupon->prefix !== '' && preg_match('/^[A-Za-z0-9][A-Za-z0-9-]{0,19}\z/', $coupon->prefix) !== 1) {
            throw new \InvalidArgumentException('A code begins with up to 20 letters, digits and dashes.');
        }
        $command = new SaveCoupon(
            ($coupon->prefix === '' ? '' : $coupon->prefix . '-') . ReadableCode::random(self::CODE_LENGTH),
            $coupon->discount->value,
            $coupon->discount === Discount::FreeShipping ? '0' : $coupon->amount,
            $coupon->description,
            endsAt: $coupon->endsAt?->format(\DATE_ATOM),
            minSubtotal: $coupon->minSubtotal,
            productIds: $coupon->productIds,
            categoryIds: $coupon->categoryIds,
            excludeSaleItems: $coupon->excludeSaleItems,
            combines: $coupon->combines,
            usageLimit: $coupon->uses,
            firstOrderOnly: $coupon->firstOrderOnly,
            groupIds: $coupon->groupIds,
        );
        $this->checks->check($command);
        try {
            $made = $this->coupons->create($command, $coupon->madeBy);
        } catch (RuleViolation $e) {
            throw new \InvalidArgumentException($e->getMessage(), 0, $e);
        }

        return new MadeCoupon($made->id, $made->code);
    }

    public function withdraw(string $madeBy, int $id): bool
    {
        return $this->coupons->withdraw($id, $madeBy);
    }
}
