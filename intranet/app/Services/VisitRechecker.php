<?php

namespace App\Services;

/**
 * Re-reads HIMPRO 251 after a successful 254 write to confirm that the visit and
 * queue really appeared (workflow_plan.md step O). Read-only.
 */
class VisitRechecker
{
    /** @return array<int, array{visit:array, queues:array}> */
    public function visits(string $hn): array
    {
        return Hospital::visits($hn);
    }
}
