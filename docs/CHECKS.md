# Checks

Results of the TaskFlow cases (A06-T01 to A06-T06, and the 0.2.0 cases for repeats, files and time) and the shared release cases (S-T01 to S-T10). The shared cases below were updated for 0.2.0.

## Run of 24 December 2026 (IST), TaskFlow 0.2.0 (pre-release)

Environment: Laravel 13.49.0, Livewire 4.4, PHP 8.3.6 (CLI and the PHP built-in web server), Node 22. Databases: MariaDB 10.11.14 and SQLite. The automated suite (172 tests) passed on both; on MariaDB that includes the two-process move race, the new two-process timer race, the installer on a real database and the restore into a second database. MySQL 8.4 and PHP 8.4 run in CI. The browser pass ran in headless Chromium (from the `@sparticuz/chromium` npm package) at 360 x 800 against `php artisan serve` on SQLite: 35 checks, 0 problems.

Upgrade (S-T10): a MariaDB database set up with 0.1.0 (8567a75) and its demo project was migrated to 0.2.0; the cards were unchanged, the new migration rolled back and re-applied cleanly, and the 0.2.0 demo ran on top.

Not run in this environment, and still open: a real shared-hosting account (its upload limits and PHP settings), a real phone, a screen reader and a timer left running across a real day.

### 0.2.0 cases

