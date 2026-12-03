{extends $global_extend_layout|default:'layout_view.tpl'}

{block name="title"}
    {title}{$title}{/title}
{/block}

{block name="content"}
    {if $mode eq 'output'}
        {trackeroutput field=$field list_mode=$listMode itemId=$itemId}
    {else}
        {trackerinput field=$field itemId=$itemId}
        {if $itemId}
            <span class="d-none" data-tracker-item-id="{$itemId|escape}" data-tracker-item-version="{$itemVersion|escape}"></span>
        {/if}
    {/if}
{/block}
