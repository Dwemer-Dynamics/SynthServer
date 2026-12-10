# BookManager

Owns what the player reads (protocol v2 `context.reading_events`): the bounded title and text of a
book, magazine, terminal entry or holotape (paper notes are never captured), the stored books, and
companion reading aloud. Client side: the SYNTH repository's
`docs/design/READING-EVENTS.md`. Schema: `protocol/v2/schemas/reading-event.schema.json`.

## Public methods

- `ReadingEvent::validate()` checks a `payload.reading_event` against the closed contract.
- `ReadingEvent::isOffered()` and `isAllowedOn()` say whether an init or an event may use it (v2, flat,
  capability listed).
- `ReadingEvent::describe()` writes the prompt sentence, quoting the text as game content.
- `ReadingHistory::persist()` stores the text once in `core_book` and writes one `reading_event` row in the
  existing observation timeline, naming the `book_id`.
- `CompanionReading::reply()` turns a player line into the passage the addressed NPC reads aloud, or null.

## What it refuses

VR, v1 or un-negotiated readings; unknown keys or kinds; titles over 128 or text over 4000 characters;
control characters other than newline in text; invalid UTF-8; a truncation flag without text; the same
event ID with different content (conflict).

## Who can recall it

The row's people token is the capture's target alone, so only the addressed NPC can recall the reading.
No other NPC in the audience, and no player-side reader, sees it.

## Storage

- `core_book` (migration `Version20261209190000`, `Book`, `BookDao`) keeps each text once, shared by every
  playthrough. `source` is `game` and `source_key` is `<plugin>:<local id>` (lower case, the plugin-local
  form id of six hex digits), plus `#<title>` for a terminal entry, because one terminal holds several
  entries. A load order change finds the same row. A changed text (a mod update) replaces the stored one.
  `metadata.text_truncated` records a capture cut at 4000 characters. A title-only reading and a form
  created at runtime (`0xFF`) are not stored: they stay history rows only.
- Each read stays a `reading_event` history row; its party document carries `book_id`. Loading an earlier
  save removes later reads like any event; books stay.
- `ReadingHistory` also holds the lookup of an earlier row with the same event ID.

## Companion reading aloud

The NPC the player addresses reads a stored text aloud, one passage per turn, as that NPC's ordinary
speech: history, subtitles and voice go through `returnLines()` with no model call. Hook:
`main_synth_pipeline.php`, after combat identification. Only v2 typed or spoken lines in Standard,
Whisper, Close or Shout, with a Normal audience, outside Auto Chat.

- **Which texts.** Only texts that NPC saw the player read: the `reading_event` rows whose people
  token is that NPC (`Book::readBy()`, newest 32). No inventory check is made.
- **Start.** A line with "read" that asks for it ("read me ...", "can you read ...", "... aloud",
  "... to me"). The longest stored title in the line wins (a leading "the" is ignored). With no title,
  "read it to me", "read the holotape" and the like read the newest text, of the named kind when one
  is named (book, magazine, holotape or tape, terminal, entry or log). A title the NPC never saw reads
  nothing, and the model answers. The first passage opens with the title.
- **Continue.** "keep reading", "go on", "continue", "read on", "next", "more" and the like read the
  next passage of the current reading.
- **Stop.** "stop reading" or "that's enough" ends the reading; the model then answers the line.
- **Pause.** Any other line leaves the reading where it is and the model answers as usual.
- **Passages.** The text is split into paragraphs, then sentences, then words for a sentence over 240
  characters; the same text always gives the same lines. A passage holds whole lines up to 600
  characters (at least one) and 8 lines. Asterisks and angle brackets are dropped, so copied game text
  cannot become narration or markup.
- **Progress.** `core_companion_reading` keeps one reading per playthrough: the reader, the book, a
  SHA-256 of its text and the next line. A passage counts as read once its lines were emitted; a turn
  cancelled before that reads the same passage again. A reading belongs to the load (session and
  generation) that started it, so a load ends it. A text changed since the start is read again from the
  beginning. The last passage ends the reading.
- The answer ends with status `companion_reading_passage` (status codes are open; no protocol change).

Not done (chevo has them): model comments between passages, automatic continuation on speech receipts,
an inventory check through the game, `/talk` native turns, and notes (never captured; see
`docs/READING-EVENTS.md`).

Legacy hooks (thin, no logic): `managers/ListenerManager/Native/synth_ingress.php`, `managers/MessageHandler/Native/synth_protocol_state.php`, `managers/MessageHandler/Native/response.php`.
