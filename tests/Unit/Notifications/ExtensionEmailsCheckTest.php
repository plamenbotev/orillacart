<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Application\ExtensionEmails;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** An add-on may ask whether the shop would take an email before it writes one: told as sending it would be. */
final class ExtensionEmailsCheckTest extends TestCase
{
    /** @return iterable<string, array{string, string, string, 3?: ?string}> */
    public static function refused(): iterable
    {
        yield 'no address' => ['not-an-address', 'Hi', ''];
        yield 'no subject' => ['ada@shop.example', " \n", ''];
        yield 'too long a body' => ['ada@shop.example', 'Hi', str_repeat('x', ExtensionEmails::MAX_BODY + 1)];
        yield 'no address to reply to' => ['ada@shop.example', 'Hi', '', 'Ada'];
    }

    #[DataProvider('refused')]
    public function testOneTheShopWouldRefuseIsRefused(string $to, string $subject, string $html, ?string $replyTo = null): void
    {
        $this->expectException(\InvalidArgumentException::class);
        self::emails()->check($to, $subject, $html, $replyTo);
    }

    public function testOneItWouldSendIsNot(): void
    {
        $this->expectNotToPerformAssertions();
        self::emails()->check(' ada@shop.example ', "Hi\n there", '<p>Hi</p>', 'desk@shop.example');
    }

    /** Checking writes and sends nothing, so it needs none of what sending does. */
    private static function emails(): ExtensionEmails
    {
        return new \ReflectionClass(ExtensionEmails::class)->newInstanceWithoutConstructor();
    }
}
