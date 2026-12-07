<?php

namespace FluentEvent\Tests\Unit\Database;

use Brain\Monkey\Functions;
use FluentEvent\Database\Migrations\LegacyPrefixMigrator;
use FluentEvent\Tests\TestCase;
use Mockery;

/**
 * On a site that never ran the old FluentEvent, `fe_settings`, `fe_version` and `wp_fe_*` tables
 * belong to another plugin; the move must leave them alone.
 */
class LegacyPrefixFreshInstallTest extends TestCase
{
    /** @var object|null */
    private $sharedWpdb = null;

    protected function setUp(): void
    {
        parent::setUp();

        global $wpdb;
        $this->sharedWpdb = $wpdb;
    }

    protected function tearDown(): void
    {
        global $wpdb;
        $wpdb = $this->sharedWpdb;

        $this->setStaticProperty(LegacyPrefixMigrator::class, 'done', null);

        parent::tearDown();
    }

    /**
     * @param string[] $tables     Tables that exist.
     * @param string[] $ourColumns Tables among them that have the old FluentEvent columns.
     */
    private function mockDatabase(array $tables, array $ourColumns = [])
    {
        if (!defined('DB_NAME')) {
            define('DB_NAME', 'wptest');
        }
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);

        global $wpdb;
        $wpdb = Mockery::mock('wpdb');
        $wpdb->prefix = 'wptest_';
        $wpdb->posts = 'wptest_posts';
        $wpdb->postmeta = 'wptest_postmeta';
        $wpdb->shouldReceive('esc_like')->andReturnUsing(function ($text) {
            return $text;
        });
        $wpdb->shouldReceive('prepare')->andReturnUsing(function ($query, $table) {
            return $table;
        });
        $wpdb->shouldReceive('get_var')->andReturnUsing(function ($table) use ($tables) {
            return in_array($table, $tables, true) ? $table : null;
        });
        $wpdb->shouldReceive('suppress_errors')->andReturn(false);
        // The column check is the only query allowed: no rename, no drop.
        $wpdb->shouldReceive('query')->with(Mockery::pattern('/ LIMIT 0$/'))->andReturnUsing(function ($sql) use ($ourColumns) {
            preg_match('/FROM `([^`]+)`/', $sql, $match);

            return in_array($match[1], $ourColumns, true) ? 0 : false;
        });
        $wpdb->shouldNotReceive('update');
    }

    public function test_a_fresh_install_is_marked_done_without_touching_other_plugins_data()
    {
        $this->mockDatabase(['wptest_fe_meta', 'wptest_fe_event_details']);
        update_option('fe_settings', ['other' => 'plugin']);
        update_option('fe_version', '3.0.0');

        $this->assertTrue(LegacyPrefixMigrator::run());

        $this->assertSame(1, get_option(LegacyPrefixMigrator::DONE_OPTION));
        $this->assertSame(['other' => 'plugin'], get_option('fe_settings'));
        $this->assertSame('3.0.0', get_option('fe_version'));
        $this->assertFalse(get_option('fevent_settings'));
        $this->assertSame([], LegacyPrefixMigrator::legacySettingsFallback([]), 'Settings reads must not fall back to the other plugin\'s option.');
    }

    public function test_a_wordpress_org_install_is_not_an_old_install()
    {
        // The .org build has no migrator: it leaves the db version and the new tables, but no done flag.
        $this->mockDatabase(['wptest_fevent_event_details', 'wptest_fe_meta']);
        update_option('fluent_event_db_version', '1.0.2');

        $this->assertFalse($this->callProtected(LegacyPrefixMigrator::class, 'wasInstalled'));
    }

    public function test_any_old_table_with_its_own_columns_proves_an_old_install()
    {
        // 1.0.x: no db version, the events table is the proof.
        $this->mockDatabase(['wptest_fe_event_details'], ['wptest_fe_event_details']);
        $this->assertTrue($this->callProtected(LegacyPrefixMigrator::class, 'wasInstalled'));

        // A move an older build stopped partway: the events table already moved, the guests table not.
        $this->mockDatabase(['wptest_fevent_event_details', 'wptest_fe_guests'], ['wptest_fe_guests']);
        $this->assertTrue($this->callProtected(LegacyPrefixMigrator::class, 'wasInstalled'));
    }

    public function test_a_move_stopped_after_the_last_table_still_moves_the_options()
    {
        global $wpdb;
        // Every old table already renamed: only the marker shows a move is under way.
        $this->mockDatabase([]);
        $wpdb->shouldReceive('update')->andReturn(0);
        Functions\when('wp_cache_flush')->justReturn(true);
        update_option(LegacyPrefixMigrator::MOVING_OPTION, 1);
        update_option('fe_settings', ['event_slug' => 'gigs']);

        $this->assertTrue(LegacyPrefixMigrator::run());

        $this->assertSame(['event_slug' => 'gigs'], get_option('fevent_settings'));
        $this->assertFalse(get_option('fe_settings'));
        $this->assertSame(1, get_option(LegacyPrefixMigrator::DONE_OPTION));
        $this->assertFalse(get_option(LegacyPrefixMigrator::MOVING_OPTION));
    }

    public function test_an_old_event_slug_redirects_only_on_the_home_url()
    {
        if (!defined('OBJECT')) {
            define('OBJECT', 'OBJECT');
        }
        Functions\when('wp_parse_url')->alias('parse_url');
        Functions\when('is_singular')->justReturn(false);
        Functions\when('is_post_type_archive')->justReturn(false);
        Functions\when('get_page_by_path')->justReturn((object) ['ID' => 7]);
        Functions\when('is_post_publicly_viewable')->justReturn(true);

        $this->assertTrue(LegacyPrefixMigrator::isFluentEventPage(['fe_event' => 'launch'], '/?fe_event=launch'));
        $this->assertFalse(LegacyPrefixMigrator::isFluentEventPage(['fe_event' => 'launch'], '/shop/?fe_event=launch'));
    }
}
