<?php

namespace App\Support\TaskFlow;

use RuntimeException;

/**
 * The board, or a card's details, changed after the page was loaded. Nothing
 * was written. Shown as 409 with a refresh and a retry action.
 */
class StaleBoard extends RuntimeException
{
    public function __construct(public readonly int $currentRevision, string $message = 'Someone else changed this board after you opened it. Nothing was moved.')
    {
        parent::__construct($message);
    }
}
