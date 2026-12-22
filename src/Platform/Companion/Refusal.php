<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Companion;

/** Why the core does not load a plugin that says it is a companion; the admin's notice says it in words (CompanionPlugins). */
enum Refusal: string
{
    /** Its manifest is not one the core reads: a broken or a tampered companion. */
    case Unreadable = 'unreadable';
    /** It was built for another minor series of the core. */
    case OtherCore = 'other-core';
    /** Another active plugin is the companion of that name. */
    case Twice = 'twice';
    /** On a network it is active on one site, not for the whole network. */
    case OneSite = 'one-site';
}
