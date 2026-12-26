# Class poll

A Moodle activity for asking your class a question and watching the answers come in. Students scan a QR code or type a
short PIN and answer on their phones. Everything runs on your own Moodle server.

**Status:** stable, version 1.0.3. Version 1.0.1 was tested on an iPhone and an Android phone, in the browser and in the Moodle App.

This is a hobby project, built and maintained in spare time. Support and fixes come as time allows.

![Projector with the question, the results and the QR code to join](docs/screenshots/console.png)

| Answer on the phone | Questions about a picture |
| --- | --- |
| ![Answer screen on a phone](docs/screenshots/phone.png) | ![Heat map of the places students marked in a picture](docs/screenshots/picture.png) |

## What it does

- **One room per course.** Add the activity once and use it in every lecture.
- **Quick to join.** The projector shows a QR code and a four-character PIN. The answer page has no menus or blocks.
- **No preparation.** Ask with one click: A to D, A to E, true or false, yes or no, or a scale from 1 to 5. Type the
  question, or leave it on your slide.
- **Or prepare a deck.** Write questions before class, mark correct answers and ask them one after the other. Import
  multiple choice and true/false questions from the question bank.
- **Typed answers.** Ask for a number, a word for a word cloud, or a sentence.
- **Questions about a picture.** Students tap a place in a picture, for example an X-ray or a map. The projector shows a heat
  map.
- **Results when you want them.** The projector shows only the number of answers until you show the results.
- **Second rounds.** Let the class discuss, with a timer if you like, ask again and compare both rounds.
- **A quiet way to say "I am lost".** The projector shows when a recap would help, but not who asked for it.
- **Anonymous if you like.** Students still get credit for taking part. Once the question ends, nobody can tell who gave
  which answer.
- **Easy to find.** While a question runs, the course page shows a badge, and students get a link on pages of the course.
- **Something to take home.** After a question has ended, students can look up their own and the correct answer. Each room
  decides how much they see.
- **Grades without effort.** Participation goes to the gradebook by itself, correct answers too if you like.
- **See who drops out.** The analytics list students with low participation and show the results of all questions. Download
  them as a table or as a PDF report.
- **Works in the Moodle App.** Students can answer there, too.
- **Tidy afterwards.** Answers can be deleted and the activity hidden some time after class. Participation and grades stay.

## Requirements

- Moodle 4.5 LTS to 5.3
- PHP 8.1 or later, as required by your Moodle version
- A shared cache such as Redis for application caches is recommended for large classes

## Installation

1. Copy the plugin to `mod/classpoll` (`public/mod/classpoll` in Moodle 5.1 and later).
2. Open **Site administration > Notifications** and follow the steps.

## Short join address

Students who type instead of scanning need an address. The projector shows the full address of the join page by default.
For something shorter, let your web server redirect `/poll` to `/mod/classpoll/join.php`, then enter the short address under
**Site administration > Plugins > Activity modules > Class poll**.

Apache:

```
Redirect /poll /mod/classpoll/join.php
```

Nginx:

```
location = /poll { return 302 /mod/classpoll/join.php; }
```

## Site settings

Under **Site administration > Plugins > Activity modules > Class poll**:

- **Appearance:** a colour, a logo for the projector, and its look: calm, high contrast, or a colour for every answer. Any
  colour works. It is made lighter or darker where text would be hard to read.
- **Features:** turn off anonymous answers, open answers and word clouds, the filter for offensive words, the "I am lost"
  button, the changing PIN or the link on course pages. This works at once in all rooms. Only rooms that are already anonymous
  stay so, because students rely on it.
- **Deletion of answers:** a limit for the whole site. When it is reached, answers are deleted even in rooms that keep everything.
  Participation, grades and final counts stay.
- **Settings of new rooms:** what lecturers find when they add a room. They can change it.

## Moodle App

Students open the room in the course and answer there. They need a connection. Where the PIN changes, the app asks for the one on
the projector, once per lecture (4 hours).

- The QR code opens the browser and not the app.
- People who are not enrolled in an open room take part in the browser.
- Lecturers ask questions in a browser. The app offers a button that opens it.

## Question deck

Open the room and choose **Edit question deck**. In class, the console offers the next question of the deck. It does not name
the question, because the class can see the projector.

- A question that was asked before is not changed when you edit it. The deck gets the new version, old results keep the old
  one.
