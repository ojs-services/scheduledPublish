<?php

/**
 * @file plugins/generic/scheduledPublish/ScheduledPublishPlugin.inc.php
 * Copyright (c) 2026 OJS Services. Distributed under the GNU GPL v3; see LICENSE.
 * @class ScheduledPublishPlugin
 * @brief Publishes issues and articles automatically when their scheduled date and time arrive.
 *
 * Site-wide plugin for OJS 3.3. It adds a date (calendar) and a time (list) to the issue form
 * of an unpublished issue, next to volume, number and year, a "Scheduled" column to the Future Issues grid, and two scheduled tasks that run
 * through OJS's own task runner (the acron plugin): one publishes due issues exactly as the
 * "Publish Issue" action does, the other publishes articles whose date has arrived, in
 * published issues only.
 */

import('lib.pkp.classes.plugins.GenericPlugin');

class ScheduledPublishPlugin extends GenericPlugin
{
    /** Must match version.xml; used to refresh the task runner's cached task list once per version. */
    const VERSION = '1.3.0.0';

    /** Tolerance window: hours after the scheduled time within which a late run still publishes. */
    const TOLERANCE_DEFAULT = 24;
    const TOLERANCE_MIN = 1;
    const TOLERANCE_MAX = 168;

    /** Issue Contributor Notify: first version that applies its journal defaults without its dialog. */
    const ICN_PRODUCT = 'issueContributorNotify';
    const ICN_PLUGIN_NAME = 'issuecontributornotifyplugin';
    const ICN_MIN_VERSION = '1.5.4.0';

    /** @var ScheduledPublishPlugin|null */
    private static $_instance = null;

    /** @var bool Hooks are registered once per request, however often OJS instantiates the plugin. */
    private static $_hooksRegistered = false;

    /** @var bool True while the publisher runs, so the publishIssue hook leaves the schedule to it (shared by all instances). */
    private static $_publishing = false;

    /** The task runner is considered stalled when no task ran for this long. */
    const RUNNER_STALE_SECONDS = 3600;

    /** The time list of the issue form offers a time every this many minutes. */
    const TIME_STEP_MINUTES = 30;

    /** This product's locale keys start with this. */
    const LOCALE_PREFIX = 'plugins.generic.scheduledPublish.';

    /** @var ScheduledPublishSchedule|null */
    private $_schedule = null;

