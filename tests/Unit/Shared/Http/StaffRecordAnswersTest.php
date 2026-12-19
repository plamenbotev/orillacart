<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Http;

use OrillaCart\Catalog\Application\Dto\ProductView;
use OrillaCart\Catalog\Http\ProductPresenter;
use OrillaCart\Customers\Application\Dto\CustomerView;
use OrillaCart\Customers\Http\CustomerPresenter;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Http\OrderPresenter;
use OrillaCart\Shared\Extension\ExtensionFieldValues;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use PHPUnit\Framework\TestCase;

/**
 * A product, an order and a customer have one shape in the staff's answers (design 79, F5): a route that answers a
 * change with the record carries the extensions' fields as the route that reads it does, so a screen that keeps
 * the answer does not show them empty, and its next save does not send them empty. The customer's own routes
 * never carry them: they are the shop's.
 */
final class StaffRecordAnswersTest extends TestCase
{
    /** The record views, each with the one presenter of its kind. */
    private const array PRESENTERS = [
        ProductView::class => ProductPresenter::class,
        OrderView::class => OrderPresenter::class,
        CustomerView::class => CustomerPresenter::class,
    ];

    public function testEveryStaffRouteThatAnswersWithARecordPresentsIt(): void
    {
        $answering = 0;
        $missing = [];
        $leaking = [];
        foreach ($this->actions() as $class => $source) {
            $routes = new \ReflectionClass($class)->getAttributes(Route::class);
            $staff = array_any($routes, static fn(\ReflectionAttribute $route): bool => self::isStaff($route->newInstance()->capability));
            $parameters = $this->constructorTypes($class);
            foreach ($this->recordsAnswered($source, $parameters) as $view) {
                ++$answering;
                $presenter = self::PRESENTERS[$view];
                $presents = \in_array($presenter, $parameters, true) && str_contains($source, '->forStaff(');
                if ($staff && !$presents) {
                    $missing[] = $class;
                }
                if (!$staff && \in_array($presenter, $parameters, true)) {
                    $leaking[] = $class;
                }
            }
        }

        self::assertGreaterThan(25, $answering, 'the scan found the routes that answer with a record');
        self::assertSame([], array_values(array_unique($missing)), 'A staff route that answers with a product, order or customer presents it through its kind\'s presenter (forStaff), as the route that shows it does.');
        self::assertSame([], array_values(array_unique($leaking)), 'The customer\'s own routes do not carry the extensions\' fields.');
    }

    public function testThePresenterPutsTheRecordsExtensionFieldsOnIt(): void
    {
        $fields = new class implements ExtensionFieldValues {
            public function of(string $owner, int $id): array
            {
                return ['lead_times' => ['owner' => $owner, 'id' => $id]];
            }
        };

        $product = new ProductPresenter($fields)->forStaff(ProductView::unsaved(12, 'Lamp'));

        self::assertSame(['lead_times' => ['owner' => 'product', 'id' => 12]], $product->extensions);
    }

    private static function isStaff(string $capability): bool
    {
        return $capability === Capability::MANAGE_SHOP || str_starts_with($capability, 'orillacart_');
    }

    /**
     * @return \Generator<class-string, string> every route's action, with its source
     */
    private function actions(): \Generator
    {
        $root = \dirname(__DIR__, 4) . '/src/';
        $files = glob($root . '*/Http/*.php');
        self::assertNotFalse($files);
        foreach ($files as $file) {
            $class = 'OrillaCart\\' . str_replace('/', '\\', substr($file, \strlen($root), -\strlen('.php')));
            if (class_exists($class) && new \ReflectionClass($class)->getAttributes(Route::class) !== []) {
                yield $class => (string) file_get_contents($file);
            }
        }
    }

    /**
     * @param class-string $class
     *
     * @return array<string, string> the constructor's parameters' classes, by name
     */
    private function constructorTypes(string $class): array
    {
        $types = [];
        foreach (new \ReflectionClass($class)->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                $types[$parameter->getName()] = $type->getName();
            }
        }

        return $types;
    }

    /**
     * The record views the action's services answer it with: a call `$this->service->method(` whose method returns
     * one.
     *
     * @param array<string, string> $parameters
     *
     * @return list<class-string>
     */
    private function recordsAnswered(string $source, array $parameters): array
    {
        preg_match_all('/\$this->(\w+)->(\w+)\(/', $source, $calls, \PREG_SET_ORDER);
        $views = [];
        foreach ($calls as [, $property, $method]) {
            $service = $parameters[$property] ?? null;
            if ($service === null || !method_exists($service, $method)) {
                continue;
            }
            $returns = (string) new \ReflectionMethod($service, $method)->getReturnType();
            foreach (array_keys(self::PRESENTERS) as $view) {
                if (preg_match('/(^|[|?])\\\\?' . preg_quote($view, '/') . '($|\|)/', $returns) === 1) {
                    $views[] = $view;
                }
            }
        }

        return array_values(array_unique($views));
    }
}
