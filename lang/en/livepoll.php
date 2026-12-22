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
 * Strings of the live lecture poll activity.
 *
 * @package    mod_livepoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['action:finish'] = 'End question';
$string['action:freeze'] = 'Pause voting';
$string['action:hide'] = 'Hide results';
$string['action:repoll'] = 'Discuss and ask again';
$string['action:resume'] = 'Resume voting';
$string['action:reveal'] = 'Show results';
$string['anonymous'] = 'Anonymous answers';
$string['anonymous_help'] = 'Answers are stored without names. While a question is running, a protected key lets students change their answer and get credit for taking part. The key is erased when the question ends, and from then on nobody can tell who gave which answer. A change of this setting applies to the next question.';
$string['anonymousnote'] = 'Answers in this room are anonymous.';
$string['anonymoustag'] = 'Anonymous';
$string['answers'] = 'answers';
$string['asknow'] = 'Ask a question now';
$string['backtocourse'] = 'Back to the course';
$string['before'] = 'Round before: {$a}%';
$string['cachedef_state'] = 'What students of a poll room see right now';
$string['cachedef_tallies'] = 'Live vote counts';
$string['cannotvote'] = 'You can look at this poll room, but only students of the course can answer.';
$string['choice:false'] = 'False';
$string['choice:true'] = 'True';
$string['enterpin'] = 'Enter the PIN shown on the projector';
$string['error:busy'] = 'Somebody else is changing this question right now. Try again in a moment.';
$string['error:sessionover'] = 'This question has already ended. Reload the page to see the current state.';
$string['error:unknowncode'] = 'There is no poll room with the PIN {$a}. Check the projector and try again.';
$string['error:votingclosed'] = 'Voting is paused or has ended.';
$string['event:sessionended'] = 'Poll question ended';
$string['event:sessionstarted'] = 'Poll question asked';
$string['fullscreen'] = 'Full screen';
$string['join'] = 'Join';
$string['joinat'] = 'Join at';
$string['joinroom'] = 'Join a live poll';
$string['livepoll:addinstance'] = 'Add a live lecture poll';
$string['livepoll:control'] = 'Ask questions and see results in a live lecture poll';
$string['livepoll:view'] = 'View a live lecture poll';
$string['livepoll:vote'] = 'Answer questions in a live lecture poll';
$string['lookatslide'] = 'The question is on the projector';
$string['modulename'] = 'Live lecture poll';
$string['modulename_help'] = 'Ask your class a question and watch the answers come in. Students join with a QR code or a short PIN and answer on their phones. One room serves the whole course.';
$string['modulenameplural'] = 'Live lecture polls';
$string['norooms'] = 'This course has no live lecture polls yet.';
$string['notsaved'] = 'Your answer was not saved. {$a}';
$string['offline'] = 'Connection lost. Trying again.';
$string['participation'] = 'You answered {$a->attended} of {$a->total} questions so far ({$a->percent}%).';
$string['paused'] = 'Voting is paused. Look at the projector.';
$string['pausedwith'] = 'Voting is paused. Your answer: {$a}';
$string['pin'] = 'PIN';
$string['pluginadministration'] = 'Live lecture poll administration';
$string['pluginname'] = 'Live lecture poll';
$string['preset:abcd'] = 'A B C D';
$string['preset:abcde'] = 'A B C D E';
$string['preset:scale5'] = 'Scale 1 to 5';
$string['preset:truefalse'] = 'True or false';
$string['preset:yesno'] = 'Yes or no';
$string['privacy:metadata:livepoll_participation'] = 'How many questions a student answered in a poll room.';
$string['privacy:metadata:livepoll_participation:attended'] = 'The number of questions the student answered.';
$string['privacy:metadata:livepoll_participation:timemodified'] = 'When the number last changed.';
$string['privacy:metadata:livepoll_participation:userid'] = 'The student.';
$string['privacy:metadata:livepoll_responses'] = 'Answers given in class.';
$string['privacy:metadata:livepoll_responses:answer'] = 'The answer.';
$string['privacy:metadata:livepoll_responses:timemodified'] = 'When the answer was last changed. Not stored for anonymous questions.';
$string['privacy:metadata:livepoll_responses:userid'] = 'The student who answered. Not stored for anonymous questions.';
$string['privacy:metadata:livepoll_responses:voterkey'] = 'Keeps one answer per student. For anonymous questions this is a hash whose key is erased when the question ends.';
$string['qrcode'] = 'QR code';
$string['qrlabel'] = 'QR code that opens this poll room';
$string['questiontext'] = 'Question (leave empty if it is on your slide)';
$string['resultshidden'] = 'Results stay hidden until you show them.';
$string['roomname'] = 'Room name';
$string['roomname_default'] = 'Live lecture poll';
$string['round'] = 'Round {$a}';
$string['saved'] = 'Answer saved: {$a}';
$string['scantojoin'] = 'Scan to join';
$string['setting:shorturl'] = 'Short join address';
$string['setting:shorturl_desc'] = 'Address shown on the projector for students who type it instead of scanning the QR code, for example https://moodle.example.edu/poll. Set up a redirect from it to {$a} on your web server first. Leave empty to show the full address.';
$string['status:closed'] = 'Ended';
$string['status:frozen'] = 'Voting paused';
$string['status:open'] = 'Voting open';
$string['switchtheme'] = 'Light or dark';
$string['waiting'] = 'Waiting for the next question';
$string['waiting_desc'] = 'Keep this page open. The question appears here by itself.';