    /**
     * @copydoc Plugin::register()
     */
    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);
        if (!$success) {
            return false;
        }
        self::$_instance = $this;
        $this->_refreshLocaleCache();
        $this->addLocaleData();

        if (self::$_hooksRegistered) {
            return true;
        }
        self::$_hooksRegistered = true;

        // The task runner asks every plugin for its tasks; answer even when disabled so
        // the task list is complete the moment the plugin is enabled.
        HookRegistry::register('AcronPlugin::parseCronTab', [$this, 'callbackParseCronTab']);

        if (!Config::getVar('general', 'installed') || defined('RUNNING_UPGRADE') || !$this->getEnabled()) {
            return true;
        }

        $this->_refreshTaskRunnerOnce();

        // Scheduling data travels with the issue (issue_settings).
        HookRegistry::register('issuedao::getAdditionalFieldNames', [$this, 'callbackIssueFieldNames']);

        // Issue form: fields, reading, validation, saving.
        HookRegistry::register('Templates::Editor::Issues::IssueData::AdditionalMetadata', [$this, 'callbackIssueFormFields']);
        HookRegistry::register('issueform::readuservars', [$this, 'callbackIssueFormReadUserVars']);
        HookRegistry::register('issueform::validate', [$this, 'callbackIssueFormValidate']);
        HookRegistry::register('issueform::execute', [$this, 'callbackIssueFormExecute']);

        // A manual publish ends the schedule.
        HookRegistry::register('IssueGridHandler::publishIssue', [$this, 'callbackIssuePublished']);

        // "Scheduled" column in the Future Issues grid.
        HookRegistry::register('futureissuegridhandler::initfeatures', [$this, 'callbackGridFeatures']);

        return true;
    }

    /** @return ScheduledPublishPlugin|null The instance OJS registered in this request. */
    public static function getInstance()
    {
        if (self::$_instance) {
            return self::$_instance;
        }
        $plugin = PluginRegistry::getPlugin('generic', 'scheduledpublishplugin');
        if (!$plugin) {
            PluginRegistry::loadCategory('generic');
            $plugin = PluginRegistry::getPlugin('generic', 'scheduledpublishplugin');
        }
        return $plugin ?: self::$_instance;
    }

    /** @copydoc Plugin::isSitePlugin() */
    public function isSitePlugin()
    {
        return true;
    }

    /** @copydoc Plugin::getName() */
    public function getName()
    {
        return 'scheduledpublishplugin';
    }

    /** @copydoc Plugin::getDisplayName() */
    public function getDisplayName()
    {
        return __('plugins.generic.scheduledPublish.displayName');
    }

    /** @copydoc Plugin::getDescription() */
    public function getDescription()
    {
        return __('plugins.generic.scheduledPublish.description');
    }

    /** @copydoc Plugin::getActions() */
    public function getActions($request, $actionArgs)
    {
        $actions = parent::getActions($request, $actionArgs);
        if (!$this->getEnabled()) {
            return $actions;
        }
        $router = $request->getRouter();
        import('lib.pkp.classes.linkAction.request.AjaxModal');
        array_unshift($actions, new LinkAction(
            'settings',
            new AjaxModal(
                $router->url($request, null, null, 'manage', null, ['verb' => 'settings', 'plugin' => $this->getName(), 'category' => 'generic']),
                $this->getDisplayName()
            ),
            __('manager.plugins.settings'),
            null
        ));
        return $actions;
    }

    /** @copydoc Plugin::manage() */
    public function manage($args, $request)
    {
        if ($request->getUserVar('verb') === 'settings') {
            // The plugin grid's policy already requires a site administrator for a
            // site-wide plugin; the handler checks again, and a save must be a POST
            // with a valid CSRF token before the form is even read.
            import('lib.pkp.classes.security.Validation');
            if (!$request->getUser() || !Validation::isSiteAdmin()) {
                return new JSONMessage(false);
            }
            $this->import('classes.ScheduledPublishSettingsForm');
            $form = new ScheduledPublishSettingsForm($this);
            if ($request->getUserVar('save')) {
                if (!$request->isPost() || !$request->checkCSRF()) {
                    return new JSONMessage(false);
                }
                $form->readInputData();
                if ($form->validate()) {
                    $form->execute();
                    import('classes.notification.NotificationManager');
                    $notificationManager = new NotificationManager();
                    $notificationManager->createTrivialNotification($request->getUser()->getId());
                    return new JSONMessage(true);
                }
            } else {
                $form->initData();
            }
            return new JSONMessage(true, $form->fetch($request));
        }
        return parent::manage($args, $request);
    }

    //
    // Settings and helpers
    //

    /** @return int Hours */
    public function getToleranceHours()
    {
        $hours = (int) $this->getSetting(CONTEXT_ID_NONE, 'toleranceHours');
        if ($hours < self::TOLERANCE_MIN || $hours > self::TOLERANCE_MAX) {
            return self::TOLERANCE_DEFAULT;
        }
        return $hours;
    }

    /** @return ScheduledPublishSchedule */
    public function getSchedule()
    {
        if (!$this->_schedule) {
            $this->import('classes.ScheduledPublishSchedule');
            $this->_schedule = new ScheduledPublishSchedule();
        }
        return $this->_schedule;
    }

    /** @param $publishing bool */
    public function setPublishing($publishing)
    {
        self::$_publishing = (bool) $publishing;
    }

    /** Called by the tasks on every run, so the forms can tell whether the runner is alive. */
    public function markTaskRun()
    {
        $this->updateSetting(CONTEXT_ID_NONE, 'lastRunAt', Core::getCurrentDate(), 'string');
    }

    /**
     * Whether the task runner looks stalled: the tasks never ran, ran more than an hour ago,
     * or the acron plugin (OJS's task runner) is disabled.
     * @return bool
     */
    public function isTaskRunnerStale()
    {
        $lastRun = (string) $this->getSetting(CONTEXT_ID_NONE, 'lastRunAt');
        if (!$lastRun || strtotime($lastRun) < time() - self::RUNNER_STALE_SECONDS) {
            return true;
        }
        $pluginSettingsDao = DAORegistry::getDAO('PluginSettingsDAO'); /* @var $pluginSettingsDao PluginSettingsDAO */
        return !$pluginSettingsDao->getSetting(CONTEXT_ID_NONE, 'acronplugin', 'enabled');
    }

    /** @return string The time zone OJS uses for dates (config.inc.php time_zone, else PHP's). */
    public function getTimeZoneLabel()
    {
        return date_default_timezone_get();
    }

    /**
     * Whether config.inc.php names a time zone. Without it OJS falls back to PHP's, which
     * differs between the web server and the command line on many servers.
     * @return bool
     */
    public function isTimeZoneConfigured()
    {
        return (bool) Config::getVar('general', 'time_zone');
    }

    /**
     * English fallback for this product's own texts (OJS 3.3 shows ##key## for a missing
     * key): the English file goes FIRST. OJS searches the registered files from the last
     * one back, so the language's own file wins and anything it lacks comes from English.
     * The product's files hold only its own keys, so OJS's translations are never touched.
     * @copydoc Plugin::getLocaleFilename()
     */
    public function getLocaleFilename($locale)
    {
        $files = (array) parent::getLocaleFilename($locale);
        $english = $this->getPluginPath() . '/locale/en_US/locale.po';
        if ($locale !== 'en_US' && file_exists($english)) {
            array_unshift($files, $english);
        }
        return $files;
    }

    /**
     * OJS 3.3 recompiles a locale file only when the .po file is newer than the compiled
     * copy; package files carry the time the package was built, so an installation made
     * after the site's last compile would keep the old texts and show new keys as ##key##.
     * When the signature (size and time) of this product's locale files changes, its own
     * compiled copies are removed; nothing else in the cache is touched.
     */
    private function _refreshLocaleCache()
    {
        $dir = $this->getPluginPath() . '/locale';
        $files = [];
        foreach ((array) @scandir($dir) as $locale) {
            if ($locale !== '.' && $locale !== '..' && is_file("$dir/$locale/locale.po")) {
                $files[] = "$dir/$locale/locale.po"; // the path string OJS itself uses, hence the same cache name
            }
        }
        $signature = '';
        foreach ($files as $file) {
            $signature .= $file . ':' . filesize($file) . ':' . filemtime($file) . ';';
        }
        $signature = md5($signature);
        import('lib.pkp.classes.cache.CacheManager');
        $cacheDir = CacheManager::getFileCachePath();
        $marker = $cacheDir . DIRECTORY_SEPARATOR . 'scheduledPublish' . DIRECTORY_SEPARATOR . 'locale-files.txt';
        if (@file_get_contents($marker) === $signature) {
            return;
        }
        foreach ($files as $file) {
            @unlink($cacheDir . DIRECTORY_SEPARATOR . 'fc-locale-' . md5($file) . '.php');
        }
        if (!is_dir(dirname($marker))) {
            @mkdir(dirname($marker), 0775, true);
        }
        @file_put_contents($marker, $signature);
    }

    /**
     * Format a stored date/time for display, with the journal's own formats.
     * @param $dateString string Y-m-d H:i:s
     * @param $context Context|null
     * @return string
     */
    public function formatDateTime($dateString, $context = null)
    {
        $timestamp = strtotime((string) $dateString);
        if (!$timestamp) {
            return (string) $dateString;
        }
        $format = $context ? $context->getLocalizedDateTimeFormatShort() : '%Y-%m-%d %H:%M';
        if (function_exists('PHP81_BC\\strftime')) {
            return \PHP81_BC\strftime($format, $timestamp);
        }
        return @strftime($format, $timestamp);
    }

    /**
     * How Issue Contributor Notify will behave on a scheduled publish in this journal.
     * @return string 'none' (not installed or not enabled here), 'auto' (applies its journal
     *   defaults without its dialog), 'manual' (older version: the announcement is sent by hand)
     */
    public function getIcnStatus($contextId)
    {
        $versionDao = DAORegistry::getDAO('VersionDAO'); /* @var $versionDao VersionDAO */
        $version = $versionDao->getCurrentVersion('plugins.generic', self::ICN_PRODUCT, true);
        if (!$version) {
            return 'none';
        }
        $pluginSettingsDao = DAORegistry::getDAO('PluginSettingsDAO'); /* @var $pluginSettingsDao PluginSettingsDAO */
        if (!$pluginSettingsDao->getSetting((int) $contextId, self::ICN_PLUGIN_NAME, 'enabled')) {
            return 'none';
        }
        return version_compare($version->getVersionString(), self::ICN_MIN_VERSION, '>=') ? 'auto' : 'manual';
    }

    /**
     * Short status text for the grid column.
     * @param $issue Issue
     * @return string
     */
    public function getIssueStatusLabel($issue)
    {
        $schedule = $this->getSchedule();
        $state = $schedule->getState($issue);
        if (!$state || $issue->getPublished()) {
            return '';
        }
        $request = Application::get()->getRequest();
        $at = $this->formatDateTime($schedule->getAt($issue), $request->getContext());
        switch ($state) {
            case ScheduledPublishSchedule::STATE_SCHEDULED:
                return __('plugins.generic.scheduledPublish.grid.scheduled', ['at' => $at]);
            case ScheduledPublishSchedule::STATE_PROCESSING:
                return __('plugins.generic.scheduledPublish.grid.processing', ['at' => $at]);
            case ScheduledPublishSchedule::STATE_EXPIRED:
                return __('plugins.generic.scheduledPublish.grid.expired', ['at' => $at]);
        }
        return '';
    }

    /**
     * Articles of the issue that are scheduled with a date later than now; they will not
     * come out with the issue but on their own date.
     * @return int
     */
    public function countFutureDatedArticles($issue)
    {
        import('classes.submission.Submission');
        $count = 0;
        $now = time();
        $submissions = Services::get('submission')->getMany([
            'contextId' => $issue->getJournalId(),
            'issueIds' => $issue->getId(),
            'status' => STATUS_SCHEDULED,
        ]);
        foreach ($submissions as $submission) {
            foreach ((array) $submission->getData('publications') as $publication) {
                if ($publication->getData('status') !== STATUS_SCHEDULED || (int) $publication->getData('issueId') !== (int) $issue->getId()) {
                    continue;
                }
                $date = $publication->getData('datePublished');
                if ($date && strtotime($date) > $now) {
                    $count++;
                }
            }
        }
        return $count;
    }

    //
    // Hook callbacks
    //

    /**
     * Add this plugin's task file to the task runner's list.
     * @see PKPAcronPlugin::_parseCrontab()
     */
    public function callbackParseCronTab($hookName, $args)
    {
        if ($this->getEnabled() || !Config::getVar('general', 'installed')) {
            $taskFilesPath = & $args[0];
            $taskFilesPath[] = $this->getPluginPath() . DIRECTORY_SEPARATOR . 'scheduledTasks.xml';
        }
        return false;
    }

    /** Register the scheduling fields as issue settings, so IssueDAO saves and loads them. */
    public function callbackIssueFieldNames($hookName, $args)
    {
        $fieldNames = & $args[1];
        $this->import('classes.ScheduledPublishSchedule');
        foreach (ScheduledPublishSchedule::fieldNames() as $name) {
            $fieldNames[] = $name;
        }
        return false;
    }

    /** Append the scheduling fields to the issue form (template hook). */
    public function callbackIssueFormFields($hookName, $args)
    {
        $smarty = $args[1];
        $output = & $args[2];

        $issue = $smarty->getTemplateVars('issue');
        if (!$issue || !is_a($issue, 'Issue') || $issue->getPublished()) {
            return false;
        }
        $request = Application::get()->getRequest();
        $context = $request->getContext();
        if (!$context || (int) $context->getId() !== (int) $issue->getJournalId()) {
            return false;
        }

        $vars = $this->getIssueFormVars($issue, $context);
        // After a failed validation the form is redrawn with what the user chose, also when
        // that was nothing (the fields were cleared). The date field is always sent, so a
        // string here means the form was submitted. Anything that is not a date or a time
        // is shown as empty; the server refused it already.
        $typedDate = $smarty->getTemplateVars('scheduledPublishDate');
        if (is_string($typedDate) && !$vars['scheduledPublishLocked']) {
            $typedTime = $smarty->getTemplateVars('scheduledPublishTime');
            $vars['scheduledPublishDate'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($typedDate)) ? trim($typedDate) : '';
            $vars['scheduledPublishTime'] = is_string($typedTime) && preg_match('/^\d{2}:\d{2}$/', trim($typedTime)) ? trim($typedTime) : '';
        }
        // The core template shows no error list; say here why the schedule was refused.
        $errors = $smarty->getTemplateVars('errors');
        $vars['scheduledPublishError'] = is_array($errors) && isset($errors['scheduledPublishDate']) ? (string) $errors['scheduledPublishDate'] : '';
        $vars['scheduledPublishTimes'] = $this->getTimeOptions($vars['scheduledPublishTime']);
        $vars['scheduledPublishDateFormat'] = $this->getCalendarDateFormat($smarty->getTemplateVars('dateFormatShort'));
        $vars['scheduledPublishAssets'] = $this->getTemplateResource('issueFormAssets.tpl');
        $smarty->assign($vars);
        $output .= $smarty->fetch($this->getTemplateResource('issueFormFields.tpl'));
        return false;
    }

    /**
     * Template variables for issueFormFields.tpl.
     * @return array
     */
    public function getIssueFormVars($issue, $context)
    {
        $schedule = $this->getSchedule();
        $state = $schedule->getState($issue);
        $at = $schedule->getAt($issue);
        $timestamp = $at ? strtotime($at) : false;

        $byName = '';
        if ($userId = $schedule->getBy($issue)) {
            $userDao = DAORegistry::getDAO('UserDAO'); /* @var $userDao UserDAO */
            $user = $userDao->getById($userId);
            $byName = $user ? $user->getFullName() : '';
        }

        $currentIssueLabel = '';
        $issueDao = DAORegistry::getDAO('IssueDAO'); /* @var $issueDao IssueDAO */
        $current = $issueDao->getCurrent($context->getId());
        if ($current && (int) $current->getId() !== (int) $issue->getId()) {
            $currentIssueLabel = $current->getIssueIdentification();
        }

        $storedDate = $timestamp && $state !== ScheduledPublishSchedule::STATE_EXPIRED ? date('Y-m-d', $timestamp) : '';
        $storedTime = $timestamp && $state !== ScheduledPublishSchedule::STATE_EXPIRED ? date('H:i', $timestamp) : '';

        return [
            'scheduledPublishState' => $state ?: '',
            'scheduledPublishAtFormatted' => $at ? $this->formatDateTime($at, $context) : '',
            'scheduledPublishDate' => $storedDate,
            'scheduledPublishTime' => $storedTime,
            // The stored schedule, which the form never makes unselectable, and OJS's own
            // clock: "today" and "now" in the form follow OJS's time zone, not the browser's.
            'scheduledPublishOrigDate' => $storedDate,
            'scheduledPublishOrigTime' => $storedTime,
            'scheduledPublishNow' => date('Y-m-d\TH:i:s'),
            'scheduledPublishLocked' => $state === ScheduledPublishSchedule::STATE_PROCESSING,
            'scheduledPublishLocale' => AppLocale::getLocale(),
            'scheduledPublishByName' => $byName,
            'scheduledPublishTimeZone' => $this->getTimeZoneLabel(),
            'scheduledPublishToleranceHours' => $this->getToleranceHours(),
            'scheduledPublishFutureArticles' => $this->countFutureDatedArticles($issue),
            'scheduledPublishCurrentIssue' => $currentIssueLabel,
            'scheduledPublishIcn' => $this->getIcnStatus($context->getId()),
            'scheduledPublishRunnerWarning' => $this->isTaskRunnerStale(),
            'scheduledPublishTimeZoneUnset' => !$this->isTimeZoneConfigured(),
        ];
    }

    /**
     * The journal's short date format in the notation of the jQuery UI calendar. A format the
     * core cannot convert, or one without a day, month or year, gives the ISO form.
     * @param $phpFormat mixed the template's dateFormatShort
     * @return string
     */
    public function getCalendarDateFormat($phpFormat)
    {
        $format = '';
        if (is_string($phpFormat) && $phpFormat !== '' && method_exists('PKPString', 'dateformatPHP2JQueryDatepicker')) {
            $format = (string) PKPString::dateformatPHP2JQueryDatepicker($phpFormat);
        }
        $letters = preg_replace("/'[^']*'/", '', $format);
        $complete = strpos($letters, 'd') !== false && stripos($letters, 'm') !== false && strpos($letters, 'y') !== false;
        return $complete ? $format : 'yy-mm-dd';
    }

    /**
     * The times of the form's list: every half hour, plus the given time when it is not one
     * of them (a schedule stored as 14:10 stays 14:10).
     * @param $selected string HH:MM or ''
     * @return array
     */
    public function getTimeOptions($selected = '')
    {
        $times = [];
        for ($minutes = 0; $minutes < 24 * 60; $minutes += self::TIME_STEP_MINUTES) {
            $times[] = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
        }
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $selected) && !in_array($selected, $times, true)) {
            $times[] = $selected;
            sort($times);
        }
        return $times;
    }

    /** Read the scheduling fields with the issue form. */
    public function callbackIssueFormReadUserVars($hookName, $args)
    {
        $vars = & $args[1];
        $vars[] = 'scheduledPublishDate';
        $vars[] = 'scheduledPublishTime';
        return false;
    }

    /** Validate the scheduling fields: a valid date and time, in the future. */
    public function callbackIssueFormValidate($hookName, $args)
    {
        $form = $args[0];
        $issue = isset($form->issue) ? $form->issue : null;
        if (!$issue || $issue->getPublished()) {
            return false;
        }
        $date = trim((string) $form->getData('scheduledPublishDate'));
        $time = trim((string) $form->getData('scheduledPublishTime'));
        $this->import('classes.ScheduledPublishSchedule');
        $schedule = $this->getSchedule();
        // While a task is publishing the issue (state "processing", a few seconds) the
        // schedule is locked: the form may be saved, but not with a changed time.
        $schedule->reload($issue);
        $locked = $schedule->getState($issue) === ScheduledPublishSchedule::STATE_PROCESSING;
        if ($date === '' && $time === '') {
            if ($locked) {
                $form->addError('scheduledPublishDate', __('plugins.generic.scheduledPublish.form.locked'));
                $form->addErrorField('scheduledPublishDate');
            }
            return false;
        }
        $at = ScheduledPublishSchedule::parseInput($date, $time);
        if ($at === null) {
            $form->addError('scheduledPublishDate', __('plugins.generic.scheduledPublish.form.invalid'));
            $form->addErrorField('scheduledPublishDate');
            return false;
        }
        $existing = $schedule->getAt($issue);
        if ($locked && $existing !== $at) {
            $form->addError('scheduledPublishDate', __('plugins.generic.scheduledPublish.form.locked'));
            $form->addErrorField('scheduledPublishDate');
            return false;
        }
        // Keep an existing schedule as it is even if its time has passed meanwhile; only a
        // new or changed time has to be in the future.
        if ($existing !== $at && strtotime($at) <= time()) {
            $form->addError('scheduledPublishDate', __('plugins.generic.scheduledPublish.form.past'));
            $form->addErrorField('scheduledPublishDate');
        }
        return false;
    }

    /**
     * Save the scheduling fields with the issue. The hook fires twice in OJS 3.3: from the
     * generic Form::execute() without the issue, and from IssueForm::execute() with the issue,
     * just before the issue is saved; only the second call does the work.
     */
    public function callbackIssueFormExecute($hookName, $args)
    {
        $form = $args[0];
        $issue = isset($args[1]) && is_a($args[1], 'Issue') ? $args[1] : null;
        if (!$issue || !$issue->getId() || $issue->getPublished()) {
            return false;
        }
        $schedule = $this->getSchedule();
        $date = trim((string) $form->getData('scheduledPublishDate'));
        $time = trim((string) $form->getData('scheduledPublishTime'));

        // The core saves the whole object right after this hook: start from what is stored
        // now, not from what the object was loaded with (a claim may have happened since).
        $schedule->reload($issue);
        if ($schedule->getState($issue) === ScheduledPublishSchedule::STATE_PROCESSING) {
            return false; // locked while a task publishes the issue
        }

        if ($date === '' && $time === '') {
            if ($schedule->getState($issue)) {
                $schedule->clear($issue);
            }
            return false;
        }
        $at = ScheduledPublishSchedule::parseInput($date, $time);
        if ($at === null) {
            return false; // refused by validate()
        }
        $existing = $schedule->getAt($issue);
        if ($existing === $at && $schedule->getState($issue) === ScheduledPublishSchedule::STATE_SCHEDULED) {
            return false; // unchanged
        }
        if ($existing !== $at && strtotime($at) <= time()) {
            return false; // a past time is never accepted, also where no validate hook ran (new issue)
        }
        $request = Application::get()->getRequest();
        $user = $request->getUser();
        $schedule->set($issue, $at, $user ? $user->getId() : null);
        return false;
    }

    /** A manual publish (or the publisher itself) ends the schedule. */
    public function callbackIssuePublished($hookName, $args)
    {
        if (self::$_publishing) {
            return false; // the publisher clears the schedule itself, after the issue is saved
        }
        $issue = $args[0];
        if ($issue && is_a($issue, 'Issue') && $this->getSchedule()->getState($issue)) {
            $this->getSchedule()->clear($issue);
        }
        return false;
    }

    /** Add the "Scheduled" column feature to the Future Issues grid. */
    public function callbackGridFeatures($hookName, $args)
    {
        $features = & $args[3];
        $this->import('classes.ScheduledPublishGridFeature');
        $features[] = new ScheduledPublishGridFeature($this);
        return false;
    }

    //
    // Private
    //

    /**
     * The task runner caches the task list; when this plugin is enabled from the plugin
     * grid the runner refreshes it, but not when it is enabled any other way, and not when
     * a new version brings new tasks. Clear the cache once per plugin version.
     */
    private function _refreshTaskRunnerOnce()
    {
        if ($this->getSetting(CONTEXT_ID_NONE, 'cronTabFlushedFor') === self::VERSION) {
            return;
        }
        // Record first, so a site without the acron plugin does not retry on every request.
        $this->updateSetting(CONTEXT_ID_NONE, 'cronTabFlushedFor', self::VERSION, 'string');
        $pluginSettingsDao = DAORegistry::getDAO('PluginSettingsDAO'); /* @var $pluginSettingsDao PluginSettingsDAO */
        $pluginSettingsDao->deleteSetting(CONTEXT_ID_NONE, 'acronplugin', 'crontab');
    }
}
