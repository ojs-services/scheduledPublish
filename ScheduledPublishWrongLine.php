<?php

/**
 * @file ScheduledPublishWrongLine.php
 * Copyright (c) 2026 OJS Services. Distributed under the GNU GPL v3; see LICENSE.
 * @class ScheduledPublishPlugin (placeholder, global namespace)
 * @brief Placeholder shown when this OJS 3.4 / 3.5 package is installed on OJS 3.3.
 *
 * Loaded by index.php on OJS 3.3 only, hence the OJS 3.3 API in this file. It registers no
 * hooks and cannot be enabled; the plugin list shows what happened and what to do. It carries
 * the product's class name because OJS 3.3 checks the loaded object against the class name in
 * the versions table and would otherwise raise an assertion on every request. The package's
 * real class lives in the APP\plugins\generic\scheduledPublish namespace and is never loaded
 * on OJS 3.3, so the two never meet.
 *
 * OJS 3.3's "Upgrade" looks only at the version number, so this 2.x package is accepted
 * over the 1.x plugin and the 2.x version becomes the current record; after that the 1.x
 * package is refused as a downgrade and the plugin cannot even be deleted. The placeholder
 * therefore deletes this product's 2.x version rows and makes its latest 1.x row current
 * again (or writes 1.0.0.0 when there is none). Only this product's rows are touched.
 * It also drops a stale acron task list that still names this product's task classes.
 */

// tara-yoksay: P04 this file runs on OJS 3.3 only (wrong-package placeholder, OJS 3.3 API)
import('lib.pkp.classes.plugins.GenericPlugin');

class ScheduledPublishPlugin extends GenericPlugin
{
    const PRODUCT_TYPE = 'plugins.generic';
    const PRODUCT = 'scheduledPublish';

    /** @copydoc Plugin::register() */
    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);
        if ($success) {
            $this->restoreVersionRecord();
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
        return 'Scheduled Publish: wrong package (this is the OJS 3.4 and 3.5 package)';
    }

    /** @copydoc Plugin::getDescription() */
    public function getDescription()
    {
        return 'This package is made for OJS 3.4 and 3.5 and does nothing on this site. Delete it in this list, then install the OJS 3.3 package (scheduledPublish-ojs3.3) with "Upload a new plugin".';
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
     * Make the latest 1.x version row current again and drop the 2.x rows, so that the
     * OJS 3.3 package installs and this placeholder can be deleted from the list.
     */
    private function restoreVersionRecord()
    {
        try {
            $versionDao = DAORegistry::getDAO('VersionDAO'); /* @var $versionDao VersionDAO */
            $current = $versionDao->getCurrentVersion(self::PRODUCT_TYPE, self::PRODUCT, true);
            if (!$current || $current->getMajor() < 2) {
                return; // nothing to repair
            }
            $versionDao->update(
                'DELETE FROM versions WHERE product_type = ? AND product = ? AND major >= 2',
                [self::PRODUCT_TYPE, self::PRODUCT]
            );
            $history = $versionDao->getVersionHistory(self::PRODUCT_TYPE, self::PRODUCT); // newest first
            $previous = array_shift($history);
            if ($previous) {
                $versionDao->update(
                    'UPDATE versions SET current = 1 WHERE product_type = ? AND product = ? AND major = ? AND minor = ? AND revision = ? AND build = ?',
                    [self::PRODUCT_TYPE, self::PRODUCT, (int) $previous->getMajor(), (int) $previous->getMinor(), (int) $previous->getRevision(), (int) $previous->getBuild()]
                );
            } else {
                import('lib.pkp.classes.site.Version'); // tara-yoksay: P04 OJS 3.3 only
                $versionDao->insertVersion(new Version(
                    1, 0, 0, 0, Core::getCurrentDate(), 1, self::PRODUCT_TYPE, self::PRODUCT,
                    $current->getProductClassName(), $current->getLazyLoad(), $current->getSitewide()
                ), true);
            }
            error_log('scheduledPublish (wrong package): version record restored to the OJS 3.3 line.');
        } catch (Throwable $e) {
            error_log('scheduledPublish (wrong package): could not restore the version record: ' . $e->getMessage());
        }
    }

    /**
     * The acron plugin caches its task list in a setting. If that list still names this
     * product's task classes (whose files the upgrade removed), the task runner fails at
     * the end of every request; drop the list so acron rebuilds it from the plugins that
     * answer its hook, and this placeholder does not.
     */
    private function clearStaleTaskList()
    {
        try {
            $pluginSettingsDao = DAORegistry::getDAO('PluginSettingsDAO'); /* @var $pluginSettingsDao PluginSettingsDAO */
            $tasks = $pluginSettingsDao->getSetting(0, 'acronplugin', 'crontab');
            if ($tasks && strpos(serialize($tasks), 'scheduledPublish') !== false) {
                $pluginSettingsDao->deleteSetting(0, 'acronplugin', 'crontab');
            }
        } catch (Throwable $e) {
            error_log('scheduledPublish (wrong package): could not check the task list: ' . $e->getMessage());
        }
    }
}
