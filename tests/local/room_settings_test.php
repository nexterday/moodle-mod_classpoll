<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace mod_classpoll\local;

use PHPUnit\Framework\Attributes\CoversClass;
use mod_classpoll\room_testcase;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(room_settings::class)]
/**
 * Tests for the settings new rooms start with.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\room_settings
 */
final class room_settings_test extends room_testcase {
    /**
     * The administrator can change what new rooms start with. A zero is a choice, too.
     */
    public function test_defaults(): void {
        $this->resetAfterTest();
        unset_config('default_confusion', 'mod_classpoll');
        $this->assertSame(1, room_settings::default_for('confusion'));
        set_config('default_confusion', 0, 'mod_classpoll');
        $this->assertSame(0, room_settings::default_for('confusion'));
        $this->assertSame(1, room_settings::built_in('confusion'));
    }

    /**
     * What the plugin starts with is among the choices.
     */
    public function test_choices(): void {
        $this->assertArrayHasKey(room_settings::built_in('recap'), room_settings::recaps());
        $this->assertArrayHasKey(room_settings::built_in('discussion'), room_settings::discussions());
        $this->assertArrayHasKey(room_settings::built_in('cleanup'), room_settings::cleanups());
        $this->assertArrayHasKey(room_settings::built_in('cleanupdelay'), room_settings::delays());
        $this->assertCount(count(cleanup::LIMITS) + 1, room_settings::limits());
    }

    /**
     * The page with the site settings can be built, and its defaults are those of the plugin.
     */
    public function test_settings_page(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $page = admin_get_root(true, true)->locate('modsettingclasspoll');
        $this->assertInstanceOf(\admin_settingpage::class, $page);
        $defaults = [];
        foreach ($page->settings as $setting) {
            $defaults[$setting->name] = $setting->get_defaultsetting();
        }
        foreach (['anonymous', 'recap', 'confusion', 'discussion', 'rotating', 'cleanup', 'cleanupdelay'] as $name) {
            $this->assertEquals(room_settings::built_in($name), $defaults['default_' . $name], $name);
        }
        $this->assertSame([1, 0], [$defaults[features::WORDS], $defaults[features::CONFERENCE]]);
        $this->assertSame(0, $defaults['maxretention']);
    }
}
