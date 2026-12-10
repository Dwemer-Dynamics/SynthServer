<?php

// A book, magazine, holotape or terminal entry the player read, copied out of the mapped row, plus the reads and writes of
// books and companion readings (see BookDao). Each read is not stored here: it is a reading_event history row that names
// the book_id, so it follows the save timeline like any other event.

declare(strict_types=1);

namespace Synth\Core\Entities\System;

use Synth\Core\DbManager\Dao\BookDao;
use Synth\Core\Entities\Base\AbstractBook;

/** One row of core_book. */
final class Book extends AbstractBook
{
    use CopiesMappedEntity;

    // Where a text comes from: a plugin's record, or (nothing writes it yet) text written outside the game.
    public const SOURCE_GAME = 'game';
    public const SOURCE_DYNAMIC = 'dynamic';

    /**
     * Stores a plugin's text, or updates the stored copy, and returns its id. The plugin and its local form id identify it,
     * so the same text is found again whatever the load order; a terminal entry also needs its title, because one terminal
     * holds several entries.
     *
     * @param array<string, mixed> $metadata
     */
    public static function saveGameBook(string $plugin, string $baseId, string $kind, string $title, string $content,
        array $metadata, ?object $db = null): int
    {
        $key = $plugin.':'.$baseId.($kind === 'terminal' ? '#'.$title : '');

        return BookDao::current($db)->save(self::SOURCE_GAME, $key, $plugin, $baseId, $kind, $title, $content, $metadata);
    }

    /** One book, or null. */
    public static function find(int $id, ?object $db = null): ?self
    {
        $mapped = BookDao::current($db)->find($id);

        return $mapped === null ? null : self::copyOf($mapped);
    }

    /**
     * The books one NPC saw the player read in a playthrough, newest read first.
     *
     * @return list<array{id: int, kind: string, title: string}>
     */
    public static function readBy(string $playthroughId, string $npcName, int $limit, ?object $db = null): array
    {
        return BookDao::current($db)->readBy($playthroughId, '|'.str_replace('|', ' ', trim($npcName)).'|', $limit);
    }

    /**
     * The book an NPC is reading aloud in a playthrough, or null.
     *
     * @return array{session_id: string, generation: int, reader: string, book_id: int, content_sha256: string, next_offset: int}|null
     */
    public static function reading(string $playthroughId, ?object $db = null): ?array
    {
        return BookDao::current($db)->reading($playthroughId);
    }

    /** Starts or moves the reading of a playthrough. */
    public static function saveReading(string $playthroughId, string $sessionId, int $generation, string $reader, int $bookId,
        string $contentSha256, int $nextOffset, ?object $db = null): void
    {
        BookDao::current($db)->saveReading($playthroughId, $sessionId, $generation, $reader, $bookId, $contentSha256, $nextOffset);
    }

    /** Ends the reading of a playthrough. */
    public static function clearReading(string $playthroughId, ?object $db = null): void
    {
        BookDao::current($db)->clearReading($playthroughId);
    }

    public function id(): int
    {
        return (int) $this->id;
    }

    public function kind(): string
    {
        return $this->kind;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function content(): string
    {
        return $this->content;
    }
}
