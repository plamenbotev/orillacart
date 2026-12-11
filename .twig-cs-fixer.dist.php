<?php

declare(strict_types=1);

/**
 * How the Twig templates are written: `vendor/bin/twig-cs-fixer lint`, as bin/check and CI run it.
 */

use TwigCsFixer\Config\Config;
use TwigCsFixer\File\Finder;
use TwigCsFixer\Rules\Function\IncludeFunctionRule;
use TwigCsFixer\Ruleset\Ruleset;
use TwigCsFixer\Standard\TwigCsFixer;

$ruleset = new Ruleset();
$ruleset->addStandard(new TwigCsFixer());
// The templates use the include tag, which the sandbox's allow-list and the nesting budget know.
$ruleset->removeRule(IncludeFunctionRule::class);

$config = new Config();
$config->setRuleset($ruleset);
$config->setFinder(new Finder()->in(__DIR__ . '/templates'));
$config->setCacheFile(__DIR__ . '/var/twig-cs-fixer.cache');

return $config;
