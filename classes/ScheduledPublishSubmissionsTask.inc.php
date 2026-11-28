<?php

/**
 * @file classes/ScheduledPublishSubmissionsTask.inc.php
 * Copyright (c) 2026 OJS Services. Distributed under the GNU GPL v3; see LICENSE.
 * @class ScheduledPublishSubmissionsTask
 * @brief Scheduled task: publishes articles whose publication date has arrived.
 *
 * Same job as the core's PublishSubmissions task, which OJS ships but never registers,
 * with two differences: an article is published only when its issue is published (or it
 * has no issue), and the request carries the article's journal while it is published.
 *
 * The due articles are found with one query over all journals (ids only); objects are
 * loaded only for the articles that are actually due, so the minute-by-minute idle run
 * costs one query however many scheduled articles the site holds.
 */

import('lib.pkp.classes.scheduledTask.ScheduledTask');
import('plugins.generic.scheduledPublish.classes.ScheduledPublishContext');

use Illuminate\Database\Capsule\Manager as Capsule;

class ScheduledPublishSubmissionsTask extends ScheduledTask
{
    /** @copydoc ScheduledTask::getName() */
    public function getName()
    {
        return __('plugins.generic.scheduledPublish.task.submissions');
    }

    /** @copydoc ScheduledTask::executeActions() */
    protected function executeActions()
    {
        $plugin = ScheduledPublishPlugin::getInstance();
        if (!$plugin || !$plugin->getEnabled()) {
            $this->addExecutionLogEntry('Scheduled Publish plugin is not enabled; nothing to do.', SCHEDULED_TASK_MESSAGE_TYPE_NOTICE);
            return true;
        }

        $plugin->markTaskRun();
        import('classes.submission.Submission');
        $contextDao = Application::getContextDAO();
        $now = time();

        $contextIds = array_map('intval', (array) Services::get('context')->getIds(['isEnabled' => true]));
        if (!$contextIds) {
            return true;
        }

        // Due = current publication is Scheduled, its issue is published (or it has none),
        // and its date has arrived (or it has none while the issue is out: left behind by an
        // interrupted issue publication, it takes the issue's date). Ids only.
        $byContext = [];
        foreach (self::findDueRows($contextIds, date('Y-m-d')) as $row) {
            $byContext[(int) $row->context_id][] = (int) $row->submission_id;
        }
        if (!$byContext) {
            return true;
        }

        foreach ($byContext as $contextId => $submissionIds) {
            $journal = $contextDao->getById($contextId);
            if (!$journal) {
                continue;
            }
            $saved = ScheduledPublishContext::enter($journal);
            $published = 0;
            try {
                foreach ($submissionIds as $submissionId) {
                    try {
                        $submission = Services::get('submission')->get($submissionId); /** @var Submission $submission */
                        $publication = $submission ? $submission->getCurrentPublication() : null;
                        if (!$publication || $publication->getData('status') !== STATUS_SCHEDULED) {
                            continue;
                        }
                        $issue = null;
                        if ($issueId = (int) $publication->getData('issueId')) {
                            $issue = Services::get('issue')->get($issueId);
                            if (!$issue || !$issue->getPublished()) {
                                continue; // the issue is not out yet: the article waits for it
                            }
                        }
                        $datePublished = $publication->getData('datePublished');
                        if (!$datePublished && $issue) {
                            $datePublished = $issue->getDatePublished();
                            $publication->setData('datePublished', $datePublished);
                        }
                        if (!$datePublished || strtotime($datePublished) > $now) {
                            continue;
                        }
                        Services::get('publication')->publish($publication);
                        $published++;
                    } catch (Throwable $e) {
                        $this->addExecutionLogEntry(sprintf('Journal %d, submission %d: publishing failed. %s', $contextId, $submissionId, $e->getMessage()), SCHEDULED_TASK_MESSAGE_TYPE_ERROR);
                        error_log('[scheduledPublish] submission ' . $submissionId . ': ' . $e->getMessage());
                    }
                }
            } finally {
                ScheduledPublishContext::leave($saved);
            }
            if ($published) {
                $this->addExecutionLogEntry(sprintf('Journal %d: %d article(s) published.', $contextId, $published), SCHEDULED_TASK_MESSAGE_TYPE_NOTICE);
            }
        }

        return true;
    }

    /**
     * The due articles of the given journals, as (context_id, submission_id) rows. OJS 3.3
     * keeps the publication's issue in publication_settings ("issueId").
     * @param $contextIds int[]
     * @param $today string Y-m-d
     * @return iterable
     */
    public static function findDueRows(array $contextIds, $today)
    {
        return Capsule::table('publications AS p')
            ->join('submissions AS s', 's.current_publication_id', '=', 'p.publication_id')
            ->leftJoin('publication_settings AS ps', function ($join) {
                $join->on('ps.publication_id', '=', 'p.publication_id')
                    ->where('ps.setting_name', '=', 'issueId');
            })
            ->leftJoin('issues AS i', 'i.issue_id', '=', 'ps.setting_value')
            ->where('p.status', STATUS_SCHEDULED)
            ->whereIn('s.context_id', $contextIds)
            ->where(function ($query) {
                // no issue, or a published one
                $query->whereNull('ps.setting_value')
                    ->orWhereIn('ps.setting_value', ['', '0'])
                    ->orWhere('i.published', 1);
            })
            ->where(function ($query) use ($today) {
                $query->where('p.date_published', '<=', $today)
                    ->orWhere(function ($query) {
                        $query->whereNull('p.date_published')->where('i.published', 1);
                    });
            })
            ->orderBy('s.context_id')
            ->orderBy('s.submission_id')
            ->select('s.context_id', 's.submission_id')
            ->get();
    }
}
