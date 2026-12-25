# Changelog

## 1.0.3 (2026-12-25)

- The result, the participation and the message on the phone always agree at the moment a question ends. Before, a student could in
  rare cases read "Voting is paused or has ended" although the answer was counted, or see the previous answer in the review although the new one
  was counted.

## 1.0.2 (2026-12-25)

- Votes sent at the very moment a question ends are counted or refused. Before, students could read "saved" although their vote was
  missing in the result.
- Separate groups: teachers who may not see all groups find only the students of their own groups in the participation table, its
  downloads and the report. Before, they saw the names and email addresses of all students. Results of questions still count everybody.
- Questions typed on the console may contain characters such as "<". Before, a question like "Is n<30 enough?" was refused.
- Long answers stand below each other on the answer screen, not in narrow columns. On the console they stand above the bars on phones
  and tablets, so the bars stay readable.
- A refused action, such as a click on a question that another tab has already ended, no longer leaves a database transaction open
  and an entry in the error log.
- The links to the question deck and the analytics no longer touch the buttons above them.
- The list of questions to import no longer touches the category field, and the deck leaves room between labels and answers.

## 1.0.1

- Moodle now shows the risks of two permissions where administrators assign them: asking questions and seeing results gives access
  to personal data, and typed answers appear on the projector. Who may do what stays the same.

## 1.0.0

- First stable release. No changes to the functions since 1.0.0-rc2.
- Checked on an iPhone and an Android phone, in the browser and in the Moodle App, and with a screen reader.

## 1.0.0-rc2

- Moodle App: the answer screen works. Before, students only got the message "Template has some errors and cannot be displayed".
- Moodle App: the mark in a picture can be moved with the arrow keys and sent with Enter, as in the browser. The picture shows when
  it has the focus, and the position is read aloud.
- Moodle App: input fields no longer touch the text above them.
- Tested on PostgreSQL 17, on Moodle 5.1 and 5.2, and in the Moodle App 5.2.

## 1.0.0-rc1

- Screen readers announce a new question, a new round and the end of a question to students who are waiting.
- Keyboard users keep their place on the console after every action. Before, they had to start again at the top of the page.
- Long words in answers no longer break in the middle on phones.
- Phones could show an old state for up to 30 seconds if they asked for it at the very moment the lecturer changed something.
- Tested with 300 students at once, in dark mode on Moodle 5.3 and with an upgrade from the first version on Moodle 4.5 and 5.3.
- The README has pictures and advice for large classes.

## 0.7.0

- Questions about a picture: students mark a place, the projector shows a heat map. Correct areas can be marked in the picture.
- Word clouds count entries that mean the same together: capital letters, punctuation, articles and plurals no longer split them.
- Offensive words in word clouds and open answers stay off the projector. Administrators can add words or turn this off.
- The README explains how to offer extra material to students who got many questions wrong.

## 0.6.0

- Site settings for colour, logo and look of the projector. Any colour works, it is adjusted where text would be hard to read.
- Administrators choose what new rooms start with, and can turn off single features.
- Limit for the whole site after which answers are deleted, also in rooms that keep everything.
- Moodle App: students answer questions, say that they are lost and look up their answers without leaving the app.

## 0.5.0

- Analytics for lecturers: average participation, students with low participation, and the results of every question.
- Second rounds are compared with the first by their share of correct answers.
- Download participation or results as CSV, Excel, ODS or JSON.
- Printable PDF report with the results of all questions and without names of students.

## 0.4.0

- "I am lost" button for students. The projector shows when a recap would help, but not who asked for it.
- Discussion timer: pause voting, count down on the projector and open the next round by itself.
- Changing PIN: two characters of the PIN and the QR code change every 15 seconds.
- The course page shows whether a question is running. Students find a link to it on pages of the course.
- Open rooms: people who are not enrolled can take part, with or without an account. An administrator has to allow this.

## 0.3.0

- Grades for participation and, if wanted, for correct answers. Each has its own points, category and grade to pass.
- Completion rule: answer a number of questions.
- Clean-up after class: delete answers, hide the activity, or both, after a delay. Grades are saved first.
- A question that was never ended ends by itself after a day.
- Backup, restore, duplication and course reset.

## 0.2.0

- Question deck: prepare questions with correct answers, put them in order and ask them one after the other.
- New kinds of questions: number, word cloud and open answer, prepared or on the spot.
- Import multiple choice and true/false questions from the question bank.
- Show the correct answer on the projector, separately from the results.
- Students can look up their own and the correct answers after a question has ended. A room setting limits this.

## 0.1.0

First development version.

- Poll rooms: one activity serves a whole course.
- Students join with a QR code or a four-character PIN and answer on a page without site navigation.
- Instant questions: A to D, A to E, true or false, yes or no, scale from 1 to 5.
- Projector console with live counts, hidden results until they are shown, pause, full screen and a dark or light look.
- Second rounds after a discussion, compared with the round before.
- Anonymous answers with credit for taking part.
- Privacy API: export and deletion of personal data.
