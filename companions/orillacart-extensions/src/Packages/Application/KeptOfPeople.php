<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCartExtensions\Scripting\Application\ExtensionDeclarations;
use OrillaCartExtensions\Scripting\Domain\Parser;
use OrillaCartExtensions\Scripting\Domain\SyntaxError;

/**
 * What an extension's scripts say it keeps of people, which every one has to say before it runs: `on person_erased
 * fn(event)` forgets it, and `on person_erased nothing` says there is nothing.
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

        return match (true) {
            array_any($declarations, ExtensionDeclarations::forgets(...)) => self::Something,
            array_any($declarations, ExtensionDeclarations::keepsNothing(...)) => self::Nothing,
            default => self::NotSaid,
        };
    }
}
