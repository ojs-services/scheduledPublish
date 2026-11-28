<?php

/**
 * @file ScheduledPublishWrongLine.php
 * Copyright (c) 2026 OJS Services. Distributed under the GNU GPL v3; see LICENSE.
 * @class ScheduledPublishPlugin (placeholder)
 * @brief Placeholder shown when this OJS 3.3 package is installed on OJS 3.4 or 3.5.
 *
 * Loaded by index.php on OJS 3.4 and 3.5 only. It registers no hooks and cannot be enabled;
 * the plugin list shows what happened and what to do. It carries the product's class name in
 * the namespace OJS 3.4+ expects, because the plugin registry checks the loaded object against
 * the class name stored in the versions table and would otherwise log an error on every request.
 * The real OJS 3.3 class of the same short name (ScheduledPublishPlugin.inc.php, global) is never
 * loaded on these versions. It also drops a stale acron task list
 * that still names this package's task classes (a site upgraded from OJS 3.3 with the old
 * plugin folder in place), so the task runner does not try to load them.
 *
 * A site that once had the OJS 3.4-3.5 package (2.x) and deleted it keeps its version rows
 * with current = 0. If this 1.x package is then uploaded, the core copies the files but refuses
 * the version row as a downgrade, and the plugin grid fails on every load while it tries to
 * register the folder. The placeholder therefore makes the newest 2.x row current again, so the
 * grid lists this row and it can be deleted; the OJS 3.4-3.5 package then installs as usual.
 * Only this product's rows are touched. The repair runs from getCurrentVersion(), which the
 * plugin grid asks right before it would register the folder, and not from register(): the
 * installer also registers the plugin while it installs, and a repair at that moment would
 * leave a current 2.x row behind after the core has refused the package and removed the files.
 */

namespace APP\plugins\generic\scheduledPublish;

use PKP\db\DAORegistry;
use PKP\plugins\GenericPlugin;

class ScheduledPublishPlugin extends GenericPlugin
{
    public const PRODUCT_TYPE = 'plugins.generic';
    public const PRODUCT = 'scheduledPublish';

    /** @copydoc Plugin::register() */
    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);
        if ($success) {
            $this->clearStaleTaskList();
        }
        return $success;
    }

    /**
     * The plugin grid asks for the current version and, when there is none, registers the
     * folder's version itself, which fails as a downgrade when a 2.x row exists. Repair first.
     * @copydoc Plugin::getCurrentVersion()
     */
    public function getCurrentVersion()
    {
        $this->restoreVersionRecord();
        return parent::getCurrentVersion();
    }

    /** @copydoc Plugin::getName() */
    public function getName()
    {
        return 'scheduledpublishplugin';
    }

    /** @copydoc Plugin::getDisplayName() */
    public function getDisplayName()
    {
        return 'Scheduled Publish: wrong package (this is the OJS 3.3 package)';
    }

    /** @copydoc Plugin::getDescription() */
    public function getDescription()
    {
        return 'This package is made for OJS 3.3 and does nothing on this site. Delete it in this list, then install the package for OJS 3.4 and 3.5 (scheduledPublish-ojs3.4-3.5) with "Upload a new plugin".';
    }

    /** @copydoc Plugin::isSitePlugin() */
    public function isSitePlugin()
    {
        return true;
    }

    /** @copydoc LazyLoadPlugin::getCanEnable() */
    public function getCanEnable()
    {
        return false;
    }

    /** Shown as off; the stored "enabled" setting is left alone for the right package. */
    public function getEnabled($contextId = null)
    {
        return false;
    }

    /**
     * No current version row but a 2.x row in the history: make the newest 2.x row current
     * again, before the plugin grid tries to register this folder's 1.x version and fails.
     */
    private function restoreVersionRecord(): void
    {
        try {
            /** @var \PKP\site\VersionDAO $versionDao */
            $versionDao = DAORegistry::getDAO('VersionDAO');
            if ($versionDao->getCurrentVersion(self::PRODUCT_TYPE, self::PRODUCT)) {
                return; // nothing to repair
            }
            $history = $versionDao->getVersionHistory(self::PRODUCT_TYPE, self::PRODUCT); // newest first
            $newest = array_shift($history);
            if (!$newest || (int) $newest->getMajor() < 2) {
                return; // no 2.x record: the core registers this folder's version itself
            }
            $versionDao->update(
                'UPDATE versions SET current = 1 WHERE product_type = ? AND product = ? AND major = ? AND minor = ? AND revision = ? AND build = ?',
                [self::PRODUCT_TYPE, self::PRODUCT, (int) $newest->getMajor(), (int) $newest->getMinor(), (int) $newest->getRevision(), (int) $newest->getBuild()]
            );
            error_log('scheduledPublish (wrong package): version record restored to the OJS 3.4-3.5 line.');
        } catch (\Throwable $e) {
            error_log('scheduledPublish (wrong package): could not restore the version record: ' . $e->getMessage());
        }
    }

    /**
     * The acron plugin (OJS 3.4) caches its task list in a setting. If that list still
     * names this product's task classes, drop it; acron rebuilds the list from the plugins
     * that answer its hook, and this placeholder does not.
     */
    private function clearStaleTaskList(): void
    {
        try {
            /** @var \PKP\plugins\PluginSettingsDAO $pluginSettingsDao */
            $pluginSettingsDao = DAORegistry::getDAO('PluginSettingsDAO');
            $tasks = $pluginSettingsDao->getSetting(0, 'acronplugin', 'crontab');
            if ($tasks && strpos(serialize($tasks), 'scheduledPublish') !== false) {
                $pluginSettingsDao->deleteSetting(0, 'acronplugin', 'crontab');
            }
        } catch (\Throwable $e) {
            error_log('scheduledPublish (wrong package): could not check the task list: ' . $e->getMessage());
        }
    }
}
