# Upgrading

Notes for administrators and developers. Changes for users are in [CHANGELOG.md](CHANGELOG.md).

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
