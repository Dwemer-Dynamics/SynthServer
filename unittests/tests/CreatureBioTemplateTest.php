<?php

require_once __DIR__ . DIRECTORY_SEPARATOR . 'DatabaseTestCase.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'managers/ListenerManager/Native/synth_runtime.php';

final class CreatureBioTemplateTest extends DatabaseTestCase
{
    private function db(): sql
    {
        if (!isset($GLOBALS['db']) || !($GLOBALS['db'] instanceof sql)) {
            $GLOBALS['db'] = new sql();
        }
        return $GLOBALS['db'];
    }

    public function testRepresentativeFallout4BaseIdentitiesResolveCreatureProfiles(): void
    {
        $cases = [
            ['Brahmin', 'Fallout4.esm|00020480', 'creature_brahmin'],
            ['Deathclaw', 'Fallout4.esm|0001DB4C', 'creature_deathclaw'],
            ['Mirelurk', 'Fallout4.esm|00024002', 'creature_mirelurk'],
            ['Mole Rat', 'Fallout4.esm|0001D966', 'creature_molerat'],
            ['Radroach', 'Fallout4.esm|0016CA44', 'creature_radroach'],
            ['Radscorpion', 'Fallout4.esm|000636AA', 'creature_radscorpion'],
            ['Radstag', 'Fallout4.esm|0008CA3C', 'creature_radstag'],
            ['Yao Guai', 'Fallout4.esm|000A0F33', 'creature_yaoguai'],
            ['Bloatfly', 'Fallout4.esm|00029469', 'creature_bloatfly'],
            ['Bloodbug', 'Fallout4.esm|001423B4', 'creature_bloodbug'],
            ['Stingwing', 'Fallout4.esm|0005FBB3', 'creature_stingwing'],
            ['Feral Ghoul', 'Fallout4.esm|000758AD', 'creature_feral_ghoul'],
            ['Feral Mongrel', 'Fallout4.esm|001324D9', 'creature_mongrel'],
            ['Mutant Hound', 'Fallout4.esm|00090C37', 'creature_mutant_hound'],
        ];

        foreach ($cases as [$name, $baseid, $expected]) {
            $template = synth_fetch_bio_template($this->db(), $name, '', $baseid);
            self::assertSame($expected, $template['npc_name'] ?? null, $name);
            self::assertTrue(boolval($template['is_nonverbal_creature'] ?? false), $name);
            require_once dirname(__DIR__,2).'/managers/PromptManager/PromptManager.php';
            $character=new \Synth\Core\PlacedCharacter('creature-test',['display_name'=>$name],1,$template,[],[]);
            $prompt=(new \Synth\Managers\PromptManager\PromptManager())->messages($character,[],[],'Hello.')[0]['content'];
            self::assertStringContainsString($template['speechstyle'],$prompt,$name);
            self::assertStringContainsString('Respect nonverbal speech restrictions.',$prompt,$name);
        }
    }

    public function testDisplayNameAloneCannotClaimNonverbalIdentity(): void
    {
        self::assertNull(synth_fetch_bio_template($this->db(), 'Deathclaw'));
        self::assertNull(synth_fetch_bio_template($this->db(), 'Dogmeat'));
        self::assertNull(synth_fetch_bio_template($this->db(), 'Protectron'));
    }

    public function testUnreadableTemplateLookupsFallThroughToTheNextAndThenToNoTemplate(): void
    {
        // Every lookup fails with a DBAL error except, once $prefixRow is set, the codename-prefix lookup (the last one tried).
        $failure = new class('catalogue unavailable') extends RuntimeException implements \Doctrine\DBAL\Exception {};
        $prefixRow = ['npc_name' => 'failsoft_probe_variant', 'is_nonverbal_creature' => false];
        $connection = $this->createMock(\Doctrine\DBAL\Connection::class);
        $connection->method('fetchAssociative')->willReturnCallback(static function (string $sql) use (&$prefixRow, $failure): array {
            if ($prefixRow !== null && str_contains($sql, "\_%")) {
                return $prefixRow;
            }
            throw $failure;
        });
        $entities = $this->createMock(\Doctrine\ORM\EntityManagerInterface::class);
        $entities->method('getConnection')->willReturn($connection);
        \Synth\Core\DbManager\Dao\NpcBiographyTemplateDao::inject(\Synth\Core\DbManager\Dao\NpcBiographyTemplateDao::using($entities));
        try {
            // Reference and base mappings, refid and codename-or-name lookups all fail before the prefix lookup answers.
            $template = synth_fetch_bio_template($this->db(), 'Failsoft Probe', 'Fallout4.esm|00F0FA11', 'Fallout4.esm|00F0FA12');
            self::assertSame('failsoft_probe_variant', $template['npc_name'] ?? null);
            $prefixRow = null;
            self::assertNull(synth_fetch_bio_template($this->db(), 'Failsoft Probe', 'Fallout4.esm|00F0FA11', 'Fallout4.esm|00F0FA12'));

            $broken = $this->createMock(\Doctrine\DBAL\Connection::class);
            $broken->method('fetchAssociative')->willThrowException(new LogicException('programmer error'));
            $brokenEntities = $this->createMock(\Doctrine\ORM\EntityManagerInterface::class);
            $brokenEntities->method('getConnection')->willReturn($broken);
            \Synth\Core\DbManager\Dao\NpcBiographyTemplateDao::inject(\Synth\Core\DbManager\Dao\NpcBiographyTemplateDao::using($brokenEntities));
            try {
                synth_fetch_bio_template($this->db(), 'Failsoft Probe');
                self::fail('A non-database error must not be swallowed as a missing template.');
            } catch (LogicException $error) {
                self::assertSame('programmer error', $error->getMessage());
            }
        } finally {
            \Synth\Core\DbManager\Dao\NpcBiographyTemplateDao::inject(null);
        }
    }

