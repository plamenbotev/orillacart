<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Shared\Extension\Registrant;
use Psr\Log\LoggerInterface;

/** The add-ons' registry with no shop behind it: only the parts of the shop a test names, by the constructor's names for them. */
final class LoneRegistry
{
    /**
     * @param iterable<Registrant> $registrants
     * @param iterable<PaymentGateway> $gateways
     * @param \Closure(): mixed ...$parts
     */
    public static function with(LoggerInterface $logger, iterable $registrants = [], iterable $gateways = [], \Closure ...$parts): WordPressExtensions
    {
        $given = ['builtInGateways' => $gateways, 'logger' => $logger, 'registrants' => $registrants] + $parts;
        foreach (new \ReflectionMethod(WordPressExtensions::class, '__construct')->getParameters() as $parameter) {
            $name = $parameter->getName();
            $given[$name] ??= static fn(): never => throw new \LogicException(\sprintf('This test\'s registry has no %s.', $name));
        }

        return new \ReflectionClass(WordPressExtensions::class)->newInstanceArgs($given);
    }
}
