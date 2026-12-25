# Upgrading

Notes for administrators and developers. Changes for users are in [CHANGELOG.md](CHANGELOG.md).

## 1.0.3

- Nothing to set up. New column `counted` in `classpoll_responses`. It is 1 for answers that are part of the final result. The upgrade
  sets it for all questions that have ended, which can take a moment on sites with very many answers.
- Backups of earlier versions can be restored as before.

## 1.0.1

- Nothing to set up. The upgrade adds the risks "personal" and "spam" to `mod/classpoll:control` and "spam" to `mod/classpoll:vote`.
  Roles and permissions do not change. If you gave `mod/classpoll:control` to a role of your own, check who has it: it shows the
  participation of named students.

## 1.0.0

- Nothing to set up. The database tables, the web services and their fields are the same as in 1.0.0-rc2.

## 1.0.0-rc2

- Nothing to set up. The Moodle App keeps copies of screens for a while. If a student still sees the old error, pulling the screen
  down loads the new one.

## 1.0.0-rc1

- Nothing to set up. The database tables, the web services and their fields are the same as in 0.7.0.

## 0.7.0

- Offensive words are hidden from now on. To keep showing everything, turn off "Hide offensive words" in the site settings.
- Word clouds of questions that have already ended stay as they are.
- Uploaded pictures are processed with the GD extension, which Moodle requires anyway. The Exif extension is needed to turn photos
  upright.
- New column `picturetext` in `classpoll_questions`. The column `correct` holds the areas of a picture as a list of rectangles.
- Web services: the state and the results have the new fields `picture` and `picturetext`, the results also `spots` and `areas`.
  The kind of a question can be `picture`. Its answers are two numbers from 0 to 1000, for example `437,200`.

## 0.6.0

- Nothing changes until you change the new settings under **Site administration > Plugins > Activity modules > Class poll**.
- "Delete answers at the latest after" also applies to existing rooms and to answers that are already older. It is off by default.
- The Moodle App picks up the activity after students log in to the app again or refresh the site there.
- Web services: `mod_classpoll_open_room` is new. It exchanges a changing PIN for a pass, because the app has no browser session.
  `mod_classpoll_get_state`, `mod_classpoll_submit_vote` and `mod_classpoll_signal_confusion` take the pass as a new optional
  parameter `pass`. These four services belong to the official mobile service.
- `error:kindoff` is a new error when a question of a kind is asked that the site has turned off.

## 0.5.0

- Nothing to set up. The analytics also cover questions asked before the upgrade.
- Whoever has the capability `mod/classpoll:control` can now open the analytics and download the participation of named students.
  Email addresses and other identity fields follow the site setting "Show user identity" and the capability
  `moodle/site:viewuseridentity`.

## 0.4.0

- Existing rooms keep working as before. Turn on the "I am lost" button, the discussion timer and the changing PIN in their
  settings. New rooms start with the button and a timer of two minutes.
- "Discuss and ask again" is now called "Ask again". With a timer there is a second button, "Discuss".
- Open rooms need the new site setting "Allow open rooms", which is off.
- Web services: `mod_classpoll_get_entry`, `mod_classpoll_signal_confusion`, `mod_classpoll_visitor_state`,
  `mod_classpoll_visitor_vote` and `mod_classpoll_visitor_confusion` are new. The last three run without login and need a
  signed ticket. Results have the new fields `discussing`, `seconds`, `lost` and `recap`, the state has `discussing`.
  `mod_classpoll_control_session` knows the new actions `discuss` and `reopen`.
- In rooms with a changing PIN, `get_state` and `submit_vote` answer with `error:notadmitted` until the user has entered it.

## 0.3.0

- Existing rooms get no grades and no clean-up until you turn them on in their settings.
- Participation of earlier lectures counts as soon as you enter points. Correct answers count from this version on.
- New scheduled task "Clean up poll rooms after class", every 15 minutes. It also ends questions that have been running for a
  day. Grades and completion are updated by an ad hoc task after a question ends, so cron must run.

## 0.2.0

- Existing rooms let students look up their own and the correct answers. Questions asked before the upgrade have no correct
  answer, so only their own answers appear. Change this in the settings of the room.
- Web services: `mod_classpoll_ask_question` is new. Results have the new fields `questionid`, `qtype`, `solvable`,
  `solution`, `words`, `texts` and `note`, and `correct` for each bar. The state has `qtype` and `maxlength`.
  `mod_classpoll_submit_vote` returns the answer as it was saved, which may differ from what was sent.

## 0.1.0

First development version, nothing to upgrade from. The database tables and web services may still change before 1.0.0.
