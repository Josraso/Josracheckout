{**
 * Josra Checkout - pie simplificado
 *}
<div class="jco-foot" data-jco-foot>
  <div class="jco-foot__in">
    <span>&copy; {$jco.head.year|escape:'html':'UTF-8'} {$jco.head.name|escape:'html':'UTF-8'}</span>
    <nav>
      {foreach $jco.head.links as $lnk}
        <a href="{$lnk.url|escape:'html':'UTF-8'}" target="_blank" rel="noopener">{$lnk.title|escape:'html':'UTF-8'}</a>
      {/foreach}
      {if $jco.head.email}<a href="mailto:{$jco.head.email|escape:'html':'UTF-8'}">{$jco.head.email|escape:'html':'UTF-8'}</a>{/if}
    </nav>
  </div>
</div>
