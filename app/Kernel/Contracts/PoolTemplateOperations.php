<?php

namespace App\Kernel\Contracts;

interface PoolTemplateOperations
{
    /**
     * @return array<string, mixed>
     */
    public function managePageProps(): array;

    /**
     * @param  array{name: string, slug?: string|null, version_group_id?: int|null, replace?: bool, publish?: bool}  $options
     * @return array{success?: string, errors?: array<string, string>}
     */
    public function importCsv(string $absolutePath, array $options): array;

    /**
     * @param  array{name: string, slug?: string|null, version_group_id?: int|null, replace?: bool, publish?: bool}  $options
     * @return array{success?: string, errors?: array<string, string>}
     */
    public function copyFromLeague(int $leagueId, array $options): array;

    /** @return array{success?: string, errors?: array<string, string>} */
    public function setPublished(int $templateId, bool $isPublished): array;
}
