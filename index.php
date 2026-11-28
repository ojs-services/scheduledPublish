<?php

/**
 * @file index.php
 * Copyright (c) 2026 OJS Services. Distributed under the GNU GPL v3; see LICENSE.
 * @brief Wrapper for the Scheduled Publish plugin (OJS 3.3 package).
 */

// This package is for OJS 3.3. OJS 3.4 and 3.5 load their namespaced core at bootstrap,
// long before any plugin; the class is tested without autoloading on purpose. There a
// placeholder is returned: it shows in the plugin list, adds no hooks and cannot be enabled.
if (class_exists('PKP\core\PKPApplication', false)) {
    require_once __DIR__ . '/ScheduledPublishWrongLine.php';
    return new \APP\plugins\generic\scheduledPublish\ScheduledPublishWrongLinePlugin();
}

require_once('ScheduledPublishPlugin.inc.php');

return new ScheduledPublishPlugin();
