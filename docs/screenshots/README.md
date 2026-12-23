# TaskFlow screenshots

Taken by the browser pass (`tests/Browser/run.mjs`, check S-T08) on a fresh install with deliberately long names, so wrapping is visible. Each screen is shown at 360 px (phone) and 1280 px (desktop), full page. The data comes from `php artisan taskflow:demo` and `tests/Browser/seed.php` and is synthetic.

To take them again, run the `Browser pass` workflow from the Actions tab and download the `browser-pass` artifact, or run the script locally against `php artisan serve` with `CHROME_PATH` pointing at a Chrome or Chromium binary.

| Screen | 360 px | 1280 px |
| --- | --- | --- |
| Project list | <img src="projects-360.png" alt="Project list at 360 px" width="180"> | <img src="projects-1280.png" alt="Project list at 1280 px" width="420"> |
| Board | <img src="board-360.png" alt="Board at 360 px" width="180"> | <img src="board-1280.png" alt="Board at 1280 px" width="420"> |
| Task panel with repeat, files, time, checklist and discussion | <img src="task-360.png" alt="Task panel at 360 px" width="180"> | <img src="task-1280.png" alt="Task panel at 1280 px" width="420"> |
| Project time | <img src="time-360.png" alt="Project time at 360 px" width="180"> | <img src="time-1280.png" alt="Project time at 1280 px" width="420"> |
| Progress | <img src="progress-360.png" alt="Progress at 360 px" width="180"> | <img src="progress-1280.png" alt="Progress at 1280 px" width="420"> |
| Project settings | <img src="settings-360.png" alt="Project settings at 360 px" width="180"> | <img src="settings-1280.png" alt="Project settings at 1280 px" width="420"> |
| Members | <img src="members-360.png" alt="Members at 360 px" width="180"> | <img src="members-1280.png" alt="Members at 1280 px" width="420"> |
| Board with an empty card title | <img src="board-error-360.png" alt="Board with an empty card title at 360 px" width="180"> | <img src="board-error-1280.png" alt="Board with an empty card title at 1280 px" width="420"> |
