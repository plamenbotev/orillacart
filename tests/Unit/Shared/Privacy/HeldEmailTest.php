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
        yield 'after the plus of a longer name' => ['{"email":"mary+ann@x.com"}', 'ann@x.com', false];
        yield 'a longer name in a form body' => ['email=mary%2Bann%40x.com', 'ann@x.com', false];
        yield 'after a plus that is a space in a form body' => ['note=write+to+ann%40x.com', 'ann@x.com', true];
        yield 'after an apostrophe HTML wrote' => ['o&#039;brien@x.com', 'brien@x.com', false];
        yield 'as a mail body writes it' => ['To: ann=40x.com', 'ann@x.com', true];
        yield 'after a line break in JSON three deep' => ['"\"\\\"Contact:\\\\\\\\nann@x.com\\\"\""', 'ann@x.com', true];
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
        yield 'after a line break, as JSON writes it' => ['{"note":"Contact:\\nann@x.com"}', 'ann@x.com', true];
        yield 'after a tab, as JSON writes it' => ['{"row":"Ann\\tann@x.com"}', 'ann@x.com', true];
        yield 'after a line break, JSON inside JSON' => ['{"body":"{\\"note\\":\\"Contact:\\\\nann@x.com\\"}"}', 'ann@x.com', true];
        yield 'in a form\'s body' => ['note=write+to+ann%40x.com', 'ann@x.com', true];
        yield 'in a URL written twice over' => ['next=%2Fthanks%3Femail%3Dann%2540x.com', 'ann@x.com', true];
        yield 'as HTML writes it' => ['<a href="mailto:ann&#64;x.com">', 'ann@x.com', true];
        yield 'in quotes' => ["No mailbox for 'ann@x.com'", 'ann@x.com', true];
        yield 'after a name and an apostrophe' => ['{"email":"o\'brien@x.com"}', 'brien@x.com', false];
        yield 'after a name and an apostrophe, in a URL' => ['?email=o%27brien%40x.com', 'brien@x.com', false];
        yield 'after an equals sign' => ['email=ann@x.com', 'ann@x.com', true];
        yield 'no email' => ['{"email":"ann@x.com"}', ' ', false];
        yield 'an apostrophe as an entity with zeros' => ['o&#0039;brien@x.com', 'brien@x.com', false];
        yield 'an apostrophe as a hexadecimal entity with zeros' => ['o&#x0027;brien@x.com', 'brien@x.com', false];
        yield 'an apostrophe behind a backslash' => ["o\\'brien@x.com", 'brien@x.com', false];
        yield 'an apostrophe doubled, as SQL writes it' => ["o''brien@x.com", 'brien@x.com', false];
        yield 'a plain address beside a form\'s field' => ['from=bob%40y.org&note=write to mary+ann@x.com', 'ann@x.com', false];
        yield 'quoted right after a letter' => ["IS'ann@x.com'", 'ann@x.com', true];
        yield 'an email that is no text' => ["a \xffann@x.com b", "\xffann@x.com", true];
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
