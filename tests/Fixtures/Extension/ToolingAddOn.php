<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Extension\Assistant\AssistantTool;
use OrillaCart\Extension\Assistant\Tool;
use OrillaCart\Extension\Rest\Access;
use OrillaCart\Extension\Rest\Answer;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Extension\Rest\Route;

/** An add-on's class whose routes say more than who may call them: patterns, keys, answers of every kind, and the assistant. */
final class ToolingAddOn
{
    /** @var list<string> what was moved, for tests */
    public static array $moved = [];

    #[Route('GET', '/test-shop/files/{path}', Access::Anyone, patterns: ['path' => '.+'])]
    public function file(Request $request): Answer
    {
        return Answer::file("a;b\r\n", basename($request->params['path']))->withHeader('X-Addon-Lines', '1');
    }

    #[Route('GET', '/test-shop/challenge', Access::Anyone)]
    public function challenge(): Answer
    {
        return Answer::text('<token>')->withHeader('Cache-Control', 'max-age=60');
    }

    #[Route('GET', '/test-shop/onward', Access::Anyone)]
    public function onward(Request $request): Answer
    {
        return Answer::redirect(\is_string($request->query['to'] ?? null) ? $request->query['to'] : '');
    }

    #[Route('POST', '/test-shop/photos', Access::Orders)]
    public function photo(Request $request): Answer
    {
        $file = $request->files['file'] ?? null;

        return Answer::json(['name' => $file?->name, 'size' => $file?->size, 'text' => $file === null ? null : file_get_contents($file->path)], 201);
    }

    /** @return array<string, mixed> */
    #[Route('GET', '/test-shop/moves/{id}', Access::ViewOrders, patterns: ['id' => '\d+'], keys: true)]
    public function look(Request $request): array
    {
        return ['id' => (int) $request->params['id'], 'read_only' => $request->readOnly];
    }

    /** @return array<string, mixed> */
    #[Route('POST', '/test-shop/moves/{id}', Access::Orders, patterns: ['id' => '\d+'])]
    #[Tool('test_shop_move', 'Move a booking', 'Moves a booking to another day and tells the customer.', [
        'type' => 'object',
        'properties' => ['id' => ['type' => 'integer'], 'day' => ['type' => 'string']],
        'required' => ['id', 'day'],
        'additionalProperties' => false,
    ], risk: AssistantTool::CUSTOMERS, describe: 'sayMove')]
    public function move(Request $request): array
    {
        $day = \is_string($request->body['day'] ?? null) ? $request->body['day'] : '';
        self::$moved[] = $request->params['id'] . ' to ' . $day;

        return ['id' => (int) $request->params['id'], 'day' => $day];
    }

    /** @return list<string> */
    #[Route('GET', '/test-shop/days', Access::ViewOrders)]
    #[Tool('test_shop_days', 'The open days', 'Lists the days bookings can be moved to.')]
    public function days(): array
    {
        return ['Monday', 'Tuesday'];
    }

    /** @param array<string, mixed> $arguments */
    public function sayMove(array $arguments): string
    {
        return \sprintf('Moves booking %s to %s.', \is_scalar($arguments['id'] ?? null) ? $arguments['id'] : '?', \is_string($arguments['day'] ?? null) ? $arguments['day'] : '?');
    }
}
