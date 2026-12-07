<?php

namespace App\Kernel\Contracts;

interface SeasonWrapUpOperations
{
    /**
     * Find regular-season leagues whose sets are all reported and close them out:
     * leagues without playoffs are finalized, leagues with playoffs are seeded
     * from standings, get a generated bracket, and move to the Playoffs phase.
     *
     * @return array<int, string> outcome message keyed by league id
     */
    public function wrapUpCompletedSeasons(): array;
}
