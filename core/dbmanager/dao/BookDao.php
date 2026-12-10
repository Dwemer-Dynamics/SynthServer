<?php

// Reads and writes books (core_book) and the one book an NPC is reading aloud per playthrough (core_companion_reading).
// Writes are parameterized DBAL on the caller's session, so storing a book inside context admission joins its transaction,
// and the same book sent twice is stored once thanks to the unique (source, source_key) index.

declare(strict_types=1);

namespace Synth\Core\DbManager\Dao;

use Doctrine\DBAL\ParameterType;
use Synth\Core\Entities\Base\AbstractBook;

/** Stores and finds books and companion readings. */
final class BookDao
{
    use UsesEntityManager;

    // An existing row is rewritten only when the game sent something new, so updated_at stays meaningful.
    private const UPSERT_SQL = "INSERT INTO public.core_book (source, source_key, plugin, base_id, kind, title, content, metadata)
        VALUES (:source, :sourceKey, :plugin, :baseId, :kind, :title, :content, CAST(:metadata AS jsonb))
        ON CONFLICT (source, source_key) DO UPDATE SET plugin = EXCLUDED.plugin, base_id = EXCLUDED.base_id,
            kind = EXCLUDED.kind, title = EXCLUDED.title, content = EXCLUDED.content, metadata = EXCLUDED.metadata, updated_at = now()
        WHERE (core_book.kind, core_book.title, core_book.content, core_book.metadata)
            IS DISTINCT FROM (EXCLUDED.kind, EXCLUDED.title, EXCLUDED.content, EXCLUDED.metadata)
        RETURNING id";

    /** One book by id, or null. */
    public function find(int $id): ?AbstractBook
    {
        return $this->fresh()->find(AbstractBook::class, $id);
    }

    /**
     * Stores a book, or brings the stored copy up to date, and returns its id. An unchanged book is not rewritten; its id is
     * then read back, because the insert returns nothing when it did not write.
     *
     * @param array<string, mixed> $metadata
     */
    public function save(string $source, string $sourceKey, ?string $plugin, ?string $baseId, string $kind, string $title,
        string $content, array $metadata): int
    {
        $parameters = ['source' => $source, 'sourceKey' => $sourceKey];
        $id = $this->connection()->fetchOne(self::UPSERT_SQL, $parameters + ['plugin' => $plugin, 'baseId' => $baseId,
            'kind' => $kind, 'title' => $title, 'content' => $content,
            'metadata' => json_encode((object) $metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        if ($id === false) {
            $id = $this->connection()->fetchOne(
                'SELECT id FROM public.core_book WHERE source = :source AND source_key = :sourceKey', $parameters);
        }

        return (int) $id;
    }

    /**
     * The books one NPC saw the player read in a playthrough, newest read first, at most $limit: the book ids of the
     * reading_event history rows whose people token is that NPC alone (the rows that NPC may recall). Reads only.
     *
     * @return list<array{id: int, kind: string, title: string}>
     */
    public function readBy(string $playthroughId, string $people, int $limit): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            "SELECT b.id, b.kind, b.title FROM (
                SELECT ((h.event_payload->>'party')::jsonb->>'book_id')::bigint AS book_id, max(h.id) AS newest
                  FROM public.core_history_event h
                 WHERE h.playthrough_id = :playthrough AND h.event_payload->>'type' = 'reading_event'
                   AND h.event_payload->>'people' = :people AND (h.event_payload->>'party')::jsonb->>'book_id' IS NOT NULL
                 GROUP BY 1) r
              JOIN public.core_book b ON b.id = r.book_id
             ORDER BY r.newest DESC LIMIT :limit",
            ['playthrough' => $playthroughId, 'people' => $people, 'limit' => max(1, min(64, $limit))],
            ['limit' => ParameterType::INTEGER]
        );

        return array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'kind' => (string) $row['kind'],
            'title' => (string) $row['title']], $rows);
    }

    /**
     * The reading of a playthrough, or null.
     *
     * @return array{session_id: string, generation: int, reader: string, book_id: int, content_sha256: string, next_offset: int}|null
     */
    public function reading(string $playthroughId): ?array
    {
        $row = $this->connection()->fetchAssociative(
            'SELECT session_id, generation, reader, book_id, content_sha256, next_offset FROM public.core_companion_reading
              WHERE playthrough_id = ?', [$playthroughId]);

        return $row === false ? null : ['session_id' => (string) $row['session_id'], 'generation' => (int) $row['generation'],
            'reader' => (string) $row['reader'], 'book_id' => (int) $row['book_id'],
            'content_sha256' => (string) $row['content_sha256'], 'next_offset' => (int) $row['next_offset']];
    }

    /** Starts or moves the reading of a playthrough; one reading per playthrough, so a new one replaces the old. */
    public function saveReading(string $playthroughId, string $sessionId, int $generation, string $reader, int $bookId,
        string $contentSha256, int $nextOffset): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO public.core_companion_reading (playthrough_id, session_id, generation, reader, book_id, content_sha256, next_offset)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (playthrough_id) DO UPDATE SET session_id = EXCLUDED.session_id, generation = EXCLUDED.generation,
                 reader = EXCLUDED.reader, book_id = EXCLUDED.book_id, content_sha256 = EXCLUDED.content_sha256,
                 next_offset = EXCLUDED.next_offset, updated_at = now()',
            [$playthroughId, $sessionId, $generation, $reader, $bookId, $contentSha256, $nextOffset]);
    }

    /** Ends the reading of a playthrough. */
    public function clearReading(string $playthroughId): void
    {
        $this->connection()->executeStatement('DELETE FROM public.core_companion_reading WHERE playthrough_id = ?', [$playthroughId]);
    }
}
