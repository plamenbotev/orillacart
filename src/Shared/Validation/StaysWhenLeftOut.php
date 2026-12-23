<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Validation;

/**
 * A command's field that keeps what is saved when it is left out, where every other field left out is set to its
 * default. The assistant's tools read it to tell the owner what a call changes: a field left out of a save resets
 * what was there, unless it says this.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER | \Attribute::TARGET_PROPERTY)]
final readonly class StaysWhenLeftOut {}
