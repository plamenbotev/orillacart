<?php

declare(strict_types=1);

namespace OrillaCart\Records\Domain;

use OrillaCart\Shared\Domain\RuleViolation;

/** A record was changed or deleted since the copy a change was made from: the change is not written over it. */
final class RecordChanged extends RuleViolation {}
