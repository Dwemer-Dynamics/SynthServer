<?php

// Reads and writes the location catalog (core_location and core_location_marker; docs/LOCATION-CATALOG.md). This DAO stores and
// finds catalog rows. The computed fields (parent, region, position, tags) and the batch handling belong to the catalog
// protocol handler, which calls upsert() and replaceMarkers(); both are plain statements, so they run inside the caller's transaction.

declare(strict_types=1);

namespace Synth\Core\DbManager\Dao;

use InvalidArgumentException;
use Synth\Core\Entities\Base\AbstractLocation;

/** Finds and stores catalog locations and their markers. */
final class LocationDao
{
    use UsesEntityManager;

    /** The longest ancestor walk, as the catalog design bounds it. */
    public const MAX_ANCESTRY = 16;

    /** One location by id, or null. */
    public function find(int $locationId): ?AbstractLocation
    {
        return $this->fresh()->find(AbstractLocation::class, $locationId);
    }

    /** One location by its plugin-local identity, or null. The plugin is lower-cased. */
    public function findByRef(string $plugin, int $baseid): ?AbstractLocation
    {
        return $this->fresh()->getRepository(AbstractLocation::class)->findOneBy(['plugin' => strtolower($plugin), 'baseid' => $baseid]);
    }

    /**
     * The location and its ancestors, nearest first, following parent_location_id; stops at the limit or a cycle.
     *
     * @return list<array<string, mixed>> location rows as arrays (location_id, name, parent_location_id, tags, ...)
     */
    public function ancestry(int $locationId, int $limit = self::MAX_ANCESTRY): array
    {
        $limit = max(1, min($limit, self::MAX_ANCESTRY));

        return $this->connection()->fetchAllAssociative(
            'WITH RECURSIVE chain AS (
                SELECT l.*, 1 AS depth, ARRAY[l.location_id] AS seen FROM public.core_location l WHERE l.location_id = :id
                UNION ALL
                SELECT p.*, c.depth + 1, c.seen || p.location_id
                  FROM chain c JOIN public.core_location p ON p.location_id = c.parent_location_id
                 WHERE c.depth < :limit AND NOT (p.location_id = ANY(c.seen)))
             SELECT location_id, name, plugin, baseid, parent_location_id, region_location_id, tags, depth FROM chain ORDER BY depth',
            ['id' => $locationId, 'limit' => $limit]
        );
    }

    /**
     * Inserts or updates one catalog record by plugin and base id and returns its location id. The computed columns (parent link,
     * region, map position) are not touched here.
     *
     * @param array<string, mixed> $record plugin, baseid, name required; editor_id, parent_plugin, parent_baseid, keywords, tags,
     *     last_catalog_sha256 optional
     */
    public function upsert(array $record): int
    {
        $plugin = strtolower((string) ($record['plugin'] ?? ''));
        $baseid = (int) ($record['baseid'] ?? -1);
        $name = (string) ($record['name'] ?? '');
        if ($plugin === '' || $baseid < 0 || $baseid > 0xFFFFFF || $name === '') {
            throw new InvalidArgumentException('A location needs a plugin, a 24-bit base id and a name.');
        }

        return (int) $this->connection()->fetchOne(
            'INSERT INTO public.core_location (plugin, baseid, name, editor_id, parent_plugin, parent_baseid, keywords, tags, last_catalog_sha256)
             VALUES (:plugin, :baseid, :name, :editor_id, :parent_plugin, :parent_baseid, CAST(:keywords AS jsonb), COALESCE(CAST(:tags AS jsonb), CAST(:empty AS jsonb)), :sha)
             ON CONFLICT (plugin, baseid) DO UPDATE SET name = EXCLUDED.name, editor_id = EXCLUDED.editor_id,
               parent_plugin = EXCLUDED.parent_plugin, parent_baseid = EXCLUDED.parent_baseid, keywords = EXCLUDED.keywords,
               tags = COALESCE(CAST(:tags AS jsonb), core_location.tags), last_catalog_sha256 = EXCLUDED.last_catalog_sha256, updated_at = now()
             RETURNING location_id',
            ['plugin' => $plugin, 'baseid' => $baseid, 'name' => $name, 'editor_id' => $record['editor_id'] ?? null,
                'parent_plugin' => isset($record['parent_plugin']) ? strtolower((string) $record['parent_plugin']) : null,
                'parent_baseid' => $record['parent_baseid'] ?? null,
                'keywords' => json_encode(array_values((array) ($record['keywords'] ?? [])), JSON_THROW_ON_ERROR),
                'tags' => isset($record['tags']) ? json_encode(array_values((array) $record['tags']), JSON_THROW_ON_ERROR) : null,
                'empty' => '[]', 'sha' => $record['last_catalog_sha256'] ?? null]
        );
    }

    /**
     * Replaces every marker of a location with the given list: delete, then insert, as plain statements.
     *
     * @param list<array<string, mixed>> $markers marker_type, plugin, baseid required; cell_plugin, cell_baseid, interior, worldspace_id, x, y, z, disabled optional
     */
    public function replaceMarkers(int $locationId, array $markers): int
    {
        $connection = $this->connection();
        $connection->executeStatement('DELETE FROM public.core_location_marker WHERE location_id = :id', ['id' => $locationId]);
        $count = 0;
        foreach ($markers as $marker) {
            $count += $connection->executeStatement(
                'INSERT INTO public.core_location_marker (location_id, marker_type, plugin, baseid, cell_plugin, cell_baseid, interior, worldspace_id, x, y, z, disabled)
                 VALUES (:location_id, :marker_type, :plugin, :baseid, :cell_plugin, :cell_baseid, :interior, :worldspace_id, :x, :y, :z, :disabled)
                 ON CONFLICT (location_id, marker_type, plugin, baseid) DO NOTHING',
                ['location_id' => $locationId, 'marker_type' => (string) $marker['marker_type'], 'plugin' => strtolower((string) $marker['plugin']),
                    'baseid' => (int) $marker['baseid'], 'cell_plugin' => isset($marker['cell_plugin']) ? strtolower((string) $marker['cell_plugin']) : null,
                    'cell_baseid' => $marker['cell_baseid'] ?? null, 'interior' => (bool) ($marker['interior'] ?? false),
                    'worldspace_id' => $marker['worldspace_id'] ?? null, 'x' => $marker['x'] ?? null, 'y' => $marker['y'] ?? null,
                    'z' => $marker['z'] ?? null, 'disabled' => (bool) ($marker['disabled'] ?? false)],
                ['interior' => \Doctrine\DBAL\ParameterType::BOOLEAN, 'disabled' => \Doctrine\DBAL\ParameterType::BOOLEAN]
            );
        }

        return $count;
    }

    /** The stored id and normalized-record hash of one game location, or null when it is new. @return array{location_id: int, sha: ?string}|null */
    public function refState(string $plugin, int $baseid): ?array
    {
        $row = $this->connection()->fetchAssociative(
            'SELECT location_id, last_catalog_sha256 FROM public.core_location WHERE plugin = :plugin AND baseid = :baseid',
            ['plugin' => strtolower($plugin), 'baseid' => $baseid]
        );

        return $row === false ? null : ['location_id' => (int) $row['location_id'],
            'sha' => $row['last_catalog_sha256'] === null ? null : trim((string) $row['last_catalog_sha256'])];
    }

    /** How many game locations the catalog holds. */
    public function countGame(): int
    {
        return (int) $this->connection()->fetchOne("SELECT count(*) FROM public.core_location WHERE kind = 'game'");
    }

    /**
     * Every location with the columns the computed fields are derived from, keywords and tags decoded.
     *
     * @return list<array<string, mixed>>
     */
    public function computeRows(): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT location_id, kind, plugin, baseid, parent_plugin, parent_baseid, parent_location_id, region_location_id, keywords, tags,
                    map_worldspace_id, map_x, map_y, position_source FROM public.core_location ORDER BY location_id'
        );
        foreach ($rows as &$row) {
            $row['location_id'] = (int) $row['location_id'];
            $row['baseid'] = (int) $row['baseid'];
            $row['parent_baseid'] = $row['parent_baseid'] === null ? null : (int) $row['parent_baseid'];
            $row['parent_location_id'] = $row['parent_location_id'] === null ? null : (int) $row['parent_location_id'];
            $row['region_location_id'] = $row['region_location_id'] === null ? null : (int) $row['region_location_id'];
            $row['map_worldspace_id'] = $row['map_worldspace_id'] === null ? null : (int) $row['map_worldspace_id'];
            $row['map_x'] = $row['map_x'] === null ? null : (float) $row['map_x'];
            $row['map_y'] = $row['map_y'] === null ? null : (float) $row['map_y'];
            $row['keywords'] = self::jsonList($row['keywords']);
            $row['tags'] = self::jsonList($row['tags']);
        }

        return $rows;
    }

    /**
     * Every marker that can place a location (has a position), grouped by location id.
     *
     * @return array<int, list<array{marker_type: string, interior: bool, worldspace_id: ?int, x: ?float, y: ?float, disabled: bool}>>
     */
    public function markersByLocation(): array
    {
        $grouped = [];
        foreach ($this->connection()->fetchAllAssociative(
            'SELECT location_id, marker_type, interior, worldspace_id, x, y, disabled FROM public.core_location_marker ORDER BY location_id, marker_id'
        ) as $row) {
            $grouped[(int) $row['location_id']][] = ['marker_type' => (string) $row['marker_type'], 'interior' => self::bool($row['interior']),
                'worldspace_id' => $row['worldspace_id'] === null ? null : (int) $row['worldspace_id'],
                'x' => $row['x'] === null ? null : (float) $row['x'], 'y' => $row['y'] === null ? null : (float) $row['y'],
                'disabled' => self::bool($row['disabled'])];
        }

        return $grouped;
    }

    /** Writes the computed columns of one location. */
    public function updateComputed(int $locationId, ?int $parentId, ?int $regionId, ?int $mapWorldspaceId, ?float $x, ?float $y, string $source): void
    {
        $this->connection()->executeStatement(
            'UPDATE public.core_location SET parent_location_id = :parent, region_location_id = :region, map_worldspace_id = :map,
                    map_x = :x, map_y = :y, position_source = :source, updated_at = now() WHERE location_id = :id',
            ['parent' => $parentId, 'region' => $regionId, 'map' => $mapWorldspaceId, 'x' => $x, 'y' => $y, 'source' => $source, 'id' => $locationId]
        );
    }

    /**
     * One game location by plugin-local identity with the facts a prompt may use: name, tags, its region's name and tags, its map
     * position, and this playthrough's discovered flag. Null when the catalog does not know it.
     *
     * @return array<string, mixed>|null
     */
    public function placeFacts(string $plugin, int $baseid, string $playthroughId): ?array
    {
        $row = $this->connection()->fetchAssociative(
            'SELECT l.location_id, l.name, l.tags, l.map_worldspace_id, l.map_x, l.map_y, l.position_source, r.location_id AS region_id,
                    r.name AS region_name, r.tags AS region_tags, r.map_worldspace_id AS region_map_worldspace_id, s.discovered
               FROM public.core_location l
               LEFT JOIN public.core_location r ON r.location_id = l.region_location_id
               LEFT JOIN public.core_location_state s ON s.location_id = l.location_id AND s.playthrough_id = :playthrough
              WHERE l.plugin = :plugin AND l.baseid = :baseid',
            ['plugin' => strtolower($plugin), 'baseid' => $baseid, 'playthrough' => $playthroughId]
        );
        if ($row === false) {
            return null;
        }

        return ['location_id' => (int) $row['location_id'], 'name' => (string) $row['name'], 'tags' => self::jsonList($row['tags']),
            'map_worldspace_id' => $row['map_worldspace_id'] === null ? null : (int) $row['map_worldspace_id'],
            'map_x' => $row['map_x'] === null ? null : (float) $row['map_x'], 'map_y' => $row['map_y'] === null ? null : (float) $row['map_y'],
            'region_id' => $row['region_id'] === null ? null : (int) $row['region_id'],
            'region_name' => $row['region_name'] === null ? null : (string) $row['region_name'],
            'region_tags' => $row['region_tags'] === null ? [] : self::jsonList($row['region_tags']),
            'region_map_worldspace_id' => $row['region_map_worldspace_id'] === null ? null : (int) $row['region_map_worldspace_id'],
            'position_source' => (string) $row['position_source'],
            'discovered' => $row['discovered'] === null ? null : self::bool($row['discovered'])];
    }

    /**
     * The nearest locations this playthrough has discovered on one map, nearest first, never from another map. Locations whose
     * position only comes from a parent are left out (they would repeat the parent's point).
     *
     * @param list<int> $exclude location ids to leave out (the current place and its ancestors)
     * @return list<array{location_id: int, name: string, tags: list<string>, distance: float}>
     */
    public function nearestDiscovered(int $mapWorldspaceId, float $x, float $y, string $playthroughId, array $exclude, int $limit): array
    {
        $limit = max(1, min($limit, 8));
        $exclude = array_values(array_map('intval', $exclude));
        $rows = $this->connection()->fetchAllAssociative(
            "SELECT l.location_id, l.name, l.tags, sqrt(power(l.map_x - :x, 2) + power(l.map_y - :y, 2)) AS distance
               FROM public.core_location l
               JOIN public.core_location_state s ON s.location_id = l.location_id AND s.playthrough_id = :playthrough AND s.discovered
              WHERE l.map_worldspace_id = :map AND l.map_x IS NOT NULL AND l.position_source <> 'parent'
                AND NOT (l.location_id = ANY(CAST(:exclude AS bigint[])))
              ORDER BY distance, l.location_id LIMIT ".$limit,
            ['x' => $x, 'y' => $y, 'playthrough' => $playthroughId, 'map' => $mapWorldspaceId, 'exclude' => '{'.implode(',', $exclude).'}']
        );

        return array_map(static fn(array $row): array => ['location_id' => (int) $row['location_id'], 'name' => (string) $row['name'],
            'tags' => self::jsonList($row['tags']), 'distance' => (float) $row['distance']], $rows);
    }

    /** Decodes a jsonb list column into a list of strings. @return list<string> */
    private static function jsonList(mixed $value): array
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
    }

    /** A PostgreSQL boolean as the driver returns it. */
    private static function bool(mixed $value): bool
    {
        return $value === true || $value === 't' || $value === 1 || $value === '1' || $value === 'true';
    }
}
