# ContextManager

`Synth\Managers\ContextManager\ContextManager` builds the bounded turn context: situation, heard history,
latest diary and quest knowledge.

## Actor condition

Turn context helpers beside it.

- `ActorConditionValidator` validates the optional v2 `actor_states[].actor_condition` object
  (capability `context.actor_condition`, acknowledged by init status `actor_condition: true`). It is called
  from the protocol ingress hook in `managers/ListenerManager/Native/synth_ingress.php`.
- `ConditionProjector` turns the player's and the exact responder's snapshot rows into one bounded condition
  line: radiation tier, addictions, active chems and effects, crippled limbs, low health and power armor.
  Low health and power armor come from the existing `health_percent` and `in_power_armor` fields, so a client
  without the capability still gets them.

Rules: rows match by exact form, origin plugin and playthrough, never a name; names are untrusted, normalised to
64 characters, deduplicated case-insensitively and capped; the line is at most 700 characters. Nothing is stored
and there are no tables. The general setting `CONDITION_CONTEXT_ENABLED` (default on) removes the line.
See `protocol/v2/README.md` for the wire shape.

## WorldEvent and WorldEventHistory

`WorldEvent` validates the optional v2 `context.world_events` list (capability `context.world_events`, acknowledged by
init status `world_events: true`) and writes each event's prompt sentence. `WorldEventHistory` stores one history row
per event inside context admission. See `docs/WORLD-EVENTS.md`.

## NpcPerception

What the responding NPC can see from where it stands, as `<in_sight>` in its prompt (chevo's `VisionManager/NpcPerception`,
text scan only). When a v2 reply is built for a placed NPC (never the player or the narrator), it asks the game's
`actor.perception` read over the game RPC channel (`managers/GameRpc`; flat clients only) with the request's game-read
budget and at most 600 ms. The answer must name exactly that NPC and playthrough; each tag is checked against the closed
shape (kind, bearing, height, distance, flags) and a broken one is dropped, which marks the scan partial. Names lose control
and markup characters and are cut to 80 characters; they are shown as labels, never instructions.

A live scan is stored as the NPC's newest (`core_npc_perception`, one row per playthrough, form ID and lower-case plugin,
migration `Version20261209210000`). When the live read fails, the stored scan is shown while it is from the same session and
at most 60 seconds old, and is checked again first. Any failure shows nothing. The section lists at most 24 tags, nearest
first, with Fallout 4 distances in metres (70 units per metre). Nothing goes to history or memory. There is no setting yet.

## NpcActionOutcomes

Reads the responding NPC's recent action receipts (`core_action_receipt`, see `managers/ActionsManager/README.md`) for
the request's own session and writes them as `<action_outcomes>` in its next prompt: the last 10 minutes, at most 4,
oldest first, closed codes only, never the game's detail text. Nothing is written to history or memory.
