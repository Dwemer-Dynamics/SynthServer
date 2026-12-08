# MemoryManager

Namespace `Synth\Managers\MemoryManager`. One home for the memory, diary and middle-term logic that was spread
over `lib/`. The old `lib/` paths are thin `require_once` hooks over these files, so every entry point, test and
stored row is unchanged.

| Folder | What it holds | Old home |
| --- | --- | --- |
| `Native/synth_memory.php`, `synth_memory_recall.php` | Memory visibility, ordering, source evidence and recall (`core_memory`, `core_memory_log`). | `lib/` |
| `Native/memory_ranking.php`, `memory_helper_vectordb.php` | Ranking and the embedding/vector helper used by recall and `debug/util_memory_subsystem.php`. | `lib/` |
| `Native/synth_diary_{state,scope,config,browser,status}.php` | Diary state, scope, settings, browser and request status. | `lib/` |
| `Native/synth_middleterm.php`, `_approval`, `_scope`, `_regeneration` | Middle-term narrative read model, approval and regeneration policy. | `lib/` |

| `MiniMe/MiniMeClient.php` | The MiniMe `/embed` call (384 dimensions) used by the `memory-embedding` worker, outside any request. | new |

The worker side is split as chevo splits it, one registered worker per step (see [`workers/README.md`](../../workers/README.md)):
`wait-diary` writes queued diaries, `memory-context` writes summaries, `memory-sources` copies published diaries into
`core_memory` (`source_type='diary'`, marked `Native-diary,<id>` in `tags`), `memory-embedding` adds MiniMe vectors to
summaries and diaries published without one, and `middleterm` writes the per-NPC digests. The memory and diary jobs no
longer call MiniMe themselves. The job, dispatch and diary functions stay in [`workers/Memory/Native/`](../../workers/Memory/Native/)
and keep their `core_worker_job` leases, fencing tokens and save-visibility checks; the worker classes only bound and count.
chevo's `memory-individual` worker is not ported yet: it needs an owner column on the memory store.
