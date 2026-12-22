<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use OrillaCart\Platform\Http\RouteDocumentation;
use OrillaCartExtensions\Tests\Fixtures\OwnServices;
use PHPUnit\Framework\TestCase;

/**
 * Every staff route names the right of its work (design 78). One that names none is a full manager's alone, which
 * is safe but divides nothing: such routes are the few listed here, each for its reason.
 */
final class RouteRightsTest extends TestCase
{
    /** What only a full manager does: it reaches across every right at once. */
    private const array WHOLE_SHOP = [
        'GET /change-log' => 'what everyone sent to every route, customers\' details among it',
        'DELETE /test-data' => 'removes orders and customers together',
        'GET /sample-data' => 'with the two below',
        'POST /sample-data' => 'makes products, customers and orders',
        'DELETE /sample-data' => 'removes them',
        'GET /settings-archive' => 'every setting of the shop in one file',
        'PUT /settings-archive' => 'replaces every setting',
        'GET /staff-roles' => 'who may do what in the shop, with the four below',
        'POST /staff-roles' => 'makes a role',
        'PUT /staff-roles/{slug}' => 'changes what a role may do',
        'DELETE /staff-roles/{slug}' => 'removes a role',
        'POST /staff-roles/{slug}/restore' => 'puts a shipped role back',
    ];

    /**
     * Reads that take the right to change: what they show is what the work's changers alone may see. Each says why.
     */
    private const array SEEN_BY_CHANGERS = [
        'GET /addons/extensions/{id}/recordings' => 'what an extension\'s runs touched: customers\' data, the shop\'s answers, what it was given',
        'GET /addons/extensions/{id}/recordings/{recording}' => 'the same, whole',
        'GET /addons/extensions/{id}/runs' => 'its runs\' log lines, which may quote what the runs were given',
        'GET /addons/extensions/{id}/data' => 'the records it keeps, customers\' among them',
    ];

    public function testOnlyTheListedRoutesAreAFullManagersAlone(): void
    {
        $whole = [];
        foreach (RouteDocumentation::ofPlugin(\dirname(__DIR__, 3), OwnServices::routes(...))->routes() as $route) {
            if ($route['access'] === 'full shop managers only') {
                $whole[] = "{$route['method']} {$route['path']}";
            }
        }

        self::assertEqualsCanonicalizing(array_keys(self::WHOLE_SHOP), $whole, 'A staff route names the right of its work (Capability), or is listed here with why it takes the whole shop.');
    }

    public function testLookingNeverAsksForTheRightToChange(): void
    {
        $seenByChangers = [];
        foreach (RouteDocumentation::ofPlugin(\dirname(__DIR__, 3), OwnServices::routes(...))->routes() as $route) {
            if ($route['method'] === 'GET') {
                if (isset(self::SEEN_BY_CHANGERS["GET {$route['path']}"])) {
                    $seenByChangers[] = "GET {$route['path']}";
                    self::assertStringContainsString('may change', $route['access'], "GET {$route['path']} is listed as seen by changers alone");

                    continue;
                }
                self::assertStringNotContainsString('may change', $route['access'], "GET {$route['path']} asks for a right to change: name its right for looking, or list it in SEEN_BY_CHANGERS with why.");
                self::assertStringNotContainsString('give money back', $route['access'], "GET {$route['path']}");
            }
        }
        self::assertEqualsCanonicalizing(array_keys(self::SEEN_BY_CHANGERS), $seenByChangers, 'every one listed is a route');
    }
}
