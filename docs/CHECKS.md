# Checks

Results of the TaskFlow cases (A06-T01 to A06-T06) and the shared release cases (S-T01 to S-T10).

## Run of 22 December 2026, TaskFlow 0.1.0 (pre-release)

Environment: Laravel 13.48.0, Livewire 4.4, PHP 8.3.6 (CLI and the PHP built-in web server), Node 22. Databases: MariaDB 10.11.14 and SQLite. The automated suite (146 tests) passed on both; on MariaDB that includes the two-process move race and the restore into a second database. MySQL 8.4 and PHP 8.4 run in CI. The browser pass ran in headless Chromium 158 (from the `@sparticuz/chromium` npm package, as no Chrome download was reachable) at 360 x 800 against `php artisan serve` on SQLite.

Not run in this environment, and still open: a real shared-hosting account, a real SMTP server, a screen reader and a real phone.

## TaskFlow cases

| Case | Result | Evidence |
| --- | --- | --- |
| A06-T01 Move two cards with the same starting revision | Pass | `MoveTest::test_a_second_move_from_the_same_revision_is_refused_with_409_and_a_retry`: the second move gets 409 (HTML with "Try the move again" and "Refresh board", and JSON with the current revision); nothing moves and no history is written; the retry with the new revision succeeds. `ConcurrentMoveTest` (MariaDB): two processes queue on the same board row lock and move different cards from the same revision; exactly one commits, the other is refused, the revision rises by one and only the winner has history lines. |
| A06-T02 Target column from a different project | Pass | `MoveTest::test_a_target_column_from_another_project_moves_nothing_and_writes_no_activity`: the card's column, position, board and completion time, the history, the workspace activity log and both boards' revisions are unchanged (HTML and JSON). `TaskFlowIsolationTest` repeats it across workspaces. |
| A06-T03 Complete and then reopen a card | Pass | `MoveTest::test_moving_into_the_completion_column_sets_completed_at_and_moving_out_clears_it`: `completed_at` is set, then cleared; the open total rises by one and the reopened total is one. |
| A06-T04 Remove a column holding active cards | Pass | `ColumnsTest::test_removing_a_column_with_active_cards_asks_for_a_relocation_and_keeps_the_cards`: without a target the column stays, the cards keep their order and the settings page asks where to move "its 2 cards"; with a target the cards follow the cards already there and the column is removed. The completion column and the last column cannot be removed; archived cards move with the column and restore to a valid one. |
| A06-T05 Revoke access with the task panel open | Pass | `ProjectAccessTest::test_revoking_access_with_the_task_panel_open_makes_the_next_comment_or_edit_fail`: after removal from the workspace the next comment and edit return 404 and save nothing. Removal from the project alone has the same effect (`test_removing_someone_from_the_project_ends_their_access_and_unassigns_their_open_cards`). |
| A06-T06 Move a task using only the keyboard | Pass | `MoveTest::test_keyboard_move_menu_forms_move_the_card_and_the_page_order_matches_the_saved_order`: the fields of two Move menu buttons, read from the rendered board, are sent as they are; afterwards the card order on the page equals the saved order. The browser pass reaches every Move menu by Tab at 360 px. |

Ticket completion conditions: project membership restricts access on its own (`ProjectAccessTest`, A06-01); assignees, labels and dates survive refresh (`TaskDetailsTest`, A06-02); drag and keyboard use one move action (`resources/js/board.js` submits the same form, A06-03); history lists each successful change once, and repeating a check's value or a failed write records nothing (`DiscussionTest`, A06-04); completed, overdue and reopened totals agree with the cards on the board (`ProgressTest`, A06-05). The handbook demo runs end to end in `DemoCommandTest`.

## Shared cases

| Case | Result | Evidence |
| --- | --- | --- |
| S-T01 Installer without a secret, then after setup | Pass | Starter `InstallerTest`, unchanged in this app, passes. |
| S-T02 Cross-workspace replay | Pass | `TaskFlowIsolationTest::test_replayed_requests_against_another_workspace_return_404_and_change_nothing`: every TaskFlow route replayed with another workspace's board, card, column, check and project ids returns 404 under both workspace addresses; the card, history, activity log, revision, columns, members, check and name are unchanged. A workspace member who is not on a project gets 404 too (`ProjectAccessTest`). Starter `WorkspaceIsolationTest` passes. |
| S-T03 Member removed with an open screen | Pass | See A06-T05. Assignee lists only offer people who are on the project and still active in the workspace. Starter `MembershipTest` passes. |
| S-T04 Hidden fields to raise privileges | Pass | `TaskFlowIsolationTest::test_extra_fields_cannot_change_protected_values`: `board_id`, `column_id`, `completed_at`, `archived_at`, `workspace_id`, `reopen_count`, `version`, `created_by` and `position` sent with an edit or a new card are ignored; members cannot create projects or change a project's setup (403). Starter `PrivilegeEscalationTest` passes. |
| S-T05 Repeat a successful public request | Not applicable | TaskFlow has no public pages. Repeating a write is harmless: a repeated move is refused as stale, a repeated check value records nothing, and a move to the same place writes nothing. |
| S-T06 SMTP and cron disabled | Pass | TaskFlow sends no email and has no timed feature: `TaskFlowReleaseChecksTest::test_the_board_works_without_mail_or_scheduler`. Starter `MailAndCronOutageTest` passes. |
| S-T07 Disallowed upload and private path | Pass | TaskFlow adds no upload. Starter `PrivateFilesTest` passes. |
| S-T08 Long labels, keyboard and 360 px | Pass | `TaskFlowReleaseChecksTest::test_pages_are_labelled_with_long_names`: every field on the six TaskFlow pages has a label and long names wrap. Browser pass (`tests/Browser/run.mjs`, workflow `Browser pass`): at 360 x 800 with an 82-character workspace name, a 66-character owner name and a 113-character card title, it signed in by keyboard, walked 18 signed-in pages and 3 guest pages with Tab only, and sent 11 forms with bad input: 32 checks, 0 problems. Every control was reached and stayed inside the view, every error was tied to its field, and no page scrolled sideways. Screenshots: [docs/screenshots](screenshots/README.md). |
| S-T09 Restore a snapshot to a separate account | Pass | `TaskFlowReleaseChecksTest::test_taskflow_data_survives_backup_and_restore` (SQLite and MariaDB): all ten TaskFlow tables are in the backup, every table's row count matches after restore, and the card with its check and comment opens from the restored database. Starter `BackupRestoreTest` passes. |
| S-T10 Upgrade the previous release | Not applicable | 0.1.0 is the first TaskFlow release. The TaskFlow migration rolls back and re-applies cleanly on MariaDB. |

## Problems found and fixed during these checks

- The history put a comment before the changes made in the same second. History now follows the order of writes, with each comment shown on its own line.
- Error messages named the raw fields ("The body field is required"). They now say "comment", "check", "description", "due date" and "assignee".
