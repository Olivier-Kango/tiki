<h2>{tr}backlinks to{/tr} <a href="tiki-index.php?page={$page|escape:url}" class="wiki">{$page|escape}</a>:</h2>
<ul>
    {section name=back loop=$backlinks}
        <li>{object_link type=$backlinks[back].type id=$backlinks[back].objectId}</li>
    {sectionelse}
        {tr}No backlinks to this page{/tr}
    {/section}
</ul>
{include file='tiki-page_bar.tpl'}
