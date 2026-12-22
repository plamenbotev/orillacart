<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Domain;

/**
 * A limit the host holds was reached: the run used up its steps, time, memory or calls, or the shop's limit across
 * runs (LimitReached). Never Catchable: a script's `try` does not see it, and the run is stopped (design 79).
 */
class BudgetExceeded extends \RuntimeException {}
