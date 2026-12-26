# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Browser: ______  Site: ______

## Setup

- Moodle 4.5 to 5.3 with cron running every minute
- A laptop with a second screen or projector, and at least two phones in the same network
- Completion tracking on in the course

## Test data

| What | Value |
| --- | --- |
| Course | "Statistics A & B", 30 students, one of them called "Zoë O'Neil" |
| Groups | "Monday" and "Tuesday", separate groups, one student in no group |
| Teacher, non-editing teacher | the second one is a member of "Monday" only |
| Room 1 | named answers, 100 points for participation, 10 for correct answers |
| Room 2 | anonymous |
| Deck | one question of each type, one with the text `p<0.05`, one about a picture with a marked area |

## Automatic tests

Run from the Moodle root:

| What | Command |
| --- | --- |
| Unit tests | `vendor/bin/phpunit --testsuite mod_classpoll_testsuite` |
| One class | `vendor/bin/phpunit --filter analytics_test` |
| Browser tests | `php admin/tool/behat/cli/run.php --tags=@mod_classpoll` |

Both have to end without failures and without skipped tests, on the oldest and the newest supported Moodle.

## Short round

- [ ] TP-01 Add a **Class poll** to a course and open it as a teacher. The console shows a QR code and a PIN of four characters.
- [ ] TP-02 Scan the code with a phone, log in, and arrive at the answer page without searching.
- [ ] TP-03 Ask A to D with one click. The phone shows the four answers within three seconds.
- [ ] TP-04 Answer B, then change it to C. The console counts one answer, not two.
- [ ] TP-05 Show the results: C has 100%.
- [ ] TP-06 End the question. The phone says so, and a late answer is refused.
- [ ] TP-07 Discuss, open the next round, answer again. Both rounds stand side by side.
- [ ] TP-08 Ask the question with `p<0.05`. The text is complete on the projector and on the phone.
- [ ] TP-09 Run cron and open the gradebook: 100 points for the student who answered, 0 for one who did not.
- [ ] TP-10 Open **Analytics** and download the CSV file and the PDF report. The PDF has no names.

## Students

- [ ] TP-20 A wrong PIN is refused. After five of them the page asks for a break of 15 minutes.
- [ ] TP-21 A person who is not enrolled opens the join page with the right PIN: no access while open rooms are off.
- [ ] TP-22 Switch the phone to flight mode, answer, switch it back. The page says that the answer was not saved, and it can be sent
  again.
- [ ] TP-23 Log out in another tab and answer. The page asks for a login.
- [ ] TP-24 Question about a picture: tap a place, move the mark with the arrow keys, send with Enter.
- [ ] TP-25 While a question runs, open the course page: badge at the activity, link on the page. No link inside a quiz attempt.
- [ ] TP-26 After the question, look up the own and the correct answer. Then set the room to show less, and look again.
- [ ] TP-27 "I am lost" works once in ten minutes. After two students used it, the projector suggests a recap without names.

## Teachers

- [ ] TP-30 Import from the question bank: a multiple choice question with formulas, a true/false question, and one with 12 choices.
  The last one is not offered.
- [ ] TP-31 Word cloud with "the mean", "Mean" and "means": one entry, three votes.
- [ ] TP-32 Changing PIN: the code from 40 seconds ago no longer works, the code from 20 seconds ago does.
- [ ] TP-33 The non-editing teacher opens the analytics: only "Monday", also in the downloaded file. The student without a group is
  not listed.
- [ ] TP-34 Back up the course with users, restore it as a new course. Results and participation are there, the PIN is a new one.
- [ ] TP-35 Reset the course. Answers are gone, the deck stays.
- [ ] TP-36 Set a clean-up after class, move the time forward, run cron. Answers are deleted, grades are still there.

## Anonymous rooms

- [ ] TP-40 Ask a question in room 2, answer with three students, end it. In the table `classpoll_responses` the rows of this question
  have neither a user nor a time.
- [ ] TP-41 The export of personal data for one of the three shows participation, and no answer.

## Administrators

- [ ] TP-50 Allow open rooms, open one, join in a private window without an account. The answer counts, no grade appears.
- [ ] TP-51 Turn off open answers for the site. The type is missing in the deck, and an old question of this type cannot be asked.
- [ ] TP-52 High contrast and a yellow colour of the site: all texts stay readable on the projector.

## Real test

One lecture with 100 students or more, or as many simulated ones.

1. All students join within one minute.
2. Six questions of different types, two rounds each. Everybody answers within 20 seconds.
3. End each question while answers are still coming in. The number on the projector, the analytics and the stored votes must agree.
4. Finish, run cron, compare ten grades with the answers.
5. Limits: a new question is on every phone after 5 seconds, no answer that was confirmed is missing, no request fails.

## Figures

| Version | What | Value |
| --- | --- | --- |
| 1.0.3 | 100 students, one question after the other, Moodle 5.3 with PostgreSQL | state request: half within 63 ms, 95% within 97 ms |
| 1.0.3 | same trial, time until a phone shows the change | half within 1.1 s, slowest 2.8 s |
| 1.0.3 | 288 votes sent while the question was ended | no difference between message, result and stored votes |
| 1.0.3 | end of a question with 300 students | 21 ms |

Measured on a laptop that also ran the simulated phones.

## Tracing a problem

- Phones do not follow: look at the network tab of the browser. The state request should come every two seconds. An error 503 points
  to too few PHP processes, an answer with the login page to an ended session.
- With several web servers and an application cache that is not shared, some phones follow and others do not.
- Grades are missing: the ad hoc task `update_grades` waits for cron, see **Site administration > Server > Tasks**.
- Report the Moodle and plugin version, the settings of the room, the type of question and the browser.
