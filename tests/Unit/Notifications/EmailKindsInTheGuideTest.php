<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Application\Messages\EmailMessages;
use PHPUnit\Framework\TestCase;

/** The add-on guide names every kind of email an add-on's filter may be given. */
final class EmailKindsInTheGuideTest extends TestCase
{
    public function testEveryKindIsNamed(): void
    {
        self::assertSame(1, preg_match('/^## Emails and templates$(.*?)^- `orillacart_email_headers`/ms', (string) file_get_contents(__DIR__ . '/../../../docs/extensions.md'), $section));
        $missing = [];
        foreach (EmailMessages::all() as $message) {
            if (!str_contains($section[1], "`{$message->kind}`")) {
                $missing[] = $message->kind;
            }
        }

        self::assertSame([], array_values(array_unique($missing)), 'name them in docs/extensions.md, with whether they are about an order');
    }
}
