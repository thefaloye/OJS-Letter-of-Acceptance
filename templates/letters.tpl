{**
 * plugins/generic/acceptanceLetter/templates/letters.tpl
 *
 * Letters issued so far, with resend / regenerate / revoke actions.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
<div class="al">
<h1 class="app__pageHeading">{$pageTitle|escape}</h1>
<p class="al-lead">{translate key="plugins.generic.acceptanceLetter.letters.intro"}</p>

<div>
	{if $notice}<div class="al-notice" role="status">{$notice|escape}</div>{/if}
	{if !$pdfReady}<div class="al-warn" role="alert">{translate key="plugins.generic.acceptanceLetter.error.noPdf"}</div>{/if}
	{if $checks|@count > 0}
		<div class="al-warn" role="alert">
			<strong>{translate key="plugins.generic.acceptanceLetter.letters.finishSetup"}</strong>
			<ul>{foreach from=$checks item=c}<li>{$c.label|escape} &mdash; {$c.hint|escape}</li>{/foreach}</ul>
			<a class="al-btn al-sm" href="{$settingsUrl|escape}">{translate key="plugins.generic.acceptanceLetter.letters.openSettings"}</a>
		</div>
	{/if}

	<div class="al-card">
		<h2>{translate key="plugins.generic.acceptanceLetter.issue.title"}</h2>
		<p class="al-muted">{translate key="plugins.generic.acceptanceLetter.issue.help"}</p>
		<form class="al-inline" method="post" action="{url page="acceptanceLetter" op="issue"}">
			<input type="hidden" name="csrfToken" value="{$csrfToken|escape}">
			<label for="al-sid">{translate key="plugins.generic.acceptanceLetter.field.manuscriptNumber"}</label>
			<input id="al-sid" type="number" name="submissionId" min="1" required>
			<label class="al-opt" style="margin:0"><input type="checkbox" name="sendEmail" value="1" checked> {translate key="plugins.generic.acceptanceLetter.issue.send"}</label>
			<button class="al-btn" type="submit">{translate key="plugins.generic.acceptanceLetter.issue.button"}</button>
		</form>
	</div>

	<div class="al-bar">
		<form class="al-inline" method="get" action="{$indexUrl|escape}">
			<input type="search" name="search" value="{$search|escape}" placeholder="{translate key="plugins.generic.acceptanceLetter.search"}" aria-label="{translate key="plugins.generic.acceptanceLetter.search"}">
			<button class="al-btn al-sec" type="submit">{translate key="common.search"}</button>
		</form>
		<a class="al-btn al-sec" href="{$settingsUrl|escape}">{translate key="manager.plugins.settings"}</a>
	</div>

	{if $items|@count == 0}
		<div class="al-card al-empty">{translate key="plugins.generic.acceptanceLetter.empty"}</div>
	{else}
		<table class="al-table">
			<thead>
				<tr>
					<th>{translate key="plugins.generic.acceptanceLetter.col.letter"}</th>
					<th>{translate key="plugins.generic.acceptanceLetter.col.manuscript"}</th>
					<th>{translate key="plugins.generic.acceptanceLetter.col.recipient"}</th>
					<th>{translate key="plugins.generic.acceptanceLetter.col.email"}</th>
					<th>{translate key="plugins.generic.acceptanceLetter.col.actions"}</th>
				</tr>
			</thead>
			<tbody>
			{foreach from=$items item=i}
				<tr>
					<td>
						<strong>{$i.number|escape}</strong><br>
						<span class="al-muted">{$i.generated|escape}</span>
						{if $i.revoked}<br><span class="al-badge al-revoked">{translate key="plugins.generic.acceptanceLetter.revoked"}</span>{/if}
					</td>
					<td>
						<a href="{$i.workflowUrl|escape}">#{$i.submissionId}</a> &mdash; {$i.title|escape}
					</td>
					<td>{$i.recipient|escape}</td>
					<td>
						<span class="al-badge al-{$i.emailStatus|escape}">{$i.emailStatus|escape}</span>
						{if $i.emailed}<br><span class="al-muted">{$i.emailed|escape} &times;{$i.emailCount}</span>{/if}
						{if $i.emailError}<br><span class="al-muted">{$i.emailError|escape}</span>{/if}
						<br><span class="al-muted">{translate key="plugins.generic.acceptanceLetter.downloads" count=$i.downloads}</span>
					</td>
					<td class="al-actions">
						<a class="al-btn al-sec al-sm" href="{$i.downloadUrl|escape}" target="_blank" rel="noopener">{translate key="plugins.generic.acceptanceLetter.action.pdf"}</a>
						<a class="al-btn al-sec al-sm" href="{$i.verifyUrl|escape}" target="_blank" rel="noopener">{translate key="plugins.generic.acceptanceLetter.action.verify"}</a>
						<form method="post" action="{url page="acceptanceLetter" op="resend"}">
							<input type="hidden" name="csrfToken" value="{$csrfToken|escape}"><input type="hidden" name="letterId" value="{$i.id}">
							<button class="al-btn al-sec al-sm" type="submit">{translate key="plugins.generic.acceptanceLetter.action.resend"}</button>
						</form>
						<form method="post" action="{url page="acceptanceLetter" op="regenerate"}">
							<input type="hidden" name="csrfToken" value="{$csrfToken|escape}"><input type="hidden" name="letterId" value="{$i.id}">
							<button class="al-btn al-sec al-sm" type="submit">{translate key="plugins.generic.acceptanceLetter.action.regenerate"}</button>
						</form>
						<form method="post" action="{url page="acceptanceLetter" op="revoke"}">
							<input type="hidden" name="csrfToken" value="{$csrfToken|escape}"><input type="hidden" name="letterId" value="{$i.id}">
							<button class="al-btn al-danger al-sm" type="submit">{if $i.revoked}{translate key="plugins.generic.acceptanceLetter.action.restore"}{else}{translate key="plugins.generic.acceptanceLetter.action.revoke"}{/if}</button>
						</form>
					</td>
				</tr>
			{/foreach}
			</tbody>
		</table>
		<div class="al-pager">
			{if $page > 1}<a class="al-btn al-sec" href="{$indexUrl|escape}?page={$page-1}&amp;search={$search|escape:'url'}">&laquo;</a>{/if}
			<span class="al-muted">{$page} / {$pages} &middot; {$total}</span>
			{if $page < $pages}<a class="al-btn al-sec" href="{$indexUrl|escape}?page={$page+1}&amp;search={$search|escape:'url'}">&raquo;</a>{/if}
		</div>
	{/if}
</div>
</div>
{/block}
