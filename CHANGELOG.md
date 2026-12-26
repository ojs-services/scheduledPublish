# Changelog

Requires OJS 3.3.0.x; PHP 7.4–8.2. OJS 3.4 and 3.5 have their own package; a package does not work on the other line.

## 1.3.0.0 — 2026-12-27

The scheduling fields of the issue form: a new place, a calendar and a time list. How a schedule is stored, the tasks, the publishing itself, the grid column and the settings page are unchanged; schedules already saved are kept.

- **Place.** The fields sit in the *Identification* part of the form, to the right of volume, number and year (under that row on a narrow window), not at the end of the form. They have the height and alignment of the neighbouring fields. Where that row is not found, the fields stay at the end of the form and work the same.
- **Date.** OJS's own calendar (jQuery UI) opens on the field. Days before today cannot be chosen. The field shows the journal's date format (a format without a day, month or year is shown as `YYYY-MM-DD`); the value sent is `YYYY-MM-DD`.
- **Time.** A list with a time every half hour. Choosing a date sets 09:00, for today the next half hour; times that have passed today cannot be chosen, and after 23:30 the earliest day is tomorrow. A schedule saved with another time (14:10) keeps it: the time is in the list and saving the form does not change the schedule.
- **Clear** empties both fields; saving then cancels the schedule.
- **OJS's clock.** "Today" and "now" in the form follow the time zone of the OJS installation, not the browser's.
- **Shorter text.** One sentence is always visible; the informative lines (cancelling, first visit and tolerance window, current issue, reader notification, Issue Contributor Notify) open with *Details*. The warnings stay outside: tasks not running, not published, being published and locked, articles with a later date, time zone not set, and the line saying for when the issue is scheduled.
- **Refusals are shown.** When the server refuses a schedule (not valid, not in the future, locked), the form now says why next to the fields; the core form has no error list of its own.
- **After a failed validation** of any field the form comes back with the date and time that were chosen, also when they had been cleared.
- **While a task publishes the issue** the calendar and the list are disabled; the stored date and time are still sent, so saving the form changes nothing.
- The calendar shows month and day names in the interface language where the browser knows it (English otherwise), stays inside a narrow window, and Escape closes the calendar without closing the form.
- Texts: new and changed lines in English, Turkish and Spanish; the line asking for a date as `YYYY-MM-DD` now asks to choose from the calendar and the list.
- Documentation: the issue form, upgrading.

## 1.2.0.5 — 2026-11-28

Closing round; no new features.

- **English fallback.** In an interface language the plugin has no file for, and for any text a translation lacks, the plugin's texts appear in English instead of `##key##`. OJS's own texts are not affected.
- **Locale cache.** The compiled copies of the plugin's locale files are refreshed when the files change, also when the package is older than the site's last compile; new texts no longer show as raw keys after an update.
- **Wrong package.** Installed on OJS 3.4 or 3.5, this package shows an inert *wrong package* row in the plugin list instead of disappearing, and clears a stale task list; the row carries the plugin's own class name, so OJS's plugin loader accepts it silently. On a site that once had the OJS 3.4–3.5 package, the version record is put back on that line so the row can be deleted and the right package installed. `version.xml` declares the compatible OJS versions (3.3.0.x).
- **Form and lock.** The schedule is locked while a task publishes the issue; the form reloads the stored state before the issue is saved, so a form opened earlier cannot overwrite a running publication; a past time is refused in every save path.
- **Event log.** The articles published with a scheduled issue are logged under the user who scheduled it.
- **Tasks.** Due issues and due articles are found with one query over all journals, and only the due articles are loaded. The reader notification logs a start line with the number of users and a finish line, and closes the visitor's response first where the server allows it (PHP-FPM).
- **Settings.** The settings handler itself checks the site administrator role, POST and the CSRF token, in addition to OJS's plugin grid policy.
- **Time zone.** The issue form and the settings page say when `config.inc.php` sets no `time_zone`.
- Warnings use OJS's notification markup instead of inline styles.
- The issue form's line about articles with a later date passes its number as `total` (was `count`), the same as the OJS 3.4–3.5 package.
- Documentation: wrong package, removing the plugin and leftover data, event log, time zone and cron, interface language.

## 1.2.0.1 — 2026-11-08

Fixes from the first-release review; no new features.

- **Escaping.** Every value the plugin prints in the issue form and the settings page (scheduled time, note, time-zone label) is HTML-escaped.
- **Runner warning.** The issue form and the settings page warn when the plugin's tasks have not run for an hour or the acron plugin is disabled, so a schedule is not made on a site where nothing would publish it. The warning may show briefly after installation, until the first run.
- **Interrupted issue publication.** An article left in the Scheduled state without a date (the issue was published, the article step failed) now takes the issue's date in the article task instead of waiting forever.
- **Multi-journal sites.** Public identifier plugins are always loaded for the issue's own journal, also when the task runs during a request of another journal.
- **Wrong line.** The package no longer fails on OJS 3.4 or 3.5: `index.php` returns nothing there, and OJS reports the plugin as not loadable.
- The "publishing" flag is shared by all plugin instances, so the manual-publish hook cannot clear a schedule during a run.
- Documentation: upgrade through the plugin's *Upgrade* action; check scheduled articles before disabling the plugin.

## 1.2.0.0 — 2026-11-08

Issue scheduling, and a safer article task.

- **Issues can be scheduled.** The form of an unpublished issue (Issues → Future Issues → Edit) has a publication date and time. When the time comes the issue is published with its articles, exactly as with "Publish Issue": public identifiers, open-access date, the publish hook for other plugins, current issue, reader notification under OJS's own rule. The issue's publication date is the scheduled time.
- **"Scheduled" column** in the Future Issues grid shows the scheduled time, "Publishing…" or "Not published!".
- **Articles with a date later than the issue** are not published with the issue; each is published on its own date (OJS 3.3 already behaves so; the plugin's article task now completes it).
- **Article task waits for the issue.** An article whose date has arrived is published only when its issue is published (or it has no issue). The core task that version 1.1.0.0 registered published regardless and emptied the article's date when the issue was unpublished.
- **Journal context for tasks.** Publishing runs with the article's or issue's journal in the request, so publication hooks of other plugins (ORCID, DOI, search index, Issue Contributor Notify) work as on a manual publish.
- **Tolerance window** (site setting, default 24 hours): a late run still publishes within the window; later than that the issue is not published and its form shows a warning.
- **One issue, one publish:** a claim on the issue prevents two overlapping runs from publishing it twice; an abandoned claim is retried after 30 minutes.
- **Tasks run at most once a minute** through OJS's task runner. Version 1.1.0.0 used `hour="*"`, which the task runner on PHP 7 reads as "once a day".
- Locales: English, Turkish, Spanish.

## 1.1.0.0 — 2026-09-15

- Registers OJS's own PublishSubmissions task with the task runner so that an article scheduled with a future date is published when the date arrives. OJS ships the task but never registers it.