| Case | Result | Evidence |
| --- | --- | --- |
| R1 Completing a repeating card creates the next one | Pass | `RepeatTest::test_completing_a_weekly_card_creates_the_next_one_with_the_same_details`: same title, description, priority, assignee and labels, an unticked copy of the checklist, due a week after the old due date, in the first open column; the repeat moves to the new card and the board revision rises once. |
| R2 Reopening and completing again makes no second copy | Pass | `RepeatTest::test_reopening_and_completing_the_old_card_does_not_make_a_second_copy`. Completions run inside the board row lock (`ConcurrentMoveTest` covers the lock under real concurrency). |
| R3 Due dates | Pass | `RepeatTest`: 31 January monthly gives 28 February then 31 March (no drift); a late finish skips past dates; with no due date the step counts from the completion day in the project timezone; yearly from 29 February gives 28 February. |
| R4 Last date, departed assignee, other ways of completing | Pass | `RepeatTest`: after the last date no card is made and the repeat ends; an assignee who left the project is not copied; relocating cards into the completion column while removing a column also repeats. |
| R5 Rule validation and access | Pass | `RepeatTest::test_rule_validation_and_removal`, `test_people_off_the_project_cannot_set_a_rule_and_archived_projects_are_read_only`: bad frequency, interval or past last date write nothing; saving the same rule twice records one history line; completed cards cannot start repeating; outsiders get 404, archived projects 403. |
| F1 Card files are private to the project | Pass | `TaskFilesTest::test_workspace_members_off_the_project_cannot_reach_card_files_by_any_route`: a workspace manager who is not on the project gets 404 from the card routes and from the workspace Files download and delete routes, and the Files page does not list the file. A file id from another card is 404. |
| F2 Upload, download, remove | Pass | `TaskFilesTest::test_a_project_member_adds_downloads_and_removes_a_card_file`: random private path, `nosniff`, `no-store` and attachment disposition on download; removing deletes the row and the stored file; both are in the card history. Only the person who added a file or a manager on the project can remove it. |
| F3 Unsafe and oversized files | Pass | `TaskFilesTest::test_unsafe_and_oversized_files_are_rejected_and_nothing_is_kept`: PHP, a PHP file named `.png`, a text file with a script tag and a file over the limit are refused, and nothing is stored. 20 files per card; archived cards take none. The upload limit shown is the lowest of the app setting and PHP's `upload_max_filesize` and `post_max_size` (2 MB on this test server). |
| T1 Timer | Pass | `TimeTrackingTest`: 1 h 29 m 10 s counts as 1h 30m; stopping twice logs once; starting on a second card stops the first; a forgotten timer counts 24 hours at most. `ConcurrentTimerTest` (MariaDB): two processes start timers for one person on two cards at the same moment; exactly one stays running and the other is stopped, not lost. |
| T2 Logging by hand and removal | Pass | `TimeTrackingTest`: 0 minutes, over 24 hours, a future date in the project timezone and a malformed date are refused; notes are trimmed; only the author or a manager on the project removes an entry. |
| T3 Report and CSV | Pass | `TimeTrackingTest::test_the_report_totals_a_week_by_person_and_card_and_exports_csv`: the week runs Monday to Sunday in the project timezone, totals by person and card match the entries, running timers are listed apart, and the CSV neutralizes a card title that starts with `=`. |
| T4 Leaving stops a timer | Pass | `TimeTrackingTest`: removal from the project or from the workspace stops the person's running timer; outsiders get 404 on every time route. |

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
| S-T02 Cross-workspace replay | Pass | `TaskFlowIsolationTest::test_replayed_requests_against_another_workspace_return_404_and_change_nothing`: every TaskFlow route (with the 0.2.0 repeat, file and time routes) replayed with another workspace's board, card, column, check and project ids returns 404 under both workspace addresses; the card, history, activity log, revision, columns, members, check and name are unchanged. A workspace member who is not on a project gets 404 too (`ProjectAccessTest`). Starter `WorkspaceIsolationTest` passes. |
| S-T03 Member removed with an open screen | Pass | See A06-T05. Assignee lists only offer people who are on the project and still active in the workspace. Starter `MembershipTest` passes. |
| S-T04 Hidden fields to raise privileges | Pass | `TaskFlowIsolationTest::test_extra_fields_cannot_change_protected_values`: `board_id`, `column_id`, `completed_at`, `archived_at`, `workspace_id`, `reopen_count`, `version`, `created_by` and `position` sent with an edit or a new card are ignored; members cannot create projects or change a project's setup (403). Starter `PrivilegeEscalationTest` passes. |
| S-T05 Repeat a successful public request | Not applicable | TaskFlow has no public pages. Repeating a write is harmless: a repeated move is refused as stale, a repeated check value records nothing, and a move to the same place writes nothing. |
| S-T06 SMTP and cron disabled | Pass | TaskFlow sends no email and needs no cron: repeating cards are made when a card is completed, not by a scheduled job. `TaskFlowReleaseChecksTest::test_the_board_works_without_mail_or_scheduler`. Starter `MailAndCronOutageTest` passes. |
| S-T07 Disallowed upload and private path | Pass | Card files (0.2.0) go through the starter's checks: see F1 to F3. Starter `PrivateFilesTest` passes. |
| S-T08 Long labels, keyboard and 360 px | Pass | `TaskFlowReleaseChecksTest::test_pages_are_labelled_with_long_names`: every field on the six TaskFlow pages has a label and long names wrap. Browser pass (`tests/Browser/run.mjs`, workflow `Browser pass`): at 360 x 800 with an 82-character workspace name, a 66-character owner name and a 113-character card title, it signed in by keyboard, walked 18 signed-in pages and 3 guest pages with Tab only, and sent 11 forms with bad input: 32 checks, 0 problems (0.1.0). For 0.2.0 the pass also walks the project Time page and the task panel's repeat, files and time sections, and sends the repeat form with an interval of 0: 35 checks, 0 problems. Every control was reached and stayed inside the view, every error was tied to its field, and no page scrolled sideways. Screenshots: [docs/screenshots](screenshots/README.md). |
| S-T09 Restore a snapshot to a separate account | Pass | `TaskFlowReleaseChecksTest::test_taskflow_data_survives_backup_and_restore` (SQLite and MariaDB): all TaskFlow tables, including the 0.2.0 repeat, file and time tables, are in the backup, every table's row count matches after restore, and the card with its check, comment, repeat, file and logged time opens from the restored database. Starter `BackupRestoreTest` passes. |
| S-T10 Upgrade the previous release | Pass | 0.1.0 to 0.2.0 on MariaDB, see the 0.2.0 run above. |

## Problems found and fixed during these checks

- The history put a comment before the changes made in the same second. History now follows the order of writes, with each comment shown on its own line.
- Error messages named the raw fields ("The body field is required"). They now say "comment", "check", "description", "due date" and "assignee".
