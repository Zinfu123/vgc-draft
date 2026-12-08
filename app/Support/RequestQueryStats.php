<?php

namespace App\Support;

/**
 * Per-request tally of database queries, used for the Server-Timing header.
 */
final class RequestQueryStats
{
    public int $count = 0;

    public float $milliseconds = 0.0;

    public function record(float $milliseconds): void
    {
        $this->count++;
        $this->milliseconds += $milliseconds;
    }
}