- A question from the question bank is copied as plain text. Questions with pictures or media, with several answers to
  select, or with more than 10 choices cannot be imported. Formulas are shown as they were typed.
- Multiple choice and true/false questions are found in the question banks of the course that you may use.

### Questions about a picture

Choose **Place in a picture** in the deck, upload a PNG or JPG file and describe it for people who cannot see it. On the next page
you can drag over the picture to mark the correct areas. Leave them out if there is no correct answer.

- Pictures are reduced to at most 1600 pixels on the longer side. Hidden data such as the place where a photo was taken is removed.
- The console shows the picture as soon as you ask the question. The heat map appears with the results, the correct areas with the
  correct answer.
- Students can also move the mark with the arrow keys and send it with Enter.
- The address of a picture is signed and works for up to 12 hours. Students get it when the question is asked. Until it runs out,
  somebody could pass it on to others.

## In class

- **"I am lost" button:** each student can use it once in 10 minutes. The projector asks for a recap when at least two students
  and 15% of the class used it in the last 3 minutes. The size of the class is taken from the last questions.
- **Discussion timer:** **Discuss** pauses voting and starts the clock. The next round opens when the time is up, as long as the
  console is open in a browser, or when you choose **Open the next round**.
- **Link to a running question:** it appears when a page of the course is loaded, not while it is open. Quiz attempts and other
  pages where students work never show it.

### Word clouds

Entries that mean the same are counted together, under the spelling most students used. Capital letters and punctuation at the
edges never matter. In English, German, French, Spanish, Italian and Portuguese, articles at the beginning are ignored as
well, and a plural is joined with its singular if somebody entered both. Entries that consist only of words like "the" or
"and" are not shown. The language is that of the course, or of the site if the course has none.

Word clouds and open answers with offensive words stay off the projector. They still count as answers, and the console says how
many are not shown. Administrators can add words or turn the filter off.

### Changing PIN

With this setting two characters of the PIN and the QR code change every 15 seconds. A PIN is accepted for at least 30 seconds.
Students enter it once per lecture (4 hours), also when they come from the course page. After five wrong PINs they have to wait
15 minutes. The time of the scan counts, so a slow login does no harm.

This makes it harder to answer from elsewhere, but cannot rule it out: somebody in the room can still pass on a fresh PIN at
once.

### Open rooms

For a public lecture, an administrator can turn on **Allow open rooms** under **Site administration > Plugins > Activity
modules > Class poll**. Lecturers can then open a room to everybody who has its PIN.

- People who are not enrolled take part without a name, whether they have an account or not. They get no grades.
- People who are not logged in choose between logging in and taking part without an account. If your site forces users to log in,
  they need an account. New Moodle 5.3 sites do this by default; the setting is **Force users to log in**.
- There is one answer per browser. Somebody who really wants to can answer more than once, so don't use open rooms for votes that
  matter.

## Grades and completion

A room can have two grades. Set the points of each in the settings of the room, or 0 for no grade.

- **Participation:** the share of questions the student answered. Questions nobody answered do not count. Students who never
  answered get 0 points.
- **Correct answers:** the share of correct answers among the questions the student answered. Anonymous questions and
  questions without a correct answer do not count. After a second round the last answer counts.

Grades and completion are updated when cron runs next after a question has ended.

### Extra material for students who need it

You can offer a page, a file or a practice quiz only to students who got many questions wrong. Moodle does this with the grade for
correct answers:

1. In the settings of the poll room, enter points for correct answers, for example 10.
2. Ask questions with a correct answer. Anonymous rooms have no such grade.
3. Open the settings of the material and choose **Restrict access > Add restriction > Grade**.
4. Select the grade of the poll room for correct answers, tick **must be <** and enter a percentage, for example 60.
5. Click the eye icon if other students should not see the material at all.

The material appears after cron has updated the grades. It disappears again when the grade rises above the limit. Students without
a grade for correct answers do not get it.

## Analytics and export

![Results of a question](docs/screenshots/analytics.png)

Open the room and choose **Analytics**. The page can show names of students, so don't open it while the projector is on.

- **Participation:** students who answered less than 60% of the questions, or any other percentage you enter. Students who joined
  the course late count from the first question on, as in the grade. Students whose enrolment has ended or is suspended are not
  listed.
- **Questions:** answers and the share of correct answers for each round, newest or hardest questions first. Questions nobody
  answered are not listed.
