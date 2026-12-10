<?php

/**
 * Deletes Event Log lines from the Roleplay page and undoes those deletes.
 *
 * A delete removes the chosen events (by rowid, or the newest 5 to 100) from core_context_event and keeps them, in the same
 * statement, as one core_event_removal row. Undo puts them back with their own rowids; a rowid taken again in the
 * meantime is skipped and reported. Removals are kept 30 days; each delete purges older ones. Memories, diaries and
 * relationship changes made from a deleted event stay as they are.
 */
declare(strict_types=1);

namespace Synth\Managers\ContextManager;

use Synth\Core\Entities\System\EventRemoval;

final class EventLogEdits
{
    public const MAX_EVENTS = 200;
    public const LATEST = [5, 10, 20, 50, 100];

    /**
     * @param string $channel 'web' or 'cli', recorded with each removal.
     */
    public function __construct(private readonly string $channel = 'web', private readonly ?string $remoteAddr = null)
    {
        if (!in_array($channel, ['web', 'cli'], true)) {
            throw new \InvalidArgumentException('Unknown edit channel.');
        }
    }

    /**
     * Deletes the given events, or the newest $latest. Events that no longer exist are counted as absent.
     *
     * @param list<mixed> $ids
     * @return array{removal_id: ?int, deleted: int, absent: int}
     * @throws EventEditRefused When neither a valid id list nor an allowed latest count is given.
     */
    public function delete(array $ids, ?int $latest): array
    {
        if ($latest !== null) {
            if ($ids !== [] || !in_array($latest, self::LATEST, true)) {
                throw new EventEditRefused(EventEditRefused::INVALID, 'Send either event ids or latest: 5, 10, 20, 50 or 100.');
            }
            $rowids = EventRemoval::latestRowids($latest);
        } else {
            $rowids = [];
            foreach ($ids as $id) {
                $value = is_int($id) ? $id : (is_string($id) && preg_match('/\A[1-9][0-9]{0,17}\z/', $id) === 1 ? (int) $id : 0);
                if ($value < 1) {
                    throw new EventEditRefused(EventEditRefused::INVALID, 'Event ids must be positive whole numbers.');
                }
                $rowids[$value] = $value;
            }
            $rowids = array_values($rowids);
            if ($rowids === [] || count($rowids) > self::MAX_EVENTS) {
                throw new EventEditRefused(EventEditRefused::INVALID, 'Choose from 1 to ' . self::MAX_EVENTS . ' events.');
            }
        }
        if ($rowids === []) {
            return ['removal_id' => null, 'deleted' => 0, 'absent' => 0];
        }

        EventRemoval::purgeExpired();
        $removal = EventRemoval::removeAndArchive($rowids, $this->channel, $this->remoteAddr);

        return ['removal_id' => $removal['id'] ?? null, 'deleted' => $removal['count'] ?? 0, 'absent' => count($rowids) - ($removal['count'] ?? 0)];
    }

    /**
     * Puts one removal's events back.
     *
     * @return array{restored: int, skipped: int}
     * @throws EventEditRefused When the removal is unknown, already undone or older than 30 days.
     */
    public function undo(int $removalId): array
    {
        if ($removalId < 1) {
            throw new EventEditRefused(EventEditRefused::INVALID, 'Name the delete to undo.');
        }
        $result = EventRemoval::restore($removalId);
        if ($result['found'] === 0) {
            throw match (EventRemoval::refusal($removalId)) {
                'restored' => new EventEditRefused(EventEditRefused::ALREADY_UNDONE, 'This delete was already undone.'),
                'expired' => new EventEditRefused(EventEditRefused::ALREADY_UNDONE, 'This delete is older than 30 days and can no longer be undone.'),
                default => new EventEditRefused(EventEditRefused::NOT_FOUND, 'No such delete.'),
            };
        }
        return ['restored' => $result['restored'], 'skipped' => max(0, $result['total'] - $result['restored'])];
    }

    /** The newest 20 deletes of the last 30 days. @return list<array<string, mixed>> */
    public function recent(): array
    {
        return EventRemoval::recent(20);
    }
}
