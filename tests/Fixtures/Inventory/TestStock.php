<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Inventory;

use OrillaCart\Inventory\Application\Dto\ChangeStockLevel;
use OrillaCart\Inventory\Application\Dto\SetStockLevel;
use OrillaCart\Inventory\Application\Dto\SetStockLevels;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Inventory\Application\Dto\StockNote;
use OrillaCart\Inventory\Application\Dto\StockView;
use OrillaCart\Inventory\Application\StockService;

/** The stock a test starts from. */
final class TestStock
{
    /** The item's levels are those given, whatever they were: a stockroom not named holds none of it. */
    public static function set(StockService $stock, StockItemRef $ref, SetStockLevels $levels, StockNote $note = new StockNote()): StockView
    {
        $changes = array_map(static fn(SetStockLevel $level): ChangeStockLevel => new ChangeStockLevel($ref->kind, $ref->id, $level->stockroomId, $level->quantity), $levels->levels);
        $named = array_column($levels->levels, 'stockroomId');
        foreach ($stock->stock($ref)->levels as $level) {
            if (!\in_array($level->stockroomId, $named, true)) {
                $changes[] = new ChangeStockLevel($ref->kind, $ref->id, $level->stockroomId, null);
            }
        }
        $stock->changeLevels($changes, $note, overwrite: true);

        return $stock->stock($ref);
    }
}
