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

/**
 * Answer screen without the site navigation, opened by QR code or PIN.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_classpoll\local\join_code;
use mod_classpoll\local\room;
use mod_classpoll\output\responder;

require(__DIR__ . '/../../config.php');

$code = join_code::normalise(required_param('code', PARAM_ALPHANUM));

// The PIN is only looked up for people who are logged in, so rooms cannot be guessed from outside.
$PAGE->set_url('/mod/classpoll/respond.php', ['code' => $code]);
$PAGE->set_context(context_system::instance());
require_login(null, false);

$room = room::from_code($code);
if (!$room) {
    redirect(
        new moodle_url('/mod/classpoll/join.php'),
        get_string('error:unknowncode', 'mod_classpoll', $code),
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

require_login($room->cm->get_course(), true, $room->cm);
if (!has_capability('mod/classpoll:vote', $room->context)) {
    redirect(new moodle_url('/mod/classpoll/view.php', ['id' => $room->cm->id]));
}

$PAGE->set_pagelayout('embedded');
$PAGE->set_title($room->name());
$PAGE->activityheader->disable();
if (method_exists($PAGE, 'set_show_navigation_footer')) {
    // Moodle 5.3 adds links to the next activity at the bottom of every activity page.
    $PAGE->set_show_navigation_footer(false);
}
$room->mark_viewed();

echo $OUTPUT->header();
$responder = new responder($room, (int) $USER->id, true);
echo $OUTPUT->render_from_template('mod_classpoll/responder', $responder->export_for_template($OUTPUT));
echo $OUTPUT->footer();
