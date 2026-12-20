<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\EmailNotWritten;
use OrillaCart\Notifications\Application\LetterOutcome;
use OrillaCart\Tests\Fixtures\Notifications\SentMail;
use PHPUnit\Framework\TestCase;

/** A mail job's letter: not written is not tried again, refused is, sent is done (PLAN 1219). */
final class LetterOutcomeTest extends TestCase
{
    public function testWhatALetterComesTo(): void
    {
        $mail = new SentMail();
        $letter = static fn(): Email => new Email('ada@example.com', 'Hi', '<p>Hi</p>', 'Hi', 'Shop', 'shop@shop.dev', null, 'test');

        self::assertNull(LetterOutcome::of($letter, $mail, 'refused'));
        self::assertCount(1, $mail->emails);

        $broken = LetterOutcome::of(static fn(): Email => throw new EmailNotWritten('The template has an error.'), $mail, 'refused');
        self::assertNotNull($broken);
        self::assertSame('The template has an error.', $broken->error);
        self::assertFalse($broken->isRetry(), 'it would fail the same way');

        $mail->accepts = false;
        $refused = LetterOutcome::of($letter, $mail, 'The link was not sent: the mail system refused it.');
        self::assertNotNull($refused);
        self::assertTrue($refused->isRetry());
        self::assertSame('The link was not sent: the mail system refused it.', $refused->error);
    }
}
