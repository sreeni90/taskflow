# Changelog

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
