# TaskFlow

A self-hosted Kanban board for small teams: assign work, move cards between stages and see what got done. Board order stays the same for everyone, even when teammates move cards at the same moment.

Status: **0.1.0, ready to tag**. Built on the shared [Laravel SaaS Starter](https://github.com/sreeni90/laravel-saas-starter) 0.1.0 (see `STARTER_VERSION` and `.starter-origin`). Names and the support matrix are provisional until the release checks pass on real hosts.

## The workflow

1. **Projects.** Managers create a project with three starting columns (To do, Doing, Done) and choose which one marks a card complete. Each project has its own member list: being in the workspace is not enough to open a board.
2. **Board.** Members add cards, reorder them and move them between columns, by drag and drop or with each card's keyboard **Move** menu. Both send the same move: the board row is locked, the revision the page was loaded at is compared, positions are renumbered in steps of ten, and the completion time, history and revision change together. A move from an out-of-date page answers **409** and offers to refresh or try again; a target from another board is refused and writes nothing.
3. **Task panel.** Title, description, a date-only due date in the project timezone, priority, labels and one assignee, who must be an active project member. Two people saving the same card from the same version cannot overwrite each other.
4. **Discussion.** Plain-text comments and an ordered checklist. A check is set to an explicit value, never toggled. The history lists each successful change once, with who did it and the time in the reader's timezone.
5. **Progress.** Open, overdue, completed and reopened totals, by column and by assignee. Archived cards are left out and a reopened card counts as open.
6. **Upkeep.** Managers rename, reorder, add and remove columns. A column that still holds cards is removed only together with a move of those cards. Archived cards can be restored to their column. An archived project is read-only.

The board refreshes after every write. Optional polling (`TASKFLOW_POLL_SECONDS`, off by default) offers a refresh when a teammate changes the board, so small hosts carry no background requests.

### Demo

```bash
php artisan taskflow:demo acme
```

Adds a "Site launch" project with every active member of the workspace `acme`, labels, a logo card with two of three checks ticked, an overdue card and a completed one. Following the handbook: invite a second person, assign them the logo card, tick the last check, move it to Done with the keyboard Move menu, reopen it, then compare the board with Progress. All demo content is synthetic.

### Limits in 0.1.0

- One board per project, no public boards, no live presence, recurring tasks, Gantt charts, attachments on cards or time tracking.
- TaskFlow sends no email of its own and needs no cron.

## What comes from the starter

Accounts with email verification, workspaces with member, manager and owner roles, invitations, private files, an email outbox, a browser installer gated by a one-time secret, and portable `starter:backup` / `starter:restore` ZIPs. All of it runs on ordinary shared hosting.

## Screenshots

At 360 px, from the keyboard-only browser pass (more, and 1280 px versions, in [docs/screenshots](docs/screenshots/README.md)):

<p>
<img src="docs/screenshots/board-360.png" alt="Board at 360 px" width="200">
<img src="docs/screenshots/task-360.png" alt="Task panel at 360 px" width="200">
<img src="docs/screenshots/progress-360.png" alt="Progress at 360 px" width="200">
</p>

## Requirements

| Component | Supported targets |
| --- | --- |
| PHP | 8.3 and 8.4 (web and CLI) |
| Laravel | 13.48 (security fixes until March 17, 2028) |
| Database | MySQL 8.4 or MariaDB 10.11, InnoDB, utf8mb4 |
| Services | SMTP recommended, cron optional. No Redis, queue worker, daemon or Docker. |

Tested in development on PHP 8.3 with MariaDB 10.11 and SQLite. MySQL 8.4 and PHP 8.4 run in CI. See [docs/CHECKS.md](docs/CHECKS.md).

## Download and install

Each [release](https://github.com/sreeni90/taskflow/releases) has an install ZIP, `taskflow-<version>-install.zip`, and its `.sha256` file. The `Release package` workflow builds both from the release's tag and attaches them when the release is published. The ZIP holds production dependencies and compiled assets, so the host needs neither Composer nor npm. Follow [docs/INSTALL.md](docs/INSTALL.md) to upload it and run the browser installer.

To install from source instead, run `composer install --no-dev --optimize-autoloader`, then `npm ci && npm run build`, then follow "Source checkout" in [docs/INSTALL.md](docs/INSTALL.md). `scripts/build-release.sh <version>` builds the same ZIP locally.

## Quick start for developers

```bash
composer install && npm ci && npm run build
cp .env.example .env && php artisan key:generate
# set DB_* in .env
php artisan migrate
php artisan starter:install
php artisan serve
php artisan test
```

## Documentation

- [Install](docs/INSTALL.md): release ZIP with the browser installer, or a source checkout
- [Hosting](docs/HOSTING.md): host checklist, cron, troubleshooting
- [Upgrade](docs/UPGRADE.md) and [Backup and recovery](docs/RECOVERY.md)
- [Architecture](docs/ARCHITECTURE.md) and [Generating an application](docs/GENERATING-AN-APP.md)
- [Checks](docs/CHECKS.md) and the [release checklist](docs/release-checklist.md)
- [Contributing](CONTRIBUTING.md), [Security policy](SECURITY.md), [Changelog](CHANGELOG.md)

## License

MIT. See [LICENSE](LICENSE) and [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
