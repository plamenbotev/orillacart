<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Privacy;

use OrillaCart\Shared\Privacy\HeldEmail;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What is forgotten for an erased person is what holds their email, whole and in any form, and nobody else's. */
final class HeldEmailTest extends TestCase
{
    /** @return iterable<string, array{string, string, bool}> */
    public static function texts(): iterable
    {
        yield 'as written' => ['{"email":"ann@x.com"}', 'ann@x.com', true];
        yield 'another case' => ['Sent to ANN@X.com.', 'ann@x.com', true];
        yield 'at the end of a sentence' => ['No mailbox for ann@x.com.', 'ann@x.com', true];
        yield 'inside a longer name' => ['{"email":"joann@x.com"}', 'ann@x.com', false];
        yield 'inside a longer domain' => ['{"email":"ann@x.com.au"}', 'ann@x.com', false];
        yield 'after a dot of a longer name' => ['mary.ann@x.com', 'ann@x.com', false];
        yield 'as JSON writes a letter' => ['{"email":"josé@x.com"}', 'josé@x.com', true];
        yield 'as JSON writes it, in another case' => ['{"email":"JOSÉ@x.com"}', 'josé@x.com', true];
        yield 'as JSON writes a slash' => ['{"email":"a\/b@x.com"}', 'a/b@x.com', true];
        yield 'JSON inside JSON' => ['{"body":"{\"email\":\"jos\\\\u00e9@x.com\"}"}', 'josé@x.com', true];
        yield 'in a URL' => ['{"url":"https://crm.test/?email=ann%2Bshop%40x.com&x=1"}', 'ann+shop@x.com', true];
        yield 'another\'s in a URL' => ['?email=joann%40x.com', 'ann@x.com', false];
        yield 'a wildcard is a character' => ['aXb@x.com', 'a_b@x.com', false];
        yield 'no email' => ['{"email":"ann@x.com"}', ' ', false];
        yield 'bytes that are no text' => ["\xff ann@x.com \xfe", 'ann@x.com', true];
    }

    #[DataProvider('texts')]
    public function testATextHoldsTheEmailWholeInAnyForm(string $text, string $email, bool $held): void
    {
        self::assertSame($held, HeldEmail::in($text, $email));
    }

    public function testTheRowsWorthReadingAreChosenByWhatNoFormWritesDifferently(): void
    {
        self::assertSame(['%shop%', '%example%'], HeldEmail::likes('Ann+Shop@Example.com'));
        self::assertSame(['%jos%', '%com%'], HeldEmail::likes('josé@x.com'));
        self::assertSame(['%fr%'], HeldEmail::likes('é@x.fr'), 'a name with no plain letter chooses by the domain alone');
        self::assertSame([], HeldEmail::likes(' '));
    }
}
