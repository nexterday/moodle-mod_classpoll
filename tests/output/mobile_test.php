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

namespace mod_classpoll\output;

use PHPUnit\Framework\Attributes\CoversClass;
use mod_classpoll\local\recap;
use mod_classpoll\room_testcase;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(mobile::class)]
/**
 * Tests for the screens of the Moodle App.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\output\mobile
 */
final class mobile_test extends room_testcase {
    /**
     * Ask for a screen the way the app does.
     *
     * @param string $method Method.
     * @param array $args More arguments.
     * @return array Answer with the other data by name.
     */
    private function screen(string $method, array $args = []): array {
        global $PAGE;
        // Every call of the app is a request of its own.
        $PAGE = new \moodle_page();
        $list = [];
        foreach (['cmid' => (string) $this->room->cm->id, 'appversioncode' => '53000'] + $args as $name => $value) {
            $list[] = ['name' => $name, 'value' => $value];
        }
        $answer = \core_external\external_api::clean_returnvalue(
            \tool_mobile\external::get_content_returns(),
            \tool_mobile\external::get_content('mod_classpoll', $method, $list)
        );
        $answer['otherdata'] = array_column($answer['otherdata'], 'value', 'name');
        return $answer;
    }

    /**
     * Students get the answer screen, without anything that changes.
     */
    public function test_student(): void {
        $this->create_room();
        $this->setUser($this->students[0]);
        $before = $this->screen('room_view');
        $this->assertStringContainsString('choose(choice.key)', $before['templates'][0]['html']);
        $this->assertStringContainsString('mod_classpoll_submit_vote', $before['javascript']);
        $this->assertEquals($this->room->id(), $before['otherdata']['pollid']);
        $this->manager->start('abcd', 'Which one?');
        $this->vote(0, 'A');
        $this->assertSame($before, $this->screen('room_view'));
    }

    /**
     * Lecturers are sent to the browser.
     */
    public function test_lecturer(): void {
        $this->create_room();
        $answer = $this->screen('room_view');
        $this->assertSame('', $answer['javascript']);
        $this->assertEquals(1, $answer['otherdata']['control']);
        $this->assertStringContainsString('/mod/classpoll/view.php?id=', $answer['otherdata']['url']);
    }

    /**
     * Past questions travel as data. Nothing typed by people becomes part of a template.
     */
    public function test_recap(): void {
        $this->create_room();
        $odd = '{{ constructor }} <b>';
        for ($i = 0; $i <= recap::PERPAGE; $i++) {
            $id = (int) $this->manager->start('text', $odd)->id;
            $this->vote(0, $odd);
            $this->manager->act($id, 'finish');
        }
        $this->setUser($this->students[0]);
        $answer = $this->screen('recap_view');
        $entries = json_decode($answer['otherdata']['entries'], true);
        $this->assertCount(recap::PERPAGE, $entries);
        $this->assertSame($odd, $entries[0]['prompt']);
        $this->assertStringNotContainsString('constructor', $answer['templates'][0]['html']);
        $this->assertEquals([-1, 1], [$answer['otherdata']['previous'], $answer['otherdata']['next']]);
        $answer = $this->screen('recap_view', ['page' => '1']);
        $this->assertCount(1, json_decode($answer['otherdata']['entries'], true));
        $this->assertEquals([0, 0], [$answer['otherdata']['previous'], $answer['otherdata']['next']]);
    }

    /**
     * The setting of the room counts in the app, too.
     */
    public function test_recap_off(): void {
        $this->create_room(['recap' => recap::OFF]);
        $this->setUser($this->students[0]);
        $this->expectExceptionMessage(get_string('recap:off', 'mod_classpoll'));
        $this->screen('recap_view');
    }

    /**
     * People from outside the course see nothing.
     */
    public function test_needs_access(): void {
        $this->create_room();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\require_login_exception::class);
        $this->screen('room_view');
    }

    /**
     * The app ends an expression at the first two closing braces, even inside a nested object. Then the whole screen fails.
     */
    public function test_expressions(): void {
        foreach (glob(__DIR__ . '/../../mobileapp/*.html') as $file) {
            preg_match_all('/{{(.*?)}}/s', file_get_contents($file), $found);
            foreach ($found[1] as $expression) {
                $this->assertSame(substr_count($expression, '{'), substr_count($expression, '}'), basename($file) . $expression);
            }
        }
    }

    /**
     * Every text a screen uses is sent to the app, and exists.
     */
    public function test_strings(): void {
        global $CFG;
        $addons = [];
        require(__DIR__ . '/../../db/mobile.php');
        $sent = array_column($addons['mod_classpoll']['lang'], 0);
        $used = [];
        foreach (glob(__DIR__ . '/../../mobileapp/*.html') as $file) {
            preg_match_all("/plugin\.mod_classpoll\.([a-z_:]+)' \|/", file_get_contents($file), $found);
            $used = [...$used, ...$found[1]];
        }
        $used = [...$used, 'answerlabel:numeric', 'answerlabel:text', 'answerlabel:wordcloud'];
        $this->assertEqualsCanonicalizing(array_values(array_unique($used)), $sent);
        foreach ($sent as $name) {
            $this->assertTrue(get_string_manager()->string_exists($name, 'mod_classpoll'), $name);
        }
        $this->assertTrue(method_exists(mobile::class, $addons['mod_classpoll']['handlers']['classpoll']['method']));
    }
}
