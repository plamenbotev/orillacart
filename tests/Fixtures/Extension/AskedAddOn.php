<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Extension\Event\Asked;
use OrillaCart\Extension\Event\Question;

/** An add-on's class with a say before the shop's changes: yes to everything, until a test gives it another answer. */
final class AskedAddOn
{
    /** @var (\Closure(int): ?string)|null */
    public static ?\Closure $answer = null;
    /** @var list<string> what it was asked, since the test emptied it */
    public static array $asked = [];

    public static function forget(): void
    {
        self::$answer = null;
        self::$asked = [];
    }

    #[Asked(Question::PlaceOrder)]
    public function mayPlace(int $order): ?string
    {
        return self::say(Question::PlaceOrder, $order);
    }

    #[Asked(Question::DeleteOrder)]
    public function mayDelete(int $order): ?string
    {
        return self::say(Question::DeleteOrder, $order);
    }

    #[Asked(Question::CancelOrder)]
    public function mayCancel(int $order): ?string
    {
        return self::say(Question::CancelOrder, $order);
    }

    #[Asked(Question::DeleteProduct)]
    public function mayDeleteProduct(int $product): ?string
    {
        return self::say(Question::DeleteProduct, $product);
    }

    private static function say(Question $question, int $id): ?string
    {
        self::$asked[] = "{$question->value} {$id}";

        return self::$answer === null ? null : (self::$answer)($id);
    }
}
