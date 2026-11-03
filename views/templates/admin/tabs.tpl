{**
 * Josra Checkout - pestañas de la configuración
 *}
<div class="panel jco-admin-head">
  <div class="panel-heading"><i class="icon-shopping-cart"></i> {l s='Compra en un paso' mod='josracheckout'}</div>
  {if $jco_enabled}
    <div class="alert alert-success">{l s='Activo: la página de pedido de la tienda abre este checkout.' mod='josracheckout'} <a href="{$jco_front_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener">{l s='Abrir' mod='josracheckout'}</a></div>
  {else}
    <div class="alert alert-warning">{l s='Desactivado: la tienda usa el checkout de PrestaShop. Puedes probar este en' mod='josracheckout'} <a href="{$jco_front_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener">{$jco_front_url|escape:'html':'UTF-8'}</a> {l s='(con algo en el carrito) antes de activarlo.' mod='josracheckout'}</div>
  {/if}
  <ul class="nav nav-tabs">
    {foreach from=$jco_tabs key=k item=t}
      <li class="{if $t.active}active{/if}"><a href="{$t.url|escape:'html':'UTF-8'}">{$t.label|escape:'html':'UTF-8'}</a></li>
    {/foreach}
  </ul>
</div>
