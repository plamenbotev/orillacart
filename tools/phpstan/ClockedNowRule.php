<?php

declare(strict_types=1);

namespace OrillaCart\Tools\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\New_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * "Now" is the shop's clock's (design 79, "Time", PLAN 1192): `time()`, `new \DateTimeImmutable()`, `gmdate('…')`
 * without a moment and their kin read the server's time, which a test cannot move and a store compares with
 * moments the clock wrote. A class that needs now takes the clock (Psr\Clock\ClockInterface) in its constructor.
 *
 * How long something took (`microtime(true)` against itself) is not a moment and stays allowed. So does the code
 * that runs before the container that holds the clock is made (the plugin's start and its upgrades) and the
 * logger, which every class, the clock's own users too, may call: they are named in ALLOWED, each with why.
 *
 * @implements Rule<Node\Expr>
 */
final class ClockedNowRule implements Rule
{
    /** Functions that read now: always. */
    private const array NOW = ['time', 'current_time', 'current_datetime', 'date_create', 'date_create_immutable'];
    /** Functions that read now when they are given no moment: the moment is their second argument. */
    private const array NOW_WITHOUT_MOMENT = ['date', 'gmdate', 'wp_date', 'date_i18n', 'idate'];
    private const array DATES = ['datetimeimmutable', 'datetime'];

    /** Files that may read the server's time, ending as their path ends. */
    private const array ALLOWED = [
        // Run before the container (and its clock) is made, or while none can be: the plugin's start and upgrades.
        '/src/Platform/WordPress/Plugin.php',
        '/src/Platform/WordPress/Upgrades/SiteUpgrades.php',
        '/src/Platform/WordPress/Upgrades/NetworkUpgrades.php',
        // Called by every class, and stamps its lines with the moment they are written down.
        '/src/Platform/WordPress/Logging/ShopLogger.php',
    ];

    public function getNodeType(): string
    {
        return Node\Expr::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $file = $scope->getFile();
        // The starter plugin is another company's: the shop's clock is not in the public API, and WordPress has its own.
        if (!str_contains($file, '/src/') || str_contains($file, '/examples/') || array_any(self::ALLOWED, static fn(string $allowed): bool => str_ends_with($file, $allowed))) {
            return [];
        }
        if (!$this->readsNow($node, $scope)) {
            return [];
        }

        return [
            RuleErrorBuilder::message('Now is the shop\'s clock\'s: take Psr\Clock\ClockInterface in the constructor and ask $clock->now(), so a test can move it and a store compares moments of one clock.')
                ->identifier('orillacart.serverNow')
                ->build(),
        ];
    }

    private function readsNow(Node $node, Scope $scope): bool
    {
        if ($node instanceof FuncCall && $node->name instanceof Node\Name) {
            $name = strtolower($node->name->toString());
            $arguments = $node->getArgs();

            return \in_array($name, self::NOW, true) && !(str_starts_with($name, 'date_create') && $arguments !== [] && !self::isNow($arguments[0]->value))
                || \in_array($name, self::NOW_WITHOUT_MOMENT, true) && \count($arguments) < 2;
        }
        if ($node instanceof New_ && $node->class instanceof Node\Name && \in_array(strtolower($scope->resolveName($node->class)), self::DATES, true)) {
            $arguments = $node->getArgs();

            return $arguments === [] || self::isNow($arguments[0]->value);
        }

        return false;
    }

    private static function isNow(Node\Expr $text): bool
    {
        return $text instanceof Node\Scalar\String_ && \in_array(strtolower(trim($text->value)), ['', 'now', 'today'], true);
    }
}
