{**
 * Clickable placeholder tags. Click into a text box above, then click a tag to insert it at the cursor.
 *}
<div class="al-tags">
	<div class="al-tags-title">{translate key="plugins.generic.acceptanceLetter.tags.title"}</div>
	<p class="al-help al-tags-hint">{translate key="plugins.generic.acceptanceLetter.tags.help"}</p>
	{foreach from=$tagGroups key=groupLabel item=tags}
		<div class="al-tag-group">
			<span>{$groupLabel|escape}</span>
			{foreach from=$tags item=tag}<button type="button" class="al-chip" data-al-insert="&#123;{$tag|escape}&#125;">{$tag|escape}</button>{/foreach}
		</div>
	{/foreach}
</div>
