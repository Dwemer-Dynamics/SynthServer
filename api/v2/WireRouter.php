<?php

namespace Synth\Api\V2;

// v2 native dialogue routes over the validated wire event. Explicit routes only: capability alone never selects
// native dialogue, and unmarked typed text stays on the legacy pipeline. synth_api_v2_route() in routes.php forwards here.
final class WireRouter
{
    public static function route(array $event): ?string
    {
        if (($event['protocol_version'] ?? null) !== 2) return null;
        if (($event['type'] ?? '') === 'speech_receipt') return 'speech_receipt';
        if (($event['type'] ?? '') === 'location_catalog') return 'location_catalog';
        if (($event['type'] ?? '') === 'save_created') return 'save_created';
        if (in_array($event['type'] ?? '', \Synth\Managers\NpcRegistration\RuntimeActorWire::TYPES, true)) return 'runtime_actor';
        if (in_array($event['type'] ?? '', ['narrator_command', 'narrator_turn', 'narrator_receipt'], true)) return 'narrator';
        if (in_array($event['type'] ?? '', ['note_read', 'note_share'], true)) return 'note';
        if (($event['type'] ?? '') === 'input_text' && is_array($event['payload'] ?? null)
            && ($event['payload']['intent'] ?? null) === 'conversation') return 'conversation';
        return null;
    }
}
