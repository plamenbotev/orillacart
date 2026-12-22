<?php

declare(strict_types=1);

namespace OrillaCart\Records\Domain;

use OrillaCart\Shared\Domain\RuleViolation;

/** What an add-on asked of its records cannot be done: a product that is not there, a filter that is no date. */
final class RecordRefused extends RuleViolation {}
