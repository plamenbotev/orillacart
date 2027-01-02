<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Application;

/**
 * What a description would tell of a call needs a right the caller lacks (#[Shows]): the call is then asked about
 * in the words of the tool and of what the caller sent, which tell them nothing new.
 */
final class NotShownToCaller extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('The description of the call tells what its caller may not see.');
    }
}
