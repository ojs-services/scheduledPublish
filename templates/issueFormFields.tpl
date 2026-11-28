{**
 * plugins/generic/scheduledPublish/templates/issueFormFields.tpl
 *
 * Copyright (c) 2026 OJS Services. Distributed under the GNU GPL v3; see LICENSE.
 * Scheduling fields appended to the issue form of an unpublished issue
 * (hook Templates::Editor::Issues::IssueData::AdditionalMetadata).
 *}
{fbvFormArea id="scheduledPublishArea" title="plugins.generic.scheduledPublish.form.title" class="border"}
	{if $scheduledPublishRunnerWarning}
		<div class="pkp_notification scheduledPublishWarning"><div class="notifyWarning">{translate key="plugins.generic.scheduledPublish.form.runnerWarning"}</div></div>
	{/if}
	{if $scheduledPublishState == 'expired'}
		<div class="pkp_notification scheduledPublishWarning"><div class="notifyWarning">{translate key="plugins.generic.scheduledPublish.form.expired" at=$scheduledPublishAtFormatted|escape}</div></div>
	{elseif $scheduledPublishState == 'processing'}
		<div class="pkp_notification scheduledPublishWarning"><div class="notifyInformation">{translate key="plugins.generic.scheduledPublish.form.processing" at=$scheduledPublishAtFormatted|escape}</div></div>
	{elseif $scheduledPublishState == 'scheduled'}
		<p><strong>{translate key="plugins.generic.scheduledPublish.form.scheduledFor" at=$scheduledPublishAtFormatted|escape by=$scheduledPublishByName|escape}</strong></p>
	{/if}

	{fbvFormSection}
		<div class="scheduledPublishInputs" style="display:flex;flex-wrap:wrap;gap:1em;align-items:flex-end;">
			<div>
				<label for="scheduledPublishDate" class="label">{translate key="plugins.generic.scheduledPublish.form.date"}</label><br/>
				<input type="date" name="scheduledPublishDate" id="scheduledPublishDate" value="{$scheduledPublishDate|escape}" autocomplete="off"{if $scheduledPublishState == 'processing'} readonly="readonly"{/if} />
			</div>
			<div>
				<label for="scheduledPublishTime" class="label">{translate key="plugins.generic.scheduledPublish.form.time"}</label><br/>
				<input type="time" name="scheduledPublishTime" id="scheduledPublishTime" value="{$scheduledPublishTime|escape}" autocomplete="off"{if $scheduledPublishState == 'processing'} readonly="readonly"{/if} />
			</div>
		</div>
		{if $scheduledPublishState == 'processing'}
			<p class="description">{translate key="plugins.generic.scheduledPublish.form.locked"}</p>
		{/if}
		<p class="description">{translate key="plugins.generic.scheduledPublish.form.description" timezone=$scheduledPublishTimeZone|escape}</p>
		{if $scheduledPublishTimeZoneUnset}
			<p class="description">{translate key="plugins.generic.scheduledPublish.form.timeZoneUnset" timezone=$scheduledPublishTimeZone|escape}</p>
		{/if}
		<p class="description">{translate key="plugins.generic.scheduledPublish.form.emptyToCancel"}</p>
		<p class="description">{translate key="plugins.generic.scheduledPublish.form.delayNote" hours=$scheduledPublishToleranceHours|escape}</p>
	{/fbvFormSection}

	{if $scheduledPublishFutureArticles > 0}
		<p class="description">{translate key="plugins.generic.scheduledPublish.form.futureArticles" total=$scheduledPublishFutureArticles|escape}</p>
	{/if}
	{if $scheduledPublishCurrentIssue}
		<p class="description">{translate key="plugins.generic.scheduledPublish.form.currentIssue" issue=$scheduledPublishCurrentIssue|escape}</p>
	{/if}
	{if $scheduledPublishIcn == 'auto'}
		<p class="description">{translate key="plugins.generic.scheduledPublish.form.icnAuto"}</p>
	{elseif $scheduledPublishIcn == 'manual'}
		<p class="description">{translate key="plugins.generic.scheduledPublish.form.icnManual"}</p>
	{else}
		<p class="description">{translate key="plugins.generic.scheduledPublish.form.notificationNote"}</p>
	{/if}
{/fbvFormArea}
