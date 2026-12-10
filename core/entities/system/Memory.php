<?php

// One row of core_memory as pages and managers see it, copied out of the mapped row so changing it never touches the database.

declare(strict_types=1);

namespace Synth\Core\Entities\System;

use Synth\Core\DbManager\Dao\MemoryDao;
use Synth\Core\Entities\Base\AbstractMemory;

/** One row of core_memory. */
final class Memory extends AbstractMemory
{
    use CopiesMappedEntity;

    /** Copies a loaded row into an untracked system object. */
    public static function fromMapped(AbstractMemory $mapped): self
    {
        return self::copyOf($mapped);
    }

    /**
     * Locks legacy memory rows for an edit and returns their editable state, in rowid order (MemoryEditor).
     *
     * @param list<int> $rowids
     * @return list<array<string, mixed>>
     */
    public static function lockEditable(array $rowids): array
    {
        return MemoryDao::current()->lockEditable($rowids);
    }

    /** Writes one row's editable state while its revision is still $expectedRevision, then refreshes its search vector. */
    public static function writeEditable(int $rowid, int $expectedRevision, string $status, ?string $summary, ?string $tags, ?string $companions): bool
    {
        $dao = MemoryDao::current();
        if (!$dao->writeEditable($rowid, $expectedRevision, $status, $summary, $tags, $companions)) {
            return false;
        }
        $dao->refreshSearchVector($rowid);

        return true;
    }
}
