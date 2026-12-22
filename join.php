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
 * Entry page for students: takes a room PIN and opens the answer screen.
 *
 * Public on purpose. It never says whether a PIN exists; respond.php checks that after login.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_classpoll\local\admission;
use mod_classpoll\local\join_code;

// phpcs:ignore moodle.Files.RequireLogin.Missing
require(__DIR__ . '/../../config.php');

$code = join_code::normalise(optional_param('code', '', PARAM_ALPHANUM));
if ($code !== '') {
    // Logging in can take longer than a changing PIN lasts, so the time of the scan is noted here.
    admission::arrive($code);
    redirect(new moodle_url('/mod/classpoll/respond.php', ['code' => $code]));
}

$PAGE->set_url('/mod/classpoll/join.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('embedded');
$PAGE->set_title(get_string('joinroom', 'mod_classpoll'));

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_classpoll/join', [
    'action' => (new moodle_url('/mod/classpoll/join.php'))->out(false),
    'maxlength' => join_code::MAXTYPED,
    'standalone' => true,
]);
echo $OUTPUT->footer();
