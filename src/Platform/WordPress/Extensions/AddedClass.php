<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Event\OnEvent;

/**
 * A class an add-on gave the shop (Registry::add(), design 84): what its attributes say it does, and its object, which
 * the add-on makes the first time the shop calls it and never before.
 */
final class AddedClass
{
    private ?object $made = null;

    /**
     * @param class-string $class
     * @param \Closure(): object $make
     */
    private function __construct(
        public readonly string $class,
        private readonly \Closure $make,
    ) {}

    /**
     * The handlers a class has, by its attributes.
     *
     * @param \Closure(): object $make
     *
     * @return list<AddedHandler>
     *
     * @throws \LogicException for a class that is not there, says nothing the shop reads, or says it where the shop may not call
     */
    public static function handlers(string $class, \Closure $make): array
    {
        if (!class_exists($class)) {
            throw new \LogicException(\sprintf('The class %s given to the shop does not exist.', $class));
        }
        $added = new self($class, $make);
        $handlers = [];
        foreach (new \ReflectionClass($class)->getMethods() as $method) {
            foreach ($method->getAttributes(OnEvent::class) as $attribute) {
                if (!$method->isPublic() || $method->isStatic()) {
                    throw new \LogicException(\sprintf('%s::%s() has #[OnEvent] but is not a public method of the object.', $class, $method->getName()));
                }
                $handlers[] = new AddedHandler($added, $method, $attribute->newInstance()->event, $method->isVariadic() ? \PHP_INT_MAX : $method->getNumberOfParameters());
            }
        }
        if ($handlers === []) {
            throw new \LogicException(\sprintf('The class %s given to the shop has no method with an attribute the shop reads, such as #[OnEvent].', $class));
        }

        return $handlers;
    }

    public function object(): object
    {
        if ($this->made === null) {
            $made = ($this->make)();
            if (!$made instanceof $this->class) {
                throw new \LogicException(\sprintf('The add-on made a %s for its class %s.', $made::class, $this->class));
            }
            $this->made = $made;
        }

        return $this->made;
    }
}
