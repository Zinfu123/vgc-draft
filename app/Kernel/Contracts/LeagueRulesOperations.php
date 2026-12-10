<?php

namespace App\Kernel\Contracts;

interface LeagueRulesOperations
{
    /**
     * Props for the league's Rules tab, which anyone signed in can read.
     *
     * @return array<string, mixed>
     */
    public function rulesPageProps(int $leagueId): array;

    /**
     * Props for the commissioner's rules editor.
     *
     * @return array<string, mixed>
     */
    public function adminPageProps(int $leagueId, int $userId): array;

    /**
     * Create (no section id) or update a commissioner-written section or note.
     *
     * @param  array{title?: string|null, body: string, attached_to?: string|null}  $data
     */
    public function saveSection(int $leagueId, ?int $sectionId, array $data): void;

    public function deleteSection(int $leagueId, int $sectionId): void;

    /**
     * Move a section one place up or down among the league's sections.
     */
    public function moveSection(int $leagueId, int $sectionId, string $direction): void;

    /**
     * Record the current rules as a new version, returning its number.
     */
    public function publish(int $leagueId, int $userId, ?string $note, bool $postToDiscord): int;

    /**
     * The newest published version number, or null when the league has never published rules.
     */
    public function latestVersionNumber(int $leagueId): ?int;
}
