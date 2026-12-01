{**
 * plugins/generic/acceptanceLetter/templates/settings.tpl
 *
 * NOTE: no <style> or <script> here. The backend's Vue layer removes them; see css/ and js/.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
<div class="al">
<h1 class="app__pageHeading">{$pageTitle|escape}</h1>
<p class="al-lead">{translate key="plugins.generic.acceptanceLetter.settings.intro"}</p>

{if $notice}<div class="al-notice" role="status">{$notice|escape}</div>{/if}
{if $error}<div class="al-err" role="alert">{$error|escape}</div>{/if}

<div class="al-card">
	<h2>{translate key="plugins.generic.acceptanceLetter.check.title"}</h2>
	<ul class="al-check-list">
		{foreach from=$checks item=c}
			<li class="{if $c.ok}al-yes{else}al-no{/if}">
				<span class="al-dot" aria-hidden="true">{if $c.ok}&#10003;{else}!{/if}</span>
				<span>{$c.label|escape}{if !$c.ok}<small>{$c.hint|escape}</small>{/if}</span>
			</li>
		{/foreach}
	</ul>
</div>

<div class="al-layout">
<div>
<form method="post" action="{$saveUrl|escape}" enctype="multipart/form-data">
	<input type="hidden" name="csrfToken" value="{$csrfToken|escape}">

	<div class="al-tabs">
		<input class="al-tabradio" type="radio" name="alTab" id="altab1" value="sending"{if $tab == 'sending'} checked{/if}>
		<input class="al-tabradio" type="radio" name="alTab" id="altab2" value="email"{if $tab == 'email'} checked{/if}>
		<input class="al-tabradio" type="radio" name="alTab" id="altab3" value="letter"{if $tab == 'letter'} checked{/if}>
		<input class="al-tabradio" type="radio" name="alTab" id="altab4" value="look"{if $tab == 'look'} checked{/if}>
		<input class="al-tabradio" type="radio" name="alTab" id="altab5" value="payment"{if $tab == 'payment'} checked{/if}>

		<div class="al-tablist" role="tablist">
			<label for="altab1">1. {translate key="plugins.generic.acceptanceLetter.tab.sending"}</label>
			<label for="altab2">2. {translate key="plugins.generic.acceptanceLetter.tab.email"}</label>
			<label for="altab3">3. {translate key="plugins.generic.acceptanceLetter.tab.letter"}</label>
			<label for="altab4">4. {translate key="plugins.generic.acceptanceLetter.tab.look"}</label>
			<label for="altab5">5. {translate key="plugins.generic.acceptanceLetter.tab.payment"}</label>
		</div>

		{* ============ 1. SENDING ============ *}
		<section class="al-panel al-p1 al-card">
			<h2>{translate key="plugins.generic.acceptanceLetter.section.trigger"}</h2>
			<p class="al-help">{translate key="plugins.generic.acceptanceLetter.section.trigger.help"}</p>
			<div class="al-row">
				<label class="al-l" for="trigger">{translate key="plugins.generic.acceptanceLetter.trigger"}</label>
				<select id="trigger" name="trigger">
					<option value="production"{if $s.trigger == 'production'} selected{/if}>{translate key="plugins.generic.acceptanceLetter.trigger.production"}</option>
					<option value="accept"{if $s.trigger == 'accept'} selected{/if}>{translate key="plugins.generic.acceptanceLetter.trigger.accept"}</option>
				</select>
			</div>
			<label class="al-opt"><input type="checkbox" name="autoSend" value="1"{if $s.autoSend} checked{/if}> <span>{translate key="plugins.generic.acceptanceLetter.autoSend"}<span class="al-help"><br>{translate key="plugins.generic.acceptanceLetter.autoSend.help"}</span></span></label>
			<details>
				<summary>{translate key="plugins.generic.acceptanceLetter.advanced"}</summary>
				<div class="al-cols">
					<div class="al-row">
						<label class="al-l" for="letterNumberFormat">{translate key="plugins.generic.acceptanceLetter.letterNumberFormat"}</label>
						<input id="letterNumberFormat" type="text" name="letterNumberFormat" value="{$s.letterNumberFormat|escape}">
						<p class="al-help">{translate key="plugins.generic.acceptanceLetter.letterNumberFormat.help"}</p>
					</div>
					<div class="al-row">
						<label class="al-l" for="dateFormat">{translate key="plugins.generic.acceptanceLetter.dateFormat"}</label>
						<input id="dateFormat" type="text" name="dateFormat" value="{$s.dateFormat|escape}">
						<p class="al-help">{translate key="plugins.generic.acceptanceLetter.dateFormat.help"}</p>
					</div>
				</div>
			</details>
		</section>

		{* ============ 2. EMAIL ============ *}
		<section class="al-panel al-p2 al-card">
			<h2>{translate key="plugins.generic.acceptanceLetter.section.email"}</h2>
			<p class="al-help">{translate key="plugins.generic.acceptanceLetter.section.email.help"}</p>
			<div class="al-row">
				<label class="al-l" for="emailSubject">{translate key="plugins.generic.acceptanceLetter.emailSubject"}</label>
				<input id="emailSubject" type="text" name="emailSubject" value="{$s.emailSubject|escape}">
			</div>
			<div class="al-row">
				<label class="al-l" for="emailBody">{translate key="plugins.generic.acceptanceLetter.emailBody"}</label>
				<textarea id="emailBody" class="al-tall" name="emailBody" rows="16">{$s.emailBody|escape}</textarea>
			</div>
			{include file=$tagsTemplate}
			<br>
			<label class="al-opt"><input type="checkbox" name="attachPdf" value="1"{if $s.attachPdf} checked{/if}> <span>{translate key="plugins.generic.acceptanceLetter.attachPdf"}</span></label>
			<label class="al-opt"><input type="checkbox" name="copyContact" value="1"{if $s.copyContact} checked{/if}> <span>{translate key="plugins.generic.acceptanceLetter.copyContact" email=$contactEmail|escape}</span></label>
			<details>
				<summary>{translate key="plugins.generic.acceptanceLetter.advanced"}</summary>
				<div class="al-cols">
					<div class="al-row">
						<label class="al-l" for="bccAddresses">{translate key="plugins.generic.acceptanceLetter.bcc"}</label>
						<input id="bccAddresses" type="text" name="bccAddresses" value="{$s.bccAddresses|escape}">
					</div>
					<div class="al-row">
						<label class="al-l" for="emailFrom">{translate key="plugins.generic.acceptanceLetter.fromAddress"}</label>
						<input id="emailFrom" type="email" name="emailFrom" value="{$s.emailFrom|escape}">
						<p class="al-help">{translate key="plugins.generic.acceptanceLetter.fromAddress.help"}</p>
					</div>
					<div class="al-row">
						<label class="al-l" for="emailReplyTo">{translate key="plugins.generic.acceptanceLetter.replyTo"}</label>
						<input id="emailReplyTo" type="email" name="emailReplyTo" value="{$s.emailReplyTo|escape}">
					</div>
				</div>
			</details>
		</section>

		{* ============ 3. LETTER ============ *}
		<section class="al-panel al-p3 al-card">
			<h2>{translate key="plugins.generic.acceptanceLetter.section.letter"}</h2>
			<div class="al-row">
				<label class="al-l" for="letterTitle">{translate key="plugins.generic.acceptanceLetter.letterTitle"}</label>
				<input id="letterTitle" type="text" name="letterTitle" value="{$s.letterTitle|escape}">
			</div>
			<div class="al-cols">
				<div class="al-row">
					<label class="al-l" for="headerLine1">{translate key="plugins.generic.acceptanceLetter.headerLine1"}</label>
					<input id="headerLine1" type="text" name="headerLine1" value="{$s.headerLine1|escape}">
				</div>
				<div class="al-row">
					<label class="al-l" for="headerLine2">{translate key="plugins.generic.acceptanceLetter.headerLine2"}</label>
					<input id="headerLine2" type="text" name="headerLine2" value="{$s.headerLine2|escape}">
				</div>
			</div>
			<div class="al-row">
				<label class="al-l" for="letterBody">{translate key="plugins.generic.acceptanceLetter.letterBody"}</label>
				<textarea id="letterBody" class="al-tall" name="letterBody" rows="12">{$s.letterBody|escape}</textarea>
			</div>
			{include file=$tagsTemplate}
			<p class="al-help">{translate key="plugins.generic.acceptanceLetter.syntax.help"}</p>
			<div class="al-row">
				<label class="al-l" for="letterFooter">{translate key="plugins.generic.acceptanceLetter.letterFooter"}</label>
				<input id="letterFooter" type="text" name="letterFooter" value="{$s.letterFooter|escape}">
			</div>
			<label class="al-opt"><input type="checkbox" name="showDetailsTable" value="1"{if $s.showDetailsTable} checked{/if}> <span>{translate key="plugins.generic.acceptanceLetter.showDetailsTable"}</span></label>
			<label class="al-opt"><input type="checkbox" name="showAllAuthors" value="1"{if $s.showAllAuthors} checked{/if}> <span>{translate key="plugins.generic.acceptanceLetter.showAllAuthors"}</span></label>
			<label class="al-opt"><input type="checkbox" name="showQrCode" value="1"{if $s.showQrCode} checked{/if}> <span>{translate key="plugins.generic.acceptanceLetter.showQrCode"}</span></label>
		</section>

		{* ============ 4. SIGNATURE & LOOK ============ *}
		<section class="al-panel al-p4 al-card">
			<h2>{translate key="plugins.generic.acceptanceLetter.section.signatory"}</h2>
			<p class="al-help">{translate key="plugins.generic.acceptanceLetter.section.signatory.help"}</p>
			<div class="al-cols">
				<div class="al-row">
					<label class="al-l" for="signatoryName">{translate key="plugins.generic.acceptanceLetter.signatoryName"}</label>
					<input id="signatoryName" type="text" name="signatoryName" value="{$s.signatoryName|escape}">
				</div>
				<div class="al-row">
					<label class="al-l" for="signatoryTitle">{translate key="plugins.generic.acceptanceLetter.signatoryTitle"}</label>
					<input id="signatoryTitle" type="text" name="signatoryTitle" value="{$s.signatoryTitle|escape}">
				</div>
			</div>
			<div class="al-row">
				<label class="al-l" for="signatureUpload">{translate key="plugins.generic.acceptanceLetter.signature"}</label>
				{if $hasSignature}
					<div class="al-img"><span>&#10003; {translate key="plugins.generic.acceptanceLetter.signature.saved"}</span>
					<button class="al-btn al-danger al-sm" type="submit" formaction="{$removeImageUrl|escape}" name="kind" value="signature" formnovalidate>{translate key="common.remove"}</button></div>
				{/if}
				<input id="signatureUpload" type="file" name="signatureUpload" accept="image/png,image/jpeg">
				<p class="al-help">{translate key="plugins.generic.acceptanceLetter.signature.help"}</p>
				<label class="al-opt"><input type="checkbox" name="removeSignatureBackground" value="1" checked> <span>{translate key="plugins.generic.acceptanceLetter.signature.removeBg"}</span></label>
			</div>
			<div class="al-row" style="max-width:16rem">
				<label class="al-l" for="signatureWidthMm">{translate key="plugins.generic.acceptanceLetter.signatureWidth"}</label>
				<input id="signatureWidthMm" type="number" name="signatureWidthMm" min="10" max="90" value="{$s.signatureWidthMm|escape}">
			</div>
		</section>

		<section class="al-panel al-p4 al-card">
			<h2>{translate key="plugins.generic.acceptanceLetter.section.design"}</h2>
			<div class="al-cols">
				<div class="al-row">
					<label class="al-l" for="primaryColor">{translate key="plugins.generic.acceptanceLetter.primaryColor"}</label>
					<input id="primaryColor" type="color" name="primaryColor" value="{$s.primaryColor|escape}">
				</div>
				<div class="al-row">
					<label class="al-l" for="font">{translate key="plugins.generic.acceptanceLetter.font"}</label>
					<select id="font" name="font">
						<option value="serif"{if $s.font == 'serif'} selected{/if}>{translate key="plugins.generic.acceptanceLetter.font.serif"}</option>
						<option value="sans"{if $s.font == 'sans'} selected{/if}>{translate key="plugins.generic.acceptanceLetter.font.sans"}</option>
						<option value="dejavu"{if $s.font == 'dejavu'} selected{/if}>{translate key="plugins.generic.acceptanceLetter.font.dejavu"}</option>
					</select>
				</div>
				<div class="al-row">
					<label class="al-l" for="paperSize">{translate key="plugins.generic.acceptanceLetter.paperSize"}</label>
					<select id="paperSize" name="paperSize">
						<option value="A4"{if $s.paperSize == 'A4'} selected{/if}>A4</option>
						<option value="Letter"{if $s.paperSize == 'Letter'} selected{/if}>US Letter</option>
					</select>
				</div>
				<div class="al-row">
					<label class="al-l" for="logoWidthMm">{translate key="plugins.generic.acceptanceLetter.logoWidth"}</label>
					<input id="logoWidthMm" type="number" name="logoWidthMm" min="10" max="60" value="{$s.logoWidthMm|escape}">
				</div>
			</div>
			<div class="al-row">
				<label class="al-l" for="logoUpload">{translate key="plugins.generic.acceptanceLetter.logo"}</label>
				{if $hasLogo}
					<div class="al-img"><span>&#10003; {translate key="plugins.generic.acceptanceLetter.logo.saved"}</span>
					<button class="al-btn al-danger al-sm" type="submit" formaction="{$removeImageUrl|escape}" name="kind" value="logo" formnovalidate>{translate key="common.remove"}</button></div>
				{/if}
				<input id="logoUpload" type="file" name="logoUpload" accept="image/png,image/jpeg">
			</div>
			<label class="al-opt"><input type="checkbox" name="useJournalLogo" value="1"{if $s.useJournalLogo} checked{/if}> <span>{translate key="plugins.generic.acceptanceLetter.useJournalLogo"}</span></label>
		</section>

		{* ============ 5. PAYMENT ============ *}
		<section class="al-panel al-p5 al-card">
			<h2>{translate key="plugins.generic.acceptanceLetter.section.apc"}</h2>
			<p class="al-help">{translate key="plugins.generic.acceptanceLetter.section.apc.help"}</p>
			<label class="al-opt"><input type="checkbox" name="apcEnabled" value="1"{if $s.apcEnabled} checked{/if}> <span>{translate key="plugins.generic.acceptanceLetter.apcEnabled"}</span></label>
			<label class="al-opt"><input type="checkbox" name="apcInLetter" value="1"{if $s.apcInLetter} checked{/if}> <span>{translate key="plugins.generic.acceptanceLetter.apcInLetter"}</span></label>
			<div class="al-cols">
				<div class="al-row">
					<label class="al-l" for="apcAmount">{translate key="plugins.generic.acceptanceLetter.apcAmount"}</label>
					<input id="apcAmount" type="text" name="apcAmount" value="{$s.apcAmount|escape}" inputmode="decimal">
				</div>
				<div class="al-row">
					<label class="al-l" for="apcDiscountedAmount">{translate key="plugins.generic.acceptanceLetter.apcDiscountedAmount"}</label>
					<input id="apcDiscountedAmount" type="text" name="apcDiscountedAmount" value="{$s.apcDiscountedAmount|escape}" inputmode="decimal">
				</div>
				<div class="al-row">
					<label class="al-l" for="apcCurrency">{translate key="plugins.generic.acceptanceLetter.apcCurrency"}</label>
					<input id="apcCurrency" type="text" name="apcCurrency" value="{$s.apcCurrency|escape}" maxlength="8">
				</div>
				<div class="al-row">
					<label class="al-l" for="apcDueDays">{translate key="plugins.generic.acceptanceLetter.apcDueDays"}</label>
					<input id="apcDueDays" type="number" name="apcDueDays" min="0" max="365" value="{$s.apcDueDays|escape}">
				</div>
			</div>
			<div class="al-row">
				<label class="al-l" for="paymentInstructions">{translate key="plugins.generic.acceptanceLetter.paymentInstructions"}</label>
				<textarea id="paymentInstructions" name="paymentInstructions" rows="7">{$s.paymentInstructions|escape}</textarea>
				<p class="al-help">{translate key="plugins.generic.acceptanceLetter.paymentInstructions.help"}</p>
			</div>
			<details>
				<summary>{translate key="plugins.generic.acceptanceLetter.apcText"}</summary>
				<textarea id="apcText" name="apcText" rows="10">{$s.apcText|escape}</textarea>
			</details>
		</section>
	</div>

	<div class="al-savebar">
		<button class="al-btn" type="submit">{translate key="plugins.generic.acceptanceLetter.save"}</button>
		<button class="al-btn al-sec" type="submit" name="afterSave" value="test">{translate key="plugins.generic.acceptanceLetter.saveTest" email=$userEmail|escape}</button>
		<a class="al-btn al-sec" href="{$indexUrl|escape}">{translate key="plugins.generic.acceptanceLetter.letters"}</a>
	</div>
</form>
</div>

<aside class="al-preview">
	<div class="al-card">
		<h2>{translate key="plugins.generic.acceptanceLetter.preview"}</h2>
		<p class="al-help">{translate key="plugins.generic.acceptanceLetter.preview.help"}</p>
		{if $pdfReady}
			<iframe src="{$previewUrl|escape}" style="width:100%;height:600px;border:1px solid #d0d7de;" title="{translate key="plugins.generic.acceptanceLetter.preview"}"></iframe>
			<p class="al-help"><a href="{$previewUrl|escape}" target="_blank" rel="noopener">{translate key="plugins.generic.acceptanceLetter.preview.open"}</a></p>
		{else}
			<div class="al-warn">{translate key="plugins.generic.acceptanceLetter.error.noPdf"}</div>
		{/if}
	</div>
</aside>
</div>
</div>
{/block}
