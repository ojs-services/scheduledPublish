{**
 * plugins/generic/scheduledPublish/templates/issueFormFields.tpl
 *
 * Copyright (c) 2026 OJS Services. Distributed under the GNU GPL v3; see LICENSE.
 * Scheduling fields of the issue form of an unpublished issue. The core calls the hook
 * (Templates::Editor::Issues::IssueData::AdditionalMetadata) at the end of the form; the
 * script below moves the fields next to volume, number and year. Where that row is not
 * found the fields stay here, at the end of the form, and work the same.
 *}
{fbvFormArea id="scheduledPublishArea" title="plugins.generic.scheduledPublish.form.title" class="border"}
	<div class="inline scheduledPublishFields" id="scheduledPublishFields" data-now="{$scheduledPublishNow|escape}" data-orig-date="{$scheduledPublishOrigDate|escape}" data-orig-time="{$scheduledPublishOrigTime|escape}" data-locale="{$scheduledPublishLocale|escape}"{if $scheduledPublishLocked} data-locked="1"{/if}>
		<div class="scheduledPublishInputs">
			<input type="text" id="scheduledPublishDate" class="field text" value="{$scheduledPublishDate|escape}" autocomplete="off" placeholder="{translate key="plugins.generic.scheduledPublish.form.date"}" data-date-format="{$scheduledPublishDateFormat|escape}"{if $scheduledPublishLocked} disabled="disabled"{/if} />
			<input type="hidden" name="scheduledPublishDate" id="scheduledPublishDateValue" value="{$scheduledPublishDate|escape}" />
			<select id="scheduledPublishTime" class="field select"{if $scheduledPublishLocked} disabled="disabled"{else} name="scheduledPublishTime"{/if} aria-label="{translate key="plugins.generic.scheduledPublish.form.time"}">
				<option value="">{translate key="plugins.generic.scheduledPublish.form.time"}</option>
				{foreach from=$scheduledPublishTimes item=scheduledPublishOption}
					<option value="{$scheduledPublishOption|escape}"{if $scheduledPublishOption == $scheduledPublishTime} selected="selected"{/if}>{$scheduledPublishOption|escape}</option>
				{/foreach}
			</select>
			{if $scheduledPublishLocked}
				<input type="hidden" name="scheduledPublishTime" value="{$scheduledPublishTime|escape}" />
			{/if}
		</div>
		<span class="scheduledPublishLabels">
			<label class="sub_label" for="scheduledPublishDate">{translate key="plugins.generic.scheduledPublish.form.title"}</label>
			{if !$scheduledPublishLocked}
				<button type="button" class="scheduledPublishClear" id="scheduledPublishClear">{translate key="plugins.generic.scheduledPublish.form.clear"}</button>
			{/if}
		</span>
	</div>

	<div class="scheduledPublishInfo" id="scheduledPublishInfo">
		{if $scheduledPublishError}
			<span class="error scheduledPublishError" role="alert">{$scheduledPublishError|escape}</span>
		{/if}
		{if $scheduledPublishRunnerWarning}
			<div class="pkp_notification scheduledPublishWarning"><div class="notifyWarning">{translate key="plugins.generic.scheduledPublish.form.runnerWarning"}</div></div>
		{/if}
		{if $scheduledPublishState == 'expired'}
			<div class="pkp_notification scheduledPublishWarning"><div class="notifyWarning">{translate key="plugins.generic.scheduledPublish.form.expired" at=$scheduledPublishAtFormatted|escape}</div></div>
		{elseif $scheduledPublishState == 'processing'}
			<div class="pkp_notification scheduledPublishWarning"><div class="notifyInformation">{translate key="plugins.generic.scheduledPublish.form.processing" at=$scheduledPublishAtFormatted|escape} {translate key="plugins.generic.scheduledPublish.form.locked"}</div></div>
		{elseif $scheduledPublishState == 'scheduled'}
			<p class="scheduledPublishStatus"><strong>{translate key="plugins.generic.scheduledPublish.form.scheduledFor" at=$scheduledPublishAtFormatted|escape by=$scheduledPublishByName|escape}</strong></p>
		{/if}
		<p class="description" id="scheduledPublishSummary">{translate key="plugins.generic.scheduledPublish.form.summary" timezone=$scheduledPublishTimeZone|escape}</p>
		{if $scheduledPublishTimeZoneUnset}
			<p class="description">{translate key="plugins.generic.scheduledPublish.form.timeZoneUnset" timezone=$scheduledPublishTimeZone|escape}</p>
		{/if}
		{if $scheduledPublishFutureArticles > 0}
			<p class="description">{translate key="plugins.generic.scheduledPublish.form.futureArticles" total=$scheduledPublishFutureArticles|escape}</p>
		{/if}
		<details class="scheduledPublishDetails">
			<summary>{translate key="plugins.generic.scheduledPublish.form.details"}</summary>
			<p class="description">{translate key="plugins.generic.scheduledPublish.form.howPublished"}</p>
			<p class="description">{translate key="plugins.generic.scheduledPublish.form.emptyToCancel"}</p>
			<p class="description">{translate key="plugins.generic.scheduledPublish.form.delayNote" hours=$scheduledPublishToleranceHours|escape}</p>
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
		</details>
	</div>
{/fbvFormArea}
{include file=$scheduledPublishAssets}
