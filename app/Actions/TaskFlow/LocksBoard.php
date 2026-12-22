<?php

namespace App\Actions\TaskFlow;

use App\Models\Board;
use App\Support\TaskFlow\StaleBoard;

/**
 * Structural changes lock the board row first, so moves, new cards and
 * column changes on one board run one at a time and agree on the revision.
 */
trait LocksBoard
{
    protected function lockBoard(Board $board, ?int $expectedRevision = null): Board
    {
        $locked = Board::query()->whereKey($board->getKey())->lockForUpdate()->firstOrFail();

        if ($expectedRevision !== null && $locked->revision !== $expectedRevision) {
            throw new StaleBoard($locked->revision);
        }

        return $locked;
    }

    protected function bump(Board $board): void
    {
        Board::query()->whereKey($board->getKey())->increment('revision');
        $board->revision++;
    }
}
