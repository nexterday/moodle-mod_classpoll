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

use mod_classpoll\local\recap;
use mod_classpoll\local\room;

/**
 * Screens in the Moodle App.
 *
 * The app keeps copies of these screens, so they hold nothing that changes. The script asks for everything else.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mobile {
    /**
     * The room: answer screen for students, a note for everybody else.
     *
     * @param array $args Arguments of the app, with cmid.
     * @return array
     */
    public static function room_view(array $args): array {
        $room = self::open($args);
        $votes = has_capability('mod/classpoll:vote', $room->context);
        $controls = has_capability('mod/classpoll:control', $room->context);
        return [
            'templates' => [['id' => 'main', 'html' => self::file($votes && !$controls ? 'responder.html' : 'note.html')]],
            'javascript' => $votes && !$controls ? self::file('responder.js') : '',
            'otherdata' => [
                'pollid' => $room->id(),
                'cmid' => (int) $room->cm->id,
                'control' => $controls ? 1 : 0,
                'url' => (new \moodle_url('/mod/classpoll/view.php', ['id' => $room->cm->id]))->out(false),
            ],
        ];
    }

    /**
     * Questions that have ended, with the answers of the student.
     *
     * @param array $args Arguments of the app, with cmid and page.
     * @return array
     */
    public static function recap_view(array $args): array {
        global $PAGE, $USER;
        $room = self::open($args);
        require_capability('mod/classpoll:vote', $room->context);
        $recap = new recap($room);
        if (!$recap->is_available()) {
            throw new \moodle_exception('recap:off', 'mod_classpoll');
        }
        $page = max(0, (int) ($args['page'] ?? 0));
        $data = (new recap_page($room, (int) $USER->id, $page))->export_for_template($PAGE->get_renderer('core'));
        return [
            'templates' => [['id' => 'main', 'html' => self::file('recap.html')]],
            'otherdata' => [
                // The app turns this back into a list. As part of the template, texts could act as code there.
                'entries' => json_encode($data['entries']),
                'cmid' => (int) $room->cm->id,
                'previous' => $page - 1,
                'next' => $recap->count() > ($page + 1) * recap::PERPAGE ? $page + 1 : 0,
            ],
        ];
    }

    /**
     * Find the room and check access. The service that calls this class does not.
     *
     * @param array $args Arguments of the app.
     * @return room
     */
    private static function open(array $args): room {
        $room = room::from_cmid((int) ($args['cmid'] ?? 0));
        require_login($room->cm->get_course(), false, $room->cm, true, true);
        require_capability('mod/classpoll:view', $room->context);
        return $room;
    }

    /**
     * Read a file for the app.
     *
     * @param string $name File name.
     * @return string
     */
    private static function file(string $name): string {
        return file_get_contents(__DIR__ . '/../../mobileapp/' . $name);
    }
}
