<?php

// One row of core_npc as pages and managers see it, copied out of the mapped row so changing it never touches the database.

declare(strict_types=1);

namespace Synth\Core\Entities\System;

use Synth\Core\DbManager\Dao\NpcDao;
use Synth\Core\Entities\Base\AbstractNpc;

/** One row of core_npc. */
final class Npc extends AbstractNpc
{
    use CopiesMappedEntity;

    /** Copies a loaded row into an untracked system object. */
    public static function fromMapped(AbstractNpc $mapped): self
    {
        return self::copyOf($mapped);
    }

    /**
     * Removes a legacy NPC's middle-term digest so the legacy middleterm pass rebuilds it; returns the row id and the removed digest
     * (JSON text or null), or null when no legacy row has this name (MemorySync).
     *
     * @return array{id: int|string, digest: ?string}|null
     */
    public static function takeLegacyMiddletermDigest(string $npcName): ?array
    {
        return NpcDao::current()->takeLegacyMiddletermDigest($npcName);
    }

    /** Whether an NPC has this name, ignoring case (the Narrator page keeps the narrator's name apart). */
    public static function nameExists(string $name): bool
    {
        return NpcDao::current()->rowByNameIgnoreCase($name) !== null;
    }
}
