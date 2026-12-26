<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCartExtensions\Scripting\Domain\Ast\Declaration;
use OrillaCartExtensions\Scripting\Domain\Parser;
use OrillaCartExtensions\Scripting\Domain\SyntaxError;

/**
 * What an extension's scripts say it keeps of people, which every one has to say before it runs: `on person_erased
 * fn(event)` forgets it, and `on person_erased fn()`, which is not told who it was, says there is nothing.
 */
enum KeptOfPeople
{
    case Something;
    case Nothing;
    case NotSaid;

    public const string EVENT = 'person_erased';

    /** Scripts that do not read may keep something. */
    public static function in(string $source): self
    {
        try {
            $declarations = Parser::parse($source)->declarations;
        } catch (SyntaxError) {
            return self::Something;
        }
        $handler = array_find($declarations, self::isErasure(...))?->handler;

        return match (true) {
            $handler === null => self::NotSaid,
            $handler->params === [] => self::Nothing,
            default => self::Something,
        };
    }

    public static function isErasure(Declaration $declaration): bool
    {
        return $declaration->kind === 'on' && ($declaration->words[0] ?? null) === self::EVENT;
    }
}
