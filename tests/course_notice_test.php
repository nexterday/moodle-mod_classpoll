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

use core\hook\output\before_footer_html_generation;
use mod_classpoll\local\course_notice;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/room_testcase.php');

#[CoversClass(course_notice::class)]
#[CoversClass(hook_callbacks::class)]
/**
 * Tests for the badge and the link on course pages.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\course_notice
 * @covers     \mod_classpoll\hook_callbacks
 */
final class course_notice_test extends room_testcase {
    /**
     * A page of the course.
     *
     * @param string $layout Layout.
     * @param string $type Page type.
     * @return \moodle_page
     */
    private function page(string $layout, string $type): \moodle_page {
        $page = new \moodle_page();
        $page->set_course($this->room->cm->get_course());
        $page->set_url('/');
        $page->set_pagelayout($layout);
        $page->set_pagetype($type);
        return $page;
    }

    /**
     * What the hook adds to a course page.
     *
     * @return string HTML.
     */
    private function footer(): string {
        global $PAGE;
        $PAGE = $this->page('course', 'course-view-topics');
        $hook = new before_footer_html_generation($PAGE->get_renderer('core'));
        hook_callbacks::before_footer_html_generation($hook);
        return $hook->get_output();
    }

    /**
     * The badge follows the room.
     */
    public function test_badge(): void {
        $this->create_room();
        $courseid = (int) $this->room->poll->course;
        $badge = fn(): string => get_fast_modinfo($courseid, 0, false)->get_cm($this->room->cm->id)->afterlink;
        $this->assertStringContainsString(get_string('badge:standby', 'mod_classpoll'), $badge());
        $id = (int) $this->manager->start('abcd')->id;
        get_fast_modinfo($courseid, 0, true);
        $this->assertStringContainsString(get_string('badge:live', 'mod_classpoll'), $badge());
        $this->manager->act($id, 'finish');
        get_fast_modinfo($courseid, 0, true);
        $this->assertStringContainsString(get_string('badge:standby', 'mod_classpoll'), $badge());
    }

    /**
     * Students find the link while a question runs, lecturers do not need it.
     */
    public function test_link(): void {
        $this->create_room(['name' => 'Physics & more']);
        $this->setUser($this->students[0]);
        $this->assertSame('', $this->footer());
        $this->manager->start('abcd');
        $html = $this->footer();
        $this->assertStringContainsString($this->room->cm->url->out(), $html);
        $this->assertStringContainsString('Physics &amp; more', $html);
        $this->setUser($this->teacher);
        $this->assertSame('', $this->footer());
        $this->setUser($this->students[0]);
        set_coursemodule_visible($this->room->cm->id, 0);
        $this->assertSame('', $this->footer());
    }

    /**
     * The link stays away from places where people work.
     */
    public function test_pages(): void {
        global $SITE;
        $this->create_room();
        $this->setUser($this->students[0]);
        $this->assertTrue(course_notice::fits($this->page('course', 'course-view-topics')));
        $this->assertTrue(course_notice::fits($this->page('incourse', 'mod-page-view')));
        $this->assertFalse(course_notice::fits($this->page('incourse', 'mod-quiz-attempt')));
        $this->assertFalse(course_notice::fits($this->page('secure', 'mod-quiz-view')));
        $this->assertFalse(course_notice::fits($this->page('incourse', 'mod-classpoll-view')));
        $front = new \moodle_page();
        $front->set_course($SITE);
        $front->set_pagelayout('course');
        $this->assertFalse(course_notice::fits($front));
        $this->setGuestUser();
        $this->assertFalse(course_notice::fits($this->page('course', 'course-view-topics')));
    }
}
