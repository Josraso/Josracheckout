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
{* Con la cabecera simplificada no se pinta el menú del tema, pero el JavaScript de Warehouse lo busca siempre
   (new Ta(".js-mobile-menu")) y daba «Cannot read properties of null». Hueco vacío e invisible para que no falle. *}
<div class="js-mobile-menu" hidden aria-hidden="true" style="display:none">
  <span class="js-mobile-menu__header"></span><span class="js-mobile-menu__title"></span>
  <button type="button" class="js-mobile-menu__back-btn" tabindex="-1"></button>
  <button type="button" class="js-mobile-menu__close" tabindex="-1"></button>
  <span class="js-mobile-menu__language-currency"></span>
</div>
