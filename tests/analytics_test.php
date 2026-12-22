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

namespace mod_classpoll;

use mod_classpoll\event\analytics_viewed;
use mod_classpoll\event\results_exported;
use mod_classpoll\local\deck;
use mod_classpoll\local\question;
use mod_classpoll\output\analytics_page;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/room_testcase.php');

#[CoversClass(analytics_page::class)]
#[CoversClass(analytics_viewed::class)]
#[CoversClass(results_exported::class)]
/**
 * Tests for the page with figures and its events.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\output\analytics_page
 * @covers     \mod_classpoll\event\analytics_viewed
 * @covers     \mod_classpoll\event\results_exported
 */
final class analytics_test extends room_testcase {
    /**
     * Render the page.
     *
     * @param mixed ...$options Options of the page after the room.
     * @return string HTML.
     */
    private function render(mixed ...$options): string {
        global $PAGE;
        $PAGE->set_url('/');
        $output = $PAGE->get_renderer('core');
        $page = new analytics_page($this->room, ...$options);
        return $output->render_from_template('mod_classpoll/analytics', $page->export_for_template($output));
    }

    /**
     * Both lists show texts of people as they are, even if they look like markup or like a template.
     */
    public function test_page(): void {
        $this->create_room();
        $this->assertStringContainsString(get_string('analytics:empty', 'mod_classpoll'), $this->render());

        $odd = '<i>{{#str}}yes{{/str}}</i>';
        $deck = new deck($this->room);
        $deck->add([question::from_labels($odd, [$odd, 'b'], [1])]);
        $id = (int) $this->manager->ask($deck->next())->id;
        $this->vote(0, 'A');
        $this->manager->act($id, 'repoll');
        $this->vote(0, 'B');
        $this->manager->act($id, 'finish');

        $name = s(fullname($this->students[0]));
        $html = $this->render();
        $this->assertStringNotContainsString($name, $html);
        $this->assertStringContainsString(s(fullname($this->students[1])), $html);
        $this->assertStringContainsString($name, $this->render(analytics_page::STUDENTS, 60, true));

        $html = $this->render(analytics_page::QUESTIONS);
        $this->assertStringContainsString('Results: ' . s($odd), $html);
        $this->assertStringContainsString('Round 2: 1 answered, 100% correct', $html);
        $this->assertStringContainsString('+100 percentage points', $html);
        $this->assertStringNotContainsString('<i>', $html);
        $this->assertStringNotContainsString($name, $html);
    }

    /**
     * Viewing and exporting is logged, because it is about named people.
     */
    public function test_events(): void {
        $this->create_room();
        $data = ['context' => $this->room->context, 'objectid' => $this->room->id()];
        $sink = $this->redirectEvents();
        analytics_viewed::create($data)->trigger();
        results_exported::create($data + ['other' => ['content' => 'students', 'format' => 'csv']])->trigger();
        [$viewed, $exported] = $sink->get_events();
        $this->assertStringContainsString('viewed the analytics', $viewed->get_description());
        $this->assertStringContainsString("exported 'students' as 'csv'", $exported->get_description());
        $this->assertStringContainsString('/mod/classpoll/analytics.php', $exported->get_url()->out(false));
        $this->assertNotEmpty($viewed::get_name() . $exported::get_name());
        $this->expectException(\coding_exception::class);
        results_exported::create($data);
    }
}
