# Changelog

## 0.2.0 (unreleased)

- Repeating cards: daily, weekly, monthly or yearly, every 1 to 99 periods, with an optional last date. Completing the card creates the next one in the first open column (same details, unticked checklist) and moves the repeat to it, inside the same board lock as the move, so it needs no cron and never makes two copies. Due dates step from the original date without month-end drift and skip dates already past. Also applies when cards are completed by removing a column or by choosing a new completion column.
- Files on cards: up to 20 per card through the starter's private storage and checks, reachable only through the card by people on the project, and left off the workspace Files page and its download route. The form shows the real upload limit (the lower of the app setting and PHP's `upload_max_filesize` and `post_max_size`), and an upload over the PHP limit shows a plain "file too large" page.
- Time tracking: start and stop timers (one running timer per person, capped at 24 hours) or log time by hand; card and board totals; a project Time page with week navigation, totals by person and card, running timers and a CSV export with formula-safe cells. Leaving a project or a workspace stops a running timer.
- The demo command adds a weekly repeating card, a file and logged time. The browser pass covers the Time page and the repeat form's errors.
- Updated Laravel to 13.49.

## 0.1.0 (2026-12-22)

- Generated from the shared starter 0.1.0 (Laravel 13.48).
- Projects with their own member lists: workspace membership alone does not open a board. Managers create projects with To do, Doing and Done and choose the completion column.
- Board with ordered cards: one atomic move action for drag and drop and the keyboard Move menu, board row locks, a revision check that answers 409 with refresh and retry, positions in steps of ten, targets limited to the same board.
- Task panel: title, description, date-only due dates in the project timezone, priority, project labels and one assignee from the active project members; edits from an old version write nothing.
- Discussion: plain-text comments, ordered checklists set to explicit values, and a history that lists each successful change once with the actor and local time.
- Progress: open, overdue, completed and reopened totals that match the board, by column and by assignee.
- Column upkeep with relocation of cards before removal, archive and restore for cards, read-only archived projects.
- Optional board polling (`TASKFLOW_POLL_SECONDS`, off by default).
- `taskflow:demo` command with synthetic content.
- Browser pass for check S-T08 in GitHub Actions: headless Chrome at 360 px with long names, keyboard only, plus screenshots at 360 px and 1280 px.
- The `Release package` workflow attaches the install ZIP and its checksum to each published release.
