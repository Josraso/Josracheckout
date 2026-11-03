{**
 * Josra Checkout - cabecera simplificada (logo, compra segura y volver al carrito)
 *}
<div class="jco-head" data-jco-head>
  <div class="jco-head__in">
    <a class="jco-head__logo" href="{$jco.head.home|escape:'html':'UTF-8'}" title="{$jco.head.name|escape:'html':'UTF-8'}">
      {if $jco.head.logo}
        <img src="{$jco.head.logo|escape:'html':'UTF-8'}" alt="{$jco.head.name|escape:'html':'UTF-8'}">
      {else}
        <span>{$jco.head.name|escape:'html':'UTF-8'}</span>
      {/if}
    </a>
    <span class="jco-head__secure">
      <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M12 1 4 4v6c0 5.5 3.4 10.7 8 12 4.6-1.3 8-6.5 8-12V4l-8-3zm0 6a3 3 0 0 1 3 3v1h1v6H8v-6h1v-1a3 3 0 0 1 3-3zm0 1.6c-.8 0-1.4.6-1.4 1.4v1h2.8v-1c0-.8-.6-1.4-1.4-1.4z"/></svg>
      {l s='Compra segura' mod='josracheckout'}
    </span>
    <span class="jco-head__side">
      {if $jco.head.phone}
        <a class="jco-head__phone" href="tel:{$jco.head.phone|replace:' ':''|escape:'html':'UTF-8'}">{$jco.head.phone|escape:'html':'UTF-8'}</a>
      {/if}
      <a class="jco-head__back" href="{$jco.cart_url|escape:'html':'UTF-8'}">&larr; {l s='Volver al carrito' mod='josracheckout'}</a>
    </span>
  </div>
</div>
