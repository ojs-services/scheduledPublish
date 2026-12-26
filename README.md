# Scheduled Publish

[Türkçe](README_TR.md)

Generic plugin for **OJS 3.3.0.x** (reference: 3.3.0-22). OJS 3.4 and 3.5 have their own package.

Scheduled Publish publishes issues and articles automatically when their scheduled date and time arrive. The editor sets the moment; OJS does the rest, with no server cron job.

## What it does

**Issues.** In the form of an unpublished issue (*Issues → Future Issues → Edit*) a *Scheduled publication* field sits next to volume, number and year: the date is chosen from a calendar, the time from a list. When the time comes, the issue is published exactly as if an editor had clicked *Publish Issue* and confirmed the dialog with its default settings:

- public identifiers (DOI, URN) are assigned as the dialog would;
- the open-access date is set under a delayed-open-access policy;
- the `IssueGridHandler::publishIssue` hook runs, so other plugins react as on a manual publish;
- the issue becomes the **current issue**;
- the issue's **scheduled articles are published**, and an article without a date gets the issue's date;
- the reader notification follows **OJS's own rule** (the dialog's default: on). If Issue Contributor Notify is installed and enabled in the journal, its rule applies instead, as on a manual publish.

The issue's publication date is the **scheduled time**, not the moment the task happened to run.

**Articles.** An article scheduled with a future publication date is published when that date arrives, but only once its issue is published. An article in an unpublished issue waits for the issue; an article whose date is later than the issue's publication is not published with the issue but on its own date.

**Grid.** The Future Issues grid gets a *Scheduled* column: the scheduled time, *Publishing…* while the task runs, or *Not published!* when the tolerance window has passed.

## Scheduling in the issue form

- **Where:** in the *Identification* part of the form, to the right of volume, number and year; on a narrow window directly under that row.
- **Date:** click the field and choose a day from OJS's calendar. Days before today cannot be chosen. The field shows the date in the journal's date format.
- **Time:** a list with a time every half hour. Choosing a date sets 09:00; for today it sets the next half hour, and times that have passed cannot be chosen. A schedule saved with another time (14:10, for example) keeps it: that time is in the list, and saving the form does not change the schedule.
- **Clear:** empties both fields; saving the form then cancels the schedule.
- "Today" and "now" follow the time zone of the OJS installation, not the browser's. The form names the time zone.
- One short sentence is always visible; the rest (cancelling, the first visit and the tolerance window, the current issue, the reader notification) opens with *Details*. Warnings stay visible: tasks not running, issue not published, issue being published, articles with a later date, time zone not set.
- The server checks every save again: a date and time that are not valid or not in the future are refused, and the form says why.
- The calendar shows month and day names in the interface language where the browser knows it, otherwise in English.

## How the time is handled

- Date and time are entered and stored in the **time zone of the OJS installation** (`time_zone` in `config.inc.php`, else PHP's). The form says which one.
- The tasks run through **OJS's own task runner** (the acron plugin), at the end of page requests, at most once a minute. A scheduled issue is published on the first visit to the site after its time, usually within a minute. No cron job is needed and none is recommended.
- **Tolerance window** (site setting, default 24 hours): if the task runs late (no visitors, server down, plugin disabled), the issue is still published within the window, with the scheduled time as its publication date. Later than that it is **not** published; the issue form and the grid show a warning, and the issue can be rescheduled or published by hand.
- **Cancel:** press *Clear* in the issue form and save. Publishing the issue by hand also cancels the schedule.
- **One publish:** a claim on the issue prevents two overlapping runs from publishing it twice. An interrupted run is retried after 30 minutes.
- **Runner check:** the issue form and the settings page warn when the plugin's tasks have not run for an hour or the acron plugin is disabled. Right after installation the warning may show until the first run.
- **While an issue is being published** (a few seconds, shown as *Publishing…*) its schedule is locked: the issue form can still be saved, but the date and time cannot be changed.
- **Time zone and cron:** if `config.inc.php` sets no `time_zone`, the issue form and the settings page say so. OJS then uses PHP's default, which can differ between the web server and the command line; set `time_zone` if a cron job runs the tasks.
- **Event log:** the articles published with a scheduled issue are logged under the user who scheduled the issue, as on a manual publish by that editor. An article published on its own date by the article task is logged under the user of the request that ran the task runner (none on the command line); the task log names the article.
- **Interface language:** the plugin ships English, Turkish and Spanish. In any other interface language, and for any text a translation lacks, the plugin's texts appear in English instead of raw keys; OJS's own texts are not affected.

## Requirements

- OJS 3.3.0.x; PHP 7.4–8.2. Tested on OJS 3.3.0-22 with PHP 7.4, 8.1 and 8.2.
- The **acron** plugin (shipped with OJS) must be enabled: it is OJS's task runner.
- No `config.inc.php` changes, no database tables, no email templates.

## Installation

Sign in as site administrator, open *Website → Plugins → Upload a new plugin*, upload the `.tar.gz` package and enable **Scheduled Publish** in the generic plugins list. The plugin is site-wide: enabled once, it applies to every journal. Its only setting (the tolerance window) is in the plugin's *Settings* link.

Upgrading from an earlier version: in the generic plugins list open the plugin's *Upgrade* action and upload the new package (not *Upload a new plugin*, which refuses an existing plugin). Schedules already saved are kept. Coming from 1.1.0.0, the existing behaviour (publishing articles whose date has arrived) continues and the new tasks join the task runner's list on the first page request after the upgrade.

**Before disabling or removing the plugin,** check the articles left in the *Scheduled* state with a future date and the issues with a schedule: without the plugin OJS 3.3 publishes neither (it runs no such task). Publish them by hand, or leave the plugin enabled until their dates have passed. A schedule is kept while the plugin is disabled and, within the tolerance window, runs when the plugin is enabled again.

**Wrong package.** If this OJS 3.3 package is uploaded to an OJS 3.4 or 3.5 site, or the OJS 3.4–3.5 package to an OJS 3.3 site, the plugin list shows a row *Scheduled Publish: wrong package* that cannot be enabled and does nothing else. On OJS 3.3 it also repairs the plugin's version record, so the right package installs again afterwards. Delete that row, then upload the right package with *Upload a new plugin*. Should the task runner still list the old tasks, open the acron plugin's *Reload Scheduled Tasks*.

## Removing the plugin

Deleting the plugin removes its files and its version record. It leaves behind, harmlessly: its site settings in `plugin_settings` (`toleranceHours`, `lastRunAt`, `cronTabFlushedFor`; on sites that had 1.1.0.0 also `cronTabFlushed`), the scheduling fields of scheduled or expired issues in `issue_settings` (names starting with `scheduledPublish`), and the run records of its two tasks in `scheduled_tasks` (from 1.1.0.0 also the row of `lib.pkp.classes.task.PublishSubmissions`). They can be deleted by hand.

If the plugin's texts show as `##…##` after a downgraded copy was reinstalled with the very same package, clear the data caches (*Administration → Clear Data Caches*).

## Who schedules

Scheduling is part of the issue form, so it follows OJS's own permission: journal managers (and site administrators) who can edit and publish issues.

## Logs

Every run writes to OJS's scheduled task log (`files_dir/scheduledTaskLogs/ScheduledPublish*.log`): the issue published, the scheduled and actual time and the user who scheduled it, how many articles were published or kept waiting, the reader notification with a start line (number of users) and a finish line (a missing finish line means the run was interrupted), and any step that failed.

## License

GNU GPL v3. See [LICENSE](LICENSE).
