<?php

/**
 * @file index.php
 * Copyright (c) 2026 OJS Services. Distributed under the GNU GPL v3; see LICENSE.
 * @brief Wrapper for the Scheduled Publish plugin (OJS 3.4 and 3.5 package).
 */

// This package is for OJS 3.4 and 3.5, whose namespaced core is loaded at bootstrap; the
// class is tested without autoloading on purpose. On OJS 3.3 a placeholder is returned
// instead: it shows in the plugin list, adds no hooks, cannot be enabled, and repairs the
// version record so that the OJS 3.3 package can be installed again.
if (!class_exists('PKP\core\PKPApplication', false)) {
    require_once __DIR__ . '/ScheduledPublishWrongLine.php';
    return new ScheduledPublishWrongLinePlugin();
}

require_once __DIR__ . '/ScheduledPublishPlugin.php';

return new \APP\plugins\generic\scheduledPublish\ScheduledPublishPlugin();
