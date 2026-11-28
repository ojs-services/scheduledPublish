<?php

/**
 * @file classes/ScheduledPublishSubmissionsTask.php
 * Copyright (c) 2026 OJS Services. Distributed under the GNU GPL v3; see LICENSE.
 * @class ScheduledPublishSubmissionsTask
 * @brief Scheduled task: publishes articles whose publication date has arrived.
 *
 * Same job as the core's PublishSubmissions task, which OJS ships but never registers, with
 * two differences: an article is published only when its issue is published (or it has no
 * issue), and the request carries the article's journal while it is published.
 *
 * The due articles are found with one query over all journals (ids only); objects are loaded
 * only for the articles that are actually due, so the minute-by-minute idle run costs one
 * query however many scheduled articles the site holds.
 */

namespace APP\plugins\generic\scheduledPublish\classes;

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\generic\scheduledPublish\ScheduledPublishPlugin;
use APP\submission\Submission;
use Illuminate\Support\Facades\DB;
use PKP\observers\events\MetadataChanged;
use PKP\scheduledTask\ScheduledTask;
use PKP\scheduledTask\ScheduledTaskHelper;
use Throwable;

class ScheduledPublishSubmissionsTask extends ScheduledTask
{
    /** @copydoc ScheduledTask::getName() */
    public function getName(): string
    {
        return __('plugins.generic.scheduledPublish.task.submissions');
    }

    /** @copydoc ScheduledTask::executeActions() */
    protected function executeActions(): bool
    {
        $plugin = ScheduledPublishPlugin::getInstance();
        if (!$plugin || !$plugin->getEnabled()) {
            $this->addExecutionLogEntry('Scheduled Publish plugin is not enabled; nothing to do.', ScheduledTaskHelper::SCHEDULED_TASK_MESSAGE_TYPE_NOTICE);
            return true;
        }

        $plugin->markTaskRun();
        $now = time();
        $journals = [];
        foreach (Application::getContextDAO()->getAll(true)->toArray() as $journal) {
            $journals[(int) $journal->getId()] = $journal;
        }
        if (!$journals) {
            return true;
        }

        // Due = current publication is Scheduled, its issue is published (or it has none),
        // and its date has arrived (or it has none while the issue is out: left behind by an
        // interrupted issue publication, it takes the issue's date). Ids only.
        $byContext = [];
        foreach (self::findDueRows(array_keys($journals), date('Y-m-d')) as $row) {
            $byContext[(int) $row->context_id][] = (int) $row->submission_id;
        }
        if (!$byContext) {
            return true;
        }

        foreach ($byContext as $contextId => $submissionIds) {
            $journal = $journals[$contextId] ?? null;
            if (!$journal) {
                continue;
            }
            $saved = ScheduledPublishContext::enter($journal);
            $published = 0;
            try {
                foreach ($submissionIds as $submissionId) {
                    try {
                        $submission = Repo::submission()->get($submissionId);
                        $publication = $submission ? $submission->getCurrentPublication() : null;
                        if (!$publication || $publication->getData('status') !== Submission::STATUS_SCHEDULED) {
                            continue;
                        }
                        $issue = null;
                        if ($issueId = (int) $publication->getData('issueId')) {
                            $issue = Repo::issue()->get($issueId);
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
                        Repo::publication()->publish($publication);
                        if ($plugin->isOjs35()) {
                            event(new MetadataChanged($submission));
                        }
                        $published++;
                    } catch (Throwable $e) {
                        $this->addExecutionLogEntry(sprintf('Journal %d, submission %d: publishing failed. %s', $contextId, $submissionId, $e->getMessage()), ScheduledTaskHelper::SCHEDULED_TASK_MESSAGE_TYPE_ERROR);
                        error_log('[scheduledPublish] submission ' . $submissionId . ': ' . $e->getMessage());
                    }
                }
            } finally {
                ScheduledPublishContext::leave($saved);
            }
            if ($published) {
                $this->addExecutionLogEntry(sprintf('Journal %d: %d article(s) published.', $contextId, $published), ScheduledTaskHelper::SCHEDULED_TASK_MESSAGE_TYPE_NOTICE);
            }
        }

        return true;
    }

    /**
     * The due articles of the given journals, as (context_id, submission_id) rows. OJS 3.5
     * keeps the publication's issue in the publications.issue_id column, OJS 3.4 in
     * publication_settings ("issueId"); the query follows the schema it finds.
     * @param int[] $contextIds
     * @param string $today Y-m-d
     */
    public static function findDueRows(array $contextIds, string $today): iterable
    {
        static $hasIssueColumn = null;
        if ($hasIssueColumn === null) {
            $hasIssueColumn = DB::getSchemaBuilder()->hasColumn('publications', 'issue_id');
        }
        $query = DB::table('publications AS p')
            ->join('submissions AS s', 's.current_publication_id', '=', 'p.publication_id');
        if ($hasIssueColumn) {
            $query->leftJoin('issues AS i', 'i.issue_id', '=', 'p.issue_id')
                ->where(function ($query) {
                    // no issue, or a published one
                    $query->whereNull('p.issue_id')->orWhere('p.issue_id', 0)->orWhere('i.published', 1);
                });
        } else {
            $query->leftJoin('publication_settings AS ps', function ($join) {
                    $join->on('ps.publication_id', '=', 'p.publication_id')
                        ->where('ps.setting_name', '=', 'issueId');
                })
                ->leftJoin('issues AS i', 'i.issue_id', '=', 'ps.setting_value')
                ->where(function ($query) {
                    $query->whereNull('ps.setting_value')
                        ->orWhereIn('ps.setting_value', ['', '0'])
                        ->orWhere('i.published', 1);
                });
        }
        return $query
            ->where('p.status', Submission::STATUS_SCHEDULED)
            ->whereIn('s.context_id', $contextIds)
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
