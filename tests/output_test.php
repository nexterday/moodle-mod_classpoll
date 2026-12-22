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

use mod_classpoll\output\console;
use mod_classpoll\output\responder;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/room_testcase.php');

#[CoversClass(console::class)]
#[CoversClass(responder::class)]
/**
 * Tests for the two screens.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\output\console
 * @covers     \mod_classpoll\output\responder
 */
final class output_test extends room_testcase {
    /**
     * The console carries PIN, presets and running results.
     */
    public function test_console(): void {
        global $PAGE;
        $this->create_room(['name' => 'Physics & more']);
        $this->manager->start('abcd', '<b>Which?</b>');
        $PAGE->set_url('/');
        $output = $PAGE->get_renderer('core');
        $context = (new console($this->room))->export_for_template($output);
        $html = $output->render_from_template('mod_classpoll/console', $context);
        $this->assertStringContainsString($this->room->poll->joincode, $html);
        $this->assertSame(5, substr_count($html, 'data-preset='));
        $this->assertStringNotContainsString('<b>Which?</b>', $html);
    }

    /**
     * After a reload the student finds the answer given before.
     */
    public function test_responder(): void {
        global $PAGE;
        $this->create_room(['name' => 'Physics & more']);
        $this->manager->start('abcd');
        $this->vote(0, 'B');
        $PAGE->set_url('/');
        $userid = (int) $this->students[0]->id;
        $output = $PAGE->get_renderer('core');
        $context = (new responder($this->room, $userid, true))->export_for_template($output);
        $html = $output->render_from_template('mod_classpoll/responder', $context);
        $this->assertStringContainsString('data-answer="B"', $html);
        $this->assertStringContainsString('Physics &amp; more', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }
}