- **Tables:** participation of all students, or the results of all questions, in every format your site offers for data, by
  default CSV, Excel, ODS, JSON and others. Text that looks like a formula gets an apostrophe in front of it. The JSON format has
  the same field names in every language.
- **PDF report:** the results of all questions without names of students, so you can share it. Words from word clouds appear
  in it as on the projector. Characters that the PDF font of Moodle lacks, such as Chinese ones, need another font on your server.

Single answers are not exported. The figures come from the final counts, so they stay after the clean-up has deleted the
answers. Opening the analytics and downloading files is logged.

## Clean-up after class

By default everything is kept. In the settings of a room you can have answers deleted, the activity hidden, or both, some time
after a question ends. Hiding suits a room that is used in one lecture only.

Answers are deleted only after the grades have been saved. If that fails, the clean-up waits and tries again. Participation,
grades and the final counts of each question are always kept, but students can no longer look up what they answered. Moodle does
not list the grades of a hidden activity in the student's own report. They still count in the course total.

## Backup and course reset

A backup without users contains the settings and the question deck. With users it also contains results, answers and
participation, but not a question that is running. A restored room keeps its PIN unless another room has it. A copy gets a new
one.

A course reset deletes answers, results and participation. Question decks, settings and PINs stay.

## Capabilities

| Capability | Default roles | Allows |
| --- | --- | --- |
| `mod/classpoll:addinstance` | Teacher, manager | Add a poll room to a course |
| `mod/classpoll:view` | Everybody in the course | Open the room |
| `mod/classpoll:vote` | Student | Answer questions |
| `mod/classpoll:control` | Non-editing teacher, teacher, manager | Prepare and ask questions, see and export results and participation |

To try the student side as a teacher, switch your role to student.

## Privacy

The plugin stores answers and how many questions each student answered. No data leaves your server. For anonymous
questions no user ID or time is stored with an answer. A key links students to their answers while the question runs, so
they can change them, and is erased when it ends.

When a student uses the "I am lost" button, the user ID and the time are stored for about 10 to 30 minutes, so nobody counts
twice. People who are not enrolled are stored with a random key of their browser session and never with their account.

Open answers and word clouds appear on the projector without names. A final count is kept with every question. For word clouds it
contains the words that were shown, for pictures the marked places, for open answers only their number.

## Large classes

Phones ask for news every two seconds. Such a request takes three small database queries, all of them for Moodle's own
login session.

In a test with 300 students on one computer (10 PHP processes, MariaDB, Moodle 5.3, file cache), 95% of these requests were
answered within 15 milliseconds and all phones showed a new question after 2.4 seconds at the latest. All 600 answers of two
rounds were saved. Your server and network will differ, so try it before the first big lecture.

- With several web servers, the application cache must be shared, for example with Redis.
- A web server with few PHP processes is the first limit. 300 phones send about 150 requests per second.

## Accessibility

All pages are checked with axe against WCAG 2.2 AA, in light and dark mode and at a width of 320 pixels. The console and the
answer page work with a keyboard. Screen readers announce new questions and saved answers.

## Known limitations

- The filter for offensive words cannot catch everything. An administrator can turn off open answers and word clouds.
- Questions about a picture need sight, even with a description and keyboard control. Offer another way to take part if needed.
- A question always goes to everybody in the room, and its result counts all answers. If the course has separate groups, lecturers
  who may not access all groups see and export the participation of their own groups only.

## Quality

| What | How much (version 1.0.3) |
| --- | --- |
| Unit tests | 250 tests with 1,063 checks, on Moodle 4.5 with MariaDB, 5.0 and 5.3 with PostgreSQL |
| Browser tests | 24 scenarios with 513 steps in Chrome, on Moodle 4.5, 5.0 and 5.3 |
| Votes at the closing moment | 288 votes sent while a question ended: message, result and stored votes agree |
| Load | 100 simulated students on one laptop: a new question reaches half of them within 1.1 seconds, the last one after 2.8 |

Not tested in this version: a real lecture with more than 100 people, MySQL. These numbers do not replace a trial on your own site. The [test plan](docs/TEST_PLAN.md) says how to repeat the tests.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Report security problems as described in [SECURITY.md](SECURITY.md).

## License

GNU GPL v3 or later. Copyright 2026 [Nexterday](https://github.com/Nexterday). Use at your own risk.
