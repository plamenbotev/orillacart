<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Registry;
use OrillaCart\Platform\WordPress\Extensions\AddOnListeners;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Platform\WordPress\HookRegistrar;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;

/** The add-ons' registry with no shop behind it: only the parts of the shop a test names, by the constructor's names for them. */
final class LoneRegistry
{
    /**
     * @param iterable<Registrant|\Closure(Registry): void> $registrants
     * @param iterable<PaymentGateway> $gateways
     * @param \Closure(): mixed ...$parts
     */
    public static function with(LoggerInterface $logger, iterable $registrants = [], iterable $gateways = [], \Closure ...$parts): WordPressExtensions
    {
        $given = ['builtInGateways' => $gateways, 'logger' => $logger, 'besides' => array_map(static fn(Registrant|\Closure $registrant): \Closure => $registrant instanceof Registrant ? $registrant->register(...) : $registrant, [...$registrants])] + $parts;
        /** @var list<WordPressExtensions> $made */
        $made = [];
        $given['hooks'] ??= static function () use (&$made): HookRegistrar {
            return self::hooks(static fn(): WordPressExtensions => $made[0]);
        };
        foreach (new \ReflectionMethod(WordPressExtensions::class, '__construct')->getParameters() as $parameter) {
            $name = $parameter->getName();
            $given[$name] ??= static fn(): never => throw new \LogicException(\sprintf('This test\'s registry has no %s.', $name));
        }

        return $made[] = new \ReflectionClass(WordPressExtensions::class)->newInstanceArgs($given);
    }

    /**
     * What puts the registry's handlers on WordPress's actions: for the site the process is on when it is made.
     *
     * @param \Closure(): WordPressExtensions $registry
     */
    public static function hooks(\Closure $registry): HookRegistrar
    {
        return new HookRegistrar([], new ServiceLocator([AddOnListeners::class => static fn(): AddOnListeners => new AddOnListeners($registry())]));
    }
}
