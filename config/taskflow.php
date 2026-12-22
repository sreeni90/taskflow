<?php

return [
    /*
    | Boards refresh after every write. Optional polling checks the board
    | revision and offers a refresh when a teammate changed something. Off
    | (0) by default so low-resource hosts carry no background requests.
    */
    'poll_seconds' => (int) env('TASKFLOW_POLL_SECONDS', 0),
];
