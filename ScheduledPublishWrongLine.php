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
 */

namespace APP\plugins\generic\scheduledPublish;

use PKP\db\DAORegistry;
use PKP\plugins\GenericPlugin;

class ScheduledPublishPlugin extends GenericPlugin
{
    /** @copydoc Plugin::register() */
    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);
        if ($success) {
            $this->clearStaleTaskList();
        }
        return $success;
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
