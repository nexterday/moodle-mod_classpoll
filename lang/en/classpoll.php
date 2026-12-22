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
 * Strings of the class poll activity.
 *
 * @package    mod_classpoll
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
$string['action:solve'] = 'Show correct answer';
$string['addquestion'] = 'Add a question';
$string['allquestions'] = 'All prepared questions ({$a})';
$string['anonymous'] = 'Anonymous answers';
$string['anonymous_help'] = 'Answers are stored without names. While a question is running, a protected key lets students change their answer and get credit for taking part. The key is erased when the question ends, and from then on nobody can tell who gave which answer. A change of this setting applies to the next question.';
$string['anonymousnote'] = 'Answers in this room are anonymous.';
$string['anonymoustag'] = 'Anonymous';
$string['answerlabel:numeric'] = 'Your number';
$string['answerlabel:text'] = 'Your answer';
$string['answerlabel:wordcloud'] = 'A word or short phrase';
$string['answers'] = 'answers';
$string['ask'] = 'Ask';
$string['asked'] = 'Asked';
$string['asknext'] = 'Ask question {$a->number} of {$a->total}';
$string['asknow'] = 'Ask a question now';
$string['askprepared'] = 'Ask a prepared question';
$string['askthis'] = 'Ask: {$a}';
$string['averages'] = 'Average {$a->mean}, median {$a->median}';
$string['backtocourse'] = 'Back to the course';
$string['backtoroom'] = 'Back to the poll room';
$string['before'] = 'Round before: {$a}%';
$string['cachedef_state'] = 'What students of a poll room see right now';
$string['cachedef_tallies'] = 'Live vote counts';
$string['cannotvote'] = 'You can look at this poll room, but only students of the course can answer.';
$string['choice:false'] = 'False';
$string['choice:true'] = 'True';
$string['choicecorrect'] = 'Correct';
$string['choicelabel'] = 'Choice {no}';
$string['choices_more'] = 'Add {no} more choices';
$string['classpoll:addinstance'] = 'Add a class poll';
$string['classpoll:control'] = 'Ask questions and see results in a class poll';
$string['classpoll:view'] = 'View a class poll';
$string['classpoll:vote'] = 'Answer questions in a class poll';
$string['cleanup'] = 'After class';
$string['cleanupdelay'] = 'How long after a question ends';
$string['cleanupdelay:none'] = 'As soon as possible';
$string['cleanupmode'] = 'Clean up';
$string['cleanupmode:both'] = 'Delete answers and hide the activity (for a room used in one lecture)';
$string['cleanupmode:hide'] = 'Hide the activity (for a room used in one lecture)';
$string['cleanupmode:keep'] = 'Keep everything';
$string['cleanupmode:purge'] = 'Delete answers';
$string['cleanupmode_help'] = 'Participation, grades and the final counts of each question are always kept. Answers are deleted only after the grades have been saved. Students can then no longer look up what they answered. The activity is hidden when the last question is long enough ago. If you show it again, it stays visible until you ask another question.';
$string['completionanswers'] = 'Students must answer at least';
$string['completiondetail:answers'] = 'Answer questions: {$a}';
$string['correctnumber'] = 'Correct number';
$string['correctnumber_help'] = 'Leave this empty if no number is correct, for example in an estimate or a survey.';
$string['correcttag'] = 'Correct';
$string['deck'] = 'Question deck';
$string['deck_desc'] = 'Prepare questions here and ask them in class, one after the other. The projector shows a question only after you ask it.';
$string['deckempty'] = 'There are no prepared questions yet.';
$string['deckend'] = 'You have reached the end of the deck.';
$string['deleteconfirm'] = 'Remove this question from the deck? Results of questions you already asked are kept.';
$string['editdeck'] = 'Edit question deck';
$string['editquestion'] = 'Edit question';
$string['editthis'] = 'Edit: {$a}';
$string['enterpin'] = 'Enter the PIN shown on the projector';
$string['error:busy'] = 'Somebody else is changing this question right now. Try again in a moment.';
$string['error:emptyanswer'] = 'Enter an answer first.';
$string['error:fewchoices'] = 'Enter at least two choices.';
$string['error:gradebook'] = 'The grades could not be saved in the gradebook.';
$string['error:notanumber'] = 'Enter a number, for example 3.5.';
$string['error:notindeck'] = 'This question is no longer in the deck. Reload the page.';
$string['error:points'] = 'Enter a whole number from 0 to {$a}.';
$string['error:sessionover'] = 'This question has already ended. Reload the page to see the current state.';
$string['error:tolerance'] = 'Enter 0 or a larger number.';
$string['error:unknowncode'] = 'There is no poll room with the PIN {$a}. Check the projector and try again.';
$string['error:votingclosed'] = 'Voting is paused or has ended.';
$string['event:answerspurged'] = 'Poll answers deleted by the clean-up';
$string['event:deckupdated'] = 'Question deck changed';
$string['event:sessionended'] = 'Poll question ended';
$string['event:sessionstarted'] = 'Poll question asked';
$string['fullscreen'] = 'Full screen';
$string['grade_correctness_name'] = 'Correct answers';
$string['grade_participation_name'] = 'Participation';
$string['gradecorrectness'] = 'Points for correct answers';
$string['gradecorrectness_help'] = 'Points for a student whose answers were all correct. The grade is the share of correct answers among the questions the student answered. After a second round the last answer counts. Anonymous questions and questions without a correct answer do not count. Enter 0 for no grade.';
$string['gradeitem:correctness'] = '{$a} (correct answers)';
$string['gradeitem:participation'] = '{$a} (participation)';
$string['gradeparticipation'] = 'Points for participation';
$string['gradeparticipation_help'] = 'Points for a student who answered every question. Whether answers are correct does not matter. Questions nobody answered do not count. Enter 0 for no grade.';
$string['import'] = 'Import from the question bank';
$string['import:category'] = 'Category';
$string['import:choices'] = 'Needs 2 to 10 choices';
$string['import:chosen'] = 'Import selected questions';
$string['import:desc'] = 'Multiple choice questions with one answer and true/false questions can be imported. The deck gets a copy as plain text, so later changes in the question bank have no effect here.';
$string['import:done'] = 'Questions imported: {$a}';
$string['import:empty'] = 'A text is empty';
$string['import:media'] = 'Contains pictures or media';
$string['import:multiple'] = 'Allows several answers';
$string['import:nochoice'] = 'Select at least one question.';
$string['import:nothing'] = 'There are no suitable questions in the question banks of this course that you may use.';
$string['import:toolong'] = 'A text is too long';
$string['join'] = 'Join';
$string['joinat'] = 'Join at';
$string['joinroom'] = 'Join a class poll';
$string['lookatslide'] = 'The question is on the projector';
$string['modulename'] = 'Class poll';
$string['modulename_help'] = 'Ask your class a question and watch the answers come in. Students join with a QR code or a short PIN and answer on their phones. One room serves the whole course.';
$string['modulenameplural'] = 'Class polls';
$string['movedownquestion'] = 'Move down: {$a}';
$string['moveupquestion'] = 'Move up: {$a}';
$string['noanswer'] = 'You did not answer.';
$string['norooms'] = 'This course has no class polls yet.';
$string['notsaved'] = 'Your answer was not saved. {$a}';
$string['offline'] = 'Connection lost. Trying again.';
$string['participation'] = 'You answered {$a->attended} of {$a->total} questions so far ({$a->percent}%).';
$string['paused'] = 'Voting is paused. Look at the projector.';
$string['pausedwith'] = 'Voting is paused. Your answer: {$a}';
$string['pin'] = 'PIN';
$string['pluginadministration'] = 'Class poll administration';
$string['pluginname'] = 'Class poll';
$string['preset:abcd'] = 'A B C D';
$string['preset:abcde'] = 'A B C D E';
$string['preset:numeric'] = 'Number';
$string['preset:scale5'] = 'Scale 1 to 5';
$string['preset:text'] = 'Open answer';
$string['preset:truefalse'] = 'True or false';
$string['preset:wordcloud'] = 'Word cloud';
$string['preset:yesno'] = 'Yes or no';
$string['privacy:metadata:classpoll_participation'] = 'How many questions a student answered in a poll room.';
$string['privacy:metadata:classpoll_participation:attended'] = 'The number of questions the student answered.';
$string['privacy:metadata:classpoll_participation:correct'] = 'How many of these answers were correct.';
$string['privacy:metadata:classpoll_participation:scored'] = 'The number of answered questions that have a correct answer.';
$string['privacy:metadata:classpoll_participation:timemodified'] = 'When the number last changed.';
$string['privacy:metadata:classpoll_participation:userid'] = 'The student.';
$string['privacy:metadata:classpoll_responses'] = 'Answers given in class.';
$string['privacy:metadata:classpoll_responses:answer'] = 'The answer.';
$string['privacy:metadata:classpoll_responses:timemodified'] = 'When the answer was last changed. Not stored for anonymous questions.';
$string['privacy:metadata:classpoll_responses:userid'] = 'The student who answered. Not stored for anonymous questions.';
$string['privacy:metadata:classpoll_responses:voterkey'] = 'Keeps one answer per student. For anonymous questions this is a hash whose key is erased when the question ends.';
$string['privacy:metadata:core_grades'] = 'Participation and correct answers can be sent to the gradebook as grades.';
$string['prompt'] = 'Question';
$string['qrcode'] = 'QR code';
$string['qrlabel'] = 'QR code that opens this poll room';
$string['qtype:choice'] = 'Choice';
$string['qtype:numeric'] = 'Number';
$string['qtype:text'] = 'Open answer';
$string['qtype:wordcloud'] = 'Word cloud';
$string['questions'] = 'questions';
$string['questiontext'] = 'Question (leave empty if it is on your slide)';
$string['recap'] = 'Your answers';
$string['recap:anonymous'] = 'Your answer was anonymous, so it cannot be shown here.';
$string['recap:correct'] = 'Correct';
$string['recap:empty'] = 'Questions appear here after they have ended.';
$string['recap:incorrect'] = 'Not correct';
$string['recap:off'] = 'The review of answers is turned off in this room.';
$string['recap:purged'] = 'Answers to this question have been deleted.';
$string['recapsetting'] = 'Students can look up after class';
$string['recapsetting:answers'] = 'Their own answers';
$string['recapsetting:off'] = 'Nothing';
$string['recapsetting:solutions'] = 'Their own and the correct answers';
$string['recapsetting_help'] = 'Students find the questions that have ended on their page of the poll room, with their last answer to each. Correct answers appear as soon as a question ends, unless it is being asked again at that moment.';
$string['removequestion'] = 'Remove: {$a}';
$string['reset:answers'] = 'Delete all answers, results and participation';
$string['reset:answers_help'] = 'Question decks, settings and PINs are kept. Instant questions are deleted with their results.';
$string['resultshidden'] = 'Results stay hidden until you show them.';
$string['roomname'] = 'Room name';
$string['roomname_default'] = 'Class poll';
$string['round'] = 'Round {$a}';
$string['saved'] = 'Answer saved: {$a}';
$string['scantojoin'] = 'Scan to join';
$string['send'] = 'Send';
$string['setting:shorturl'] = 'Short join address';
$string['setting:shorturl_desc'] = 'Address shown on the projector for students who type it instead of scanning the QR code, for example https://moodle.example.edu/poll. Set up a redirect from it to {$a} on your web server first. Leave empty to show the full address.';
$string['solution'] = 'Correct answer: {$a}';
$string['status:closed'] = 'Ended';
$string['status:frozen'] = 'Voting paused';
$string['status:open'] = 'Voting open';
$string['switchtheme'] = 'Light or dark';
$string['task:cleanup'] = 'Clean up poll rooms after class';
$string['task:updategrades'] = 'Update grades and completion after a poll question';
$string['tolerance'] = 'Accepted difference';
$string['tolerance_help'] = 'Numbers that differ from the correct one by no more than this also count as correct.';
$string['waiting'] = 'Waiting for the next question';
$string['waiting_desc'] = 'Keep this page open. The question appears here by itself.';
$string['youranswer'] = 'Your answer: {$a}';
