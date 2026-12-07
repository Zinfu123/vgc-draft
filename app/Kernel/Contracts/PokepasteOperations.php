<?php

namespace App\Kernel\Contracts;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

interface PokepasteOperations
{
    /**
     * Props for the pokepaste page. Aborts with 404/403 when the paste is not viewable.
     *
     * @return array<string, mixed>
     */
    public function showPageProps(string $publicId, ?int $userId, bool $forceView, bool $forceEdit): array;

    /**
     * @param  array<int, array<string, mixed>>  $slots
     */
    public function updatePaste(string $publicId, array $slots, bool $detailsVisible): RedirectResponse;

    public function updateDetailsVisible(string $publicId, bool $detailsVisible): RedirectResponse;

    public function parsePaste(string $publicId, string $paste): JsonResponse;
}
