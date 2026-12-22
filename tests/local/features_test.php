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
use mod_classpoll\output\console;
use mod_classpoll\output\deck_page;
use mod_classpoll\room_testcase;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(features::class)]
#[CoversClass(presets::class)]
#[CoversClass(deck::class)]
/**
 * Tests for the feature switches of the site.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\features
 * @covers     \mod_classpoll\local\presets
 * @covers     \mod_classpoll\local\deck
 */
final class features_test extends room_testcase {
    /**
     * Without any setting everything is allowed except open rooms.
     */
    public function test_defaults(): void {
        $this->resetAfterTest();
        $all = [
            features::ANONYMOUS, features::CONFUSION, features::ROTATING, features::WORDS, features::LINK, features::CONFERENCE,
        ];
        foreach ($all as $feature) {
            unset_config($feature, 'mod_classpoll');
        }
        $this->assertSame([features::CONFERENCE], array_values(array_filter($all, fn($name) => !features::is_allowed($name))));
    }

    /**
     * A switch works at once in rooms that use the feature, and gives it back later.
     */
    public function test_switch_in_a_room(): void {
        $this->create_room(['rotating' => 1, 'confusion' => 1, 'conference' => 1]);
        set_config(features::CONFERENCE, 1, 'mod_classpoll');
        $this->assertTrue(visitor::are_welcome($this->room));
        $this->assertNotSame($this->room->poll->joincode, $this->room->pin());

        foreach ([features::CONFERENCE, features::ROTATING, features::CONFUSION] as $feature) {
            set_config($feature, 0, 'mod_classpoll');
        }
        $this->assertFalse(visitor::are_welcome($this->room));
        $this->assertSame($this->room->poll->joincode, $this->room->pin());
        $this->setUser($this->students[0]);
        $this->assertTrue(admission::is_admitted($this->room));
        $this->assertFalse((new confusion($this->room))->is_enabled());

        set_config(features::ROTATING, 1, 'mod_classpoll');
        $this->assertFalse(admission::is_admitted($this->room));
    }

    /**
     * Rooms that promised anonymity keep the promise.
     */
    public function test_anonymous_rooms_stay_anonymous(): void {
        $this->create_room(['anonymous' => 1]);
        set_config(features::ANONYMOUS, 0, 'mod_classpoll');
        $this->assertEquals(1, $this->manager->start('abcd')->anonymous);
    }

    /**
     * Without own words, the console skips such questions and the deck keeps them.
     */
    public function test_own_words(): void {
        global $PAGE;
        $this->create_room();
        $deck = new deck($this->room);
        $deck->add([new question('wordcloud', 'One word?'), new question('numeric', 'How many?'), new question('text', 'Why?')]);
        [$cloud, $number] = array_keys($deck->questions());
        $this->assertSame($cloud, $deck->next());
        $this->assertSame(presets::NAMES, presets::allowed());

        set_config(features::WORDS, 0, 'mod_classpoll');
        $this->assertSame(['abcd', 'abcde', 'truefalse', 'yesno', 'scale5', 'numeric'], presets::allowed());
        $this->assertSame([$number], array_keys($deck->playable()));
        $this->assertCount(3, $deck->questions());
        $PAGE->set_url('/');
        $output = $PAGE->get_renderer('core');
        $console = (new console($this->room))->export_for_template($output);
        $this->assertSame([1, $number, 6], [$console['decksize'], $console['next'], count($console['presets'])]);
        $page = (new deck_page($this->room))->export_for_template($output);
        $this->assertSame([true, false, true], array_column($page['questions'], 'off'));
        $this->assertCount(3, $page['kinds']);
        $html = $output->render_from_template('mod_classpoll/deck', $page);
        $this->assertSame(2, substr_count($html, get_string('kindoff', 'mod_classpoll')));

        $this->manager->ask($number);
        $this->assertSame(0, $deck->next());
        foreach ([fn() => $this->manager->ask($cloud), fn() => $this->manager->start('text')] as $attempt) {
            try {
                $attempt();
                $this->fail('The question was asked');
            } catch (\moodle_exception $e) {
                $this->assertSame('error:kindoff', $e->errorcode);
            }
        }
        // The question that was running before is still there.
        $this->assertEquals($number, session_manager::find_active($this->room->id())->questionid);
    }
}
