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

use mod_classpoll\local\deck;
use mod_classpoll\local\question;
use mod_classpoll\local\visitor;
use mod_classpoll\output\console;
use mod_classpoll\output\deck_page;
use mod_classpoll\output\recap_page;
use mod_classpoll\output\responder;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/room_testcase.php');

#[CoversClass(console::class)]
#[CoversClass(responder::class)]
#[CoversClass(deck_page::class)]
#[CoversClass(recap_page::class)]
/**
 * Tests for the screens.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\output\console
 * @covers     \mod_classpoll\output\responder
 * @covers     \mod_classpoll\output\deck_page
 * @covers     \mod_classpoll\output\recap_page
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
        $this->assertSame(8, substr_count($html, 'data-preset='));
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

    /**
     * Visitors get a ticket of their own, and no links to pages they cannot open.
     */
    public function test_visitor(): void {
        global $PAGE;
        $this->create_room(['conference' => 1]);
        $PAGE->set_url('/');
        $visitor = visitor::from_session($this->room);
        $output = $PAGE->get_renderer('core');
        $context = (new responder($this->room, 0, true, $visitor))->export_for_template($output);
        $this->assertStringStartsWith($visitor->key . '-', $context['ticket']);
        $html = $output->render_from_template('mod_classpoll/responder', $context);
        $this->assertStringContainsString('data-visitor="1"', $html);
        $this->assertStringContainsString('data-region="lost"', $html);
        $this->assertStringNotContainsString('<a ', $html);
    }

    /**
     * Texts of people are shown as they are, even if they look like markup or like a template.
     */
    public function test_deck_and_recap(): void {
        global $PAGE;
        $this->create_room();
        $odd = '<i>{{#str}}yes{{/str}}</i>';
        $deck = new deck($this->room);
        $deck->add([question::from_labels($odd, [$odd, 'b'], [0]), new question('text', 'Why?')]);
        $PAGE->set_url('/');
        $output = $PAGE->get_renderer('core');
        $html = $output->render_from_template('mod_classpoll/deck', (new deck_page($this->room))->export_for_template($output));
        $this->assertStringContainsString(get_string('solution', 'mod_classpoll', s($odd)), $html);
        $this->assertSame(1, substr_count($html, 'value="up"'));
        $this->assertSame(1, substr_count($html, 'value="down"'));

        $this->manager->ask($deck->next());
        $this->vote(0, 'A');
        $id = (int) $this->manager->ask($deck->next())->id;
        $this->vote(0, $odd);
        $this->manager->act($id, 'finish');
        $page = new recap_page($this->room, (int) $this->students[0]->id);
        $html = $output->render_from_template('mod_classpoll/recap', $page->export_for_template($output));
        $this->assertSame(2, substr_count($html, get_string('youranswer', 'mod_classpoll', s($odd))));
        $this->assertStringContainsString('clp-right', $html);
        $this->assertStringNotContainsString('<i>', $html);
    }
}
