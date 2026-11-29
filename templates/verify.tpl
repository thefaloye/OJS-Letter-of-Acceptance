{**
 * plugins/generic/acceptanceLetter/templates/verify.tpl
 *
 * Public page opened from the QR code on the letter.
 *}
{include file="frontend/components/header.tpl" pageTitle="plugins.generic.acceptanceLetter.public.verifyTitle"}

{literal}
<style>
	.al-verify { max-width: 40rem; margin: 1.5rem auto; padding: 0 1rem; }
	.al-verify .al-status { padding: .9rem 1.1rem; border-radius: 6px; font-weight: 600; margin-bottom: 1rem; }
	.al-verify .al-ok { background: #dafbe1; border: 1px solid #4ac26b; color: #116329; }
	.al-verify .al-bad { background: #ffebe9; border: 1px solid #ff8182; color: #a40e26; }
	.al-verify dl { display: grid; grid-template-columns: 11rem 1fr; gap: .4rem 1rem; }
	.al-verify dt { font-weight: 600; } .al-verify dd { margin: 0; }
	@media (max-width: 600px) { .al-verify dl { grid-template-columns: 1fr; } }
</style>
{/literal}

<div class="page al-verify">
	<h1>{translate key="plugins.generic.acceptanceLetter.public.verifyTitle"}</h1>

	{if !$v.found}
		<div class="al-status al-bad" role="alert">{translate key="plugins.generic.acceptanceLetter.public.notFoundTitle"}</div>
		<p>{translate key="plugins.generic.acceptanceLetter.public.notFoundBody"}</p>
	{elseif $v.revoked}
		<div class="al-status al-bad" role="alert">{translate key="plugins.generic.acceptanceLetter.public.revoked"}</div>
		<p>{translate key="plugins.generic.acceptanceLetter.public.revokedBody"}</p>
	{else}
		<div class="al-status al-ok" role="status">{translate key="plugins.generic.acceptanceLetter.public.valid"}</div>
		<dl>
			<dt>{translate key="plugins.generic.acceptanceLetter.col.letter"}</dt><dd>{$v.letterNumber|escape}</dd>
			<dt>{translate key="plugins.generic.acceptanceLetter.field.manuscriptNumber"}</dt><dd>{$v.submissionId|escape}</dd>
			{if $v.title}<dt>{translate key="plugins.generic.acceptanceLetter.field.manuscriptTitle"}</dt><dd>{$v.title|escape}</dd>{/if}
			<dt>{translate key="plugins.generic.acceptanceLetter.public.issuedTo"}</dt><dd>{$v.recipient|escape}</dd>
			<dt>{translate key="plugins.generic.acceptanceLetter.field.journal"}</dt><dd>{$v.journal|escape}</dd>
			<dt>{translate key="plugins.generic.acceptanceLetter.field.dateAccepted"}</dt><dd>{$v.dateAccepted|escape}</dd>
			<dt>{translate key="plugins.generic.acceptanceLetter.public.dateIssued"}</dt><dd>{$v.dateIssued|escape}</dd>
		</dl>
	{/if}
</div>

{include file="frontend/components/footer.tpl"}