    public function testRuntimeBaseIdAndPluginResolveThroughLoadOrderIdentity(): void
    {
        $template = synth_fetch_bio_template(
            $this->db(),
            'Runtime creature',
            '',
            '0x0001DB4C',
            '',
            'Fallout4.esm'
        );
        self::assertSame('creature_deathclaw', $template['npc_name'] ?? null);
    }

    public function testCreatureTemplateCannotOverwriteLockedManualProfile(): void
    {
        $db = $this->db();
        synth_ensure_npc($db, 'Runtime Deathclaw', '0xFF001234', [
            'baseid' => 'Fallout4.esm|0001DB4C',
            'voice' => 'CreatureDeathclaw',
        ]);
        $created = $db->fetchOne("SELECT * FROM public.core_npc WHERE npc_name='Runtime Deathclaw'");
        self::assertSame('Fallout4.esm|0001DB4C', $created['base'] ?? null);
        self::assertNotSame('CreatureDeathclaw', $created['voiceid'] ?? null);

        $db->execQuery("
            UPDATE public.core_npc
            SET voiceid='manual_test_voice', npc_static_bio='Manual biography.', lock_profile=1,
                extended_data=jsonb_build_object('voice_metadata', jsonb_build_object('source', 'manual'))
            WHERE npc_name='Runtime Deathclaw'
        ");
        synth_ensure_npc($db, 'Runtime Deathclaw', '0xFF001234', [
            'baseid' => 'Fallout4.esm|0001DB4C',
            'voice' => 'CreatureDeathclaw',
        ]);
        $preserved = $db->fetchOne("
            SELECT voiceid, npc_static_bio, lock_profile, extended_data
            FROM public.core_npc WHERE npc_name='Runtime Deathclaw'
        ");
        self::assertSame('manual_test_voice', $preserved['voiceid'] ?? null);
        self::assertSame('Manual biography.', $preserved['npc_static_bio'] ?? null);
        self::assertSame('1', strval($preserved['lock_profile'] ?? ''));
        $extended = is_array($preserved['extended_data'] ?? null)
            ? $preserved['extended_data']
            : json_decode(strval($preserved['extended_data'] ?? '{}'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('manual', $extended['voice_metadata']['source'] ?? null);
    }

    public function testFactorySeedIsAdditiveIdempotentAndTransactional(): void
    {
        $connection = pg_connect('host=localhost dbname=testdb user=dwemer password=dwemer');
        self::assertNotFalse($connection);
        $seed = file_get_contents(
            dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR .
            'fallout4_creature_bio_templates.sql'
        );
        self::assertNotFalse($seed);

        $snapshot = static function ($connection): array {
            $result = pg_query($connection, "
                SELECT
                    count(*) FILTER (WHERE npc_name NOT LIKE 'creature\\_%') AS ordinary_count,
                    md5(string_agg(npc_name || COALESCE(core, ''), '|' ORDER BY npc_name)
                        FILTER (WHERE npc_name NOT LIKE 'creature\\_%')) AS ordinary_hash,
                    count(*) FILTER (WHERE npc_name LIKE 'creature\\_%') AS creature_count,
                    (SELECT count(*) FROM public.core_npc_biography_template_actor) AS mapping_count
                FROM public.core_npc_biography_template
            ");
            return pg_fetch_assoc($result);
        };

        $before = $snapshot($connection);
        self::assertNotFalse(pg_query($connection, $seed));
        self::assertNotFalse(pg_query($connection, $seed));
        $after = $snapshot($connection);
        self::assertSame($before, $after);
        self::assertSame('14', $after['creature_count']);
        self::assertGreaterThanOrEqual(70, intval($after['mapping_count']));

        $beforeCore = pg_fetch_result(
            pg_query($connection, "SELECT core FROM public.core_npc_biography_template WHERE npc_name='creature_deathclaw'"),
            0,
            0
        );
        $failingSeed = str_replace(
            'COMMIT;',
            "UPDATE public.core_npc_biography_template SET core='rollback marker' WHERE npc_name='creature_deathclaw';\nSELECT 1/0;\nCOMMIT;",
            $seed
        );
        self::assertFalse(@pg_query($connection, $failingSeed));
        pg_query($connection, 'ROLLBACK');
        $afterCore = pg_fetch_result(
            pg_query($connection, "SELECT core FROM public.core_npc_biography_template WHERE npc_name='creature_deathclaw'"),
            0,
            0
        );
        self::assertSame($beforeCore, $afterCore);
        pg_close($connection);
    }
}
