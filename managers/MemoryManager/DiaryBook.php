<?php

/**
 * The Roleplay page's diary books: the diary entries (core_memory rows of source_type 'diary', without sent letters and
 * journal notes) of one NPC, oldest first, each dated in the Fallout calendar. Read-only; the same rows as the legacy
 * ui/diary_book.php, but a name must match one of an entry's people exactly, not as a substring.
 */
declare(strict_types=1);

namespace Synth\Managers\MemoryManager;

use Synth\Core\Entities\System\Memory;
use Synth\Managers\ContextManager\AdventureJournal;

final class DiaryBook
{
    /** A book shows at most this many entries (the newest ones). */
    public const LIMIT = 1000;

    /** Everyone with diary entries and how many, most first. @return list<array{name: string, entries: int}> */
    public function authors(): array
    {
        return array_map(static fn (array $row): array => ['name' => (string) $row['person'], 'entries' => (int) $row['entry_count']],
            Memory::diaryPeople());
    }

    /**
     * One NPC's diary, oldest first.
     *
     * @return array{npc: string, entries: list<array<string, mixed>>, truncated: bool}
     */
    public function book(string $npc): array
    {
        $npc = trim($npc);
        $wanted = mb_strtolower($npc);
        $journal = new AdventureJournal();
        $entries = [];
        foreach (Memory::diaryEntriesNaming($npc) as $row) {
            $people = array_map(static fn (string $name): string => mb_strtolower(trim($name)), explode('|', (string) ($row['people'] ?? '')));
            if (!in_array($wanted, $people, true)) {
                continue;
            }
            $entries[] = [
                'rowid' => (int) $row['rowid'],
                'topic' => (string) ($row['topic'] ?? ''),
                'text' => (string) ($row['content'] ?? ''),
                'location' => (string) ($row['location'] ?? ''),
                'date' => $journal->dateTimeOf($row['gamets'] ?? null),
                'localts' => $row['localts'] === null ? null : (int) $row['localts'],
            ];
        }
        $truncated = count($entries) > self::LIMIT;

        return ['npc' => $npc, 'entries' => array_reverse(array_slice($entries, 0, self::LIMIT)), 'truncated' => $truncated];
    }
}
