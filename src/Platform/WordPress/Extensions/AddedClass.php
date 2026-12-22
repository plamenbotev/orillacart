<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Assistant\Tool;
use OrillaCart\Extension\Background\Every;
use OrillaCart\Extension\Background\Job;
use OrillaCart\Extension\Event\Asked;
use OrillaCart\Extension\Event\OnAddOnEvent;
use OrillaCart\Extension\Event\OnEvent;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Extension\Rest\Route;
use OrillaCart\Shared\Domain\Event\AddOnEvent;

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
     * Adds what the class does, by its attributes, to what is registered.
     *
     * @param \Closure(): object $make
     * @param \Closure(string, list<mixed>): void $later puts one of the background calls in the queue, with its arguments
     *
     * @throws \LogicException for a class that is not there, says nothing the shop reads, or says it wrongly
     */
    public static function read(string $class, \Closure $make, RegisteredParts $parts, \Closure $later): void
    {
        if (!class_exists($class)) {
            throw new \LogicException(\sprintf('The class %s given to the shop does not exist.', $class));
        }
        if (isset($parts->classes[$class])) {
            throw new \LogicException(\sprintf('The class %s was given to the shop already.', $class));
        }
        $added = new self($class, $make);
        $found = false;
        foreach (new \ReflectionClass($class)->getMethods() as $reflected) {
            $method = new AddedMethod($added, $reflected);
            if ($reflected->getAttributes(Tool::class) !== [] && \count($reflected->getAttributes(Route::class)) !== 1) {
                throw new \LogicException(\sprintf('%s() is a tool of the assistant\'s, so it answers one route, no more and no fewer.', $method->name()));
            }
            foreach ([OnEvent::class, OnAddOnEvent::class, Asked::class, Job::class, Every::class, Route::class] as $kind) {
                foreach ($reflected->getAttributes($kind) as $attribute) {
                    if (!$reflected->isPublic() || $reflected->isStatic()) {
                        throw new \LogicException(\sprintf('%s() has an attribute the shop reads but is not a public method of the object.', $method->name()));
                    }
                    $found = true;
                    self::add($attribute->newInstance(), $method, $reflected, $parts, $later);
                }
            }
        }
        if (!$found) {
            throw new \LogicException(\sprintf('The class %s given to the shop has no method with an attribute the shop reads, such as #[OnEvent].', $class));
        }
        $parts->classes[$class] = true;
    }

    /** @param \Closure(string, list<mixed>): void $later */
    private static function add(OnEvent|OnAddOnEvent|Asked|Job|Every|Route $says, AddedMethod $method, \ReflectionMethod $reflected, RegisteredParts $parts, \Closure $later): void
    {
        if ($says instanceof Route) {
            $tool = ($reflected->getAttributes(Tool::class)[0] ?? null)?->newInstance();
            AddedRoute::add($says, static fn(Request $request): mixed => $method->call([$request]), $method->name() . '()', $tool, self::describing($tool, $method), $parts);

            return;
        }
        if ($says instanceof Asked) {
            $answer = $reflected->getReturnType();
            // Refused here: a method that answers nothing would let everything pass, one that wants more would stop it all.
            if (!$answer instanceof \ReflectionNamedType || $answer->getName() !== 'string' || !$answer->allowsNull() || $reflected->getNumberOfRequiredParameters() > 1) {
                throw new \LogicException(\sprintf('%s() is asked before a change: it takes one id and returns ?string, null for yes or why not.', $method->name()));
            }
            $parts->asked[$says->question->value][] = $method;

            return;
        }
        if ($says instanceof OnEvent || $says instanceof OnAddOnEvent) {
            if ($says instanceof OnAddOnEvent && $says->event !== OnAddOnEvent::ANY && !WordPressExtensions::isId($says->event)) {
                throw new \LogicException(\sprintf('%s() hears of the event "%s", a name no add-on\'s event can have.', $method->name(), $says->event));
            }
            $event = $says instanceof OnEvent ? $says->event->value : AddOnEvent::PREFIX . $says->event;
            $call = 'event:' . $event . ':' . $method->name();
            $parts->handlers[] = new AddedHandler($method, $event, $says->background ? static fn(array $values) => $later($call, array_values($values)) : null);
            if (!$says->background) {
                return;
            }
        } elseif ($says instanceof Job) {
            $call = AddOnJobs::callOf($says->name);
            if (!WordPressExtensions::isId($says->name)) {
                throw new \LogicException(\sprintf('The job "%s" of %s() is not named in lowercase letters, digits and underscores, up to 40.', $says->name, $method->name()));
            }
            if (isset($parts->calls[$call])) {
                // Not one left out: what this add-on then pushed would run the other's.
                throw new \LogicException(\sprintf('The job "%s" of %s() has the name of %s().', $says->name, $method->name(), $parts->calls[$call]->name()));
            }
            $unknown = array_diff($says->shows, $method->parameters());
            if ($unknown !== []) {
                throw new \LogicException(\sprintf('The job "%s" shows "%s", which %s() does not take.', $says->name, implode('", "', $unknown), $method->name()));
            }
            $parts->jobs[$call] = $says;
        } else {
            if ($reflected->getNumberOfRequiredParameters() > 0) {
                throw new \LogicException(\sprintf('%s() runs on a schedule, which gives it no arguments.', $method->name()));
            }
            $call = 'every:' . $says->interval->value . ':' . $method->name();
            $parts->schedules[$call] = $says->interval;
        }
        $parts->calls[$call] = $method;
    }

    /**
     * @return (\Closure(array<string, mixed>): mixed)|null
     *
     * @throws \LogicException when the class has no such method
     */
    private static function describing(?Tool $tool, AddedMethod $method): ?\Closure
    {
        $describe = $tool?->describe;
        if (!\is_string($describe)) {
            return $describe;
        }
        $says = $method->sibling($describe) ?? throw new \LogicException(\sprintf('%s() says that %s() describes its calls, which is no public method of the class that takes the arguments.', $method->name(), $describe));

        return static fn(array $arguments): mixed => $says->call([$arguments]);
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
