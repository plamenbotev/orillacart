<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Application;

/**
 * The shop would refuse the call whatever the owner said: thrown while saying what it would do (CallDescription), so
 * the assistant is told what to correct and the owner is not asked for nothing.
 */
final class CallRefused extends \DomainException {}
