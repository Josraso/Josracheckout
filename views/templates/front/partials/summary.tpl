{**
 * Tu pedido: productos, regalos, cupones, totales, condiciones y el botón único de pagar
 *}
{assign var=s value=$jco.summary}
{assign var=cart value=$s.cart}
<div class="jco-sum-head">
  <h2 class="jco-h jco-h--plain">{l s='Tu pedido' mod='josracheckout'}</h2>
  <span class="jco-h__aside">{$cart.summary_string} · <a href="{$jco.cart_url}" class="jco-link">{l s='editar carrito' mod='josracheckout'}</a></span>
</div>
{$s.hook_top nofilter}
{foreach from=$s.errors item=e}<p class="jco-warn">{$e}</p>{/foreach}

<div class="jco-items">
  {foreach from=$cart.products item=product}
    <div class="jco-item" data-id-product="{$product.id_product|intval}" data-id-product-attribute="{$product.id_product_attribute|intval}" data-id-customization="{$product.id_customization|intval}">
      {if $product.cover}
        <img src="{if isset($product.cover.bySize.small_default)}{$product.cover.bySize.small_default.url}{else}{$product.cover.small.url}{/if}" alt="" loading="lazy">
      {else}
        <span class="jco-item__ph"></span>
      {/if}
      <div class="jco-item__t">
        <b>{$product.name}</b>
        {if $product.attributes}<span>{foreach from=$product.attributes key=k item=v name=at}{$k}: {$v}{if !$smarty.foreach.at.last}, {/if}{/foreach}</span>{/if}
        {* lo que otros módulos añaden a la línea, como en el carrito de PrestaShop (p. ej. la etiqueta REGALO de josra_giftproduct) *}
        {capture name=jco_extra}{hook h='displayCartExtraProductActions' product=$product}{/capture}
        {if $smarty.capture.jco_extra}<div class="jco-item__extra">{$smarty.capture.jco_extra nofilter}</div>{/if}
        {if !$product.is_gift}
          <span class="jco-qty">
            <button type="button" data-jco-qty="down" data-id-product="{$product.id_product|intval}" data-id-product-attribute="{$product.id_product_attribute|intval}" data-id-customization="{$product.id_customization|intval}" aria-label="{l s='Quitar una' mod='josracheckout'}">−</button>
            <b>{$product.quantity|intval}</b>
            <button type="button" data-jco-qty="up" data-id-product="{$product.id_product|intval}" data-id-product-attribute="{$product.id_product_attribute|intval}" data-id-customization="{$product.id_customization|intval}" aria-label="{l s='Añadir una' mod='josracheckout'}">+</button>
            <button type="button" class="jco-del" data-jco-qty="delete" data-id-product="{$product.id_product|intval}" data-id-product-attribute="{$product.id_product_attribute|intval}" data-id-customization="{$product.id_customization|intval}">{l s='Eliminar' mod='josracheckout'}</button>
          </span>
        {else}
          <span class="jco-tag">{l s='Regalo' mod='josracheckout'}</span>
        {/if}
      </div>
      <div class="jco-item__p">{$product.total}</div>
    </div>
  {/foreach}
</div>

{if $s.gifts && !$s.gifts.items && $s.gifts.hint}
  <p class="jco-gifts__hint">{$s.gifts.hint}</p>
{/if}
{if $s.gifts && $s.gifts.items}
  <div class="jco-gifts">
    <p class="jco-gifts__h">{if $s.gifts.multi}{l s='Elige tus regalos' mod='josracheckout'}{else}{l s='Elige tu regalo' mod='josracheckout'}{/if} <span class="jco-tag">{l s='Gratis' mod='josracheckout'}</span></p>
    <div class="jco-gifts__grid">
      {foreach from=$s.gifts.items item=g}
        <button type="button" class="jco-gift{if $g.selected} is-on{/if}" data-jco-gift="{$g.id|intval}" aria-pressed="{if $g.selected}true{else}false{/if}">
          {if $g.image}<img src="{$g.image}" alt="" loading="lazy">{/if}
          <span>{$g.name}</span>
          {if $g.selected}<small>{l s='Elegido' mod='josracheckout'}</small>{/if}
        </button>
      {/foreach}
    </div>
    {if $s.gifts.hint}<p class="jco-gifts__hint">{$s.gifts.hint}</p>{/if}
  </div>
{/if}

{if $s.vouchers_allowed}
  <div class="jco-voucher">
    {if $s.applied}
      <ul class="jco-voucher__list">
        {foreach from=$s.applied item=v}
          <li>
            <span class="jco-voucher__name">{$v.name}{if $v.code} <code>{$v.code}</code>{/if}</span>
            {if $v.amount}<b>{$v.amount}</b>{/if}
            <button type="button" class="jco-voucher__del" data-jco-voucher-del="{$v.id|intval}" aria-label="{l s='Quitar el cupón' mod='josracheckout'}" title="{l s='Quitar el cupón' mod='josracheckout'}">&times;</button>
          </li>
        {/foreach}
      </ul>
    {/if}
    <div class="jco-voucher__row">
      <input type="text" data-jco-voucher-code placeholder="{l s='¿Tienes un cupón?' mod='josracheckout'}" aria-label="{l s='Código de cupón' mod='josracheckout'}">
      <button type="button" class="jco-btn jco-btn--ghost" data-jco-voucher-add>{l s='Aplicar' mod='josracheckout'}</button>
    </div>
    {if $cart.discounts}
      <p class="jco-voucher__hint">{l s='Disponibles:' mod='josracheckout'}
        {foreach from=$cart.discounts item=dc}<button type="button" class="jco-link" data-jco-voucher-code-fill="{$dc.code}">{$dc.code}</button> {$dc.name}. {/foreach}
      </p>
    {/if}
  </div>
{/if}

<div class="jco-totals">
  {foreach from=$cart.subtotals item=sub}
    {if $sub && $sub.value && $sub.type !== 'tax'}
      <div class="jco-totals__row{if $sub.type == 'discount'} is-disc{/if}"><span>{$sub.label}</span><span>{$sub.value}</span></div>
    {/if}
  {/foreach}
  {* comisión del método de pago elegido (contra reembolso, PayPal...): la pone el JS con los datos del módulo *}
  <div class="jco-totals__row is-fee" data-jco-fee hidden><span data-jco-fee-label></span><span data-jco-fee-value></span></div>
  {if $s.tax_mode == 'full' && $s.taxes}
    {* desglose: base imponible y cada impuesto (IVA por tipo, recargo de equivalencia...) *}
    <div class="jco-totals__breakdown">
      <div class="jco-totals__row is-base"><span>{l s='Base imponible' mod='josracheckout'}</span><span>{$s.taxes.base}</span></div>
      {foreach from=$s.taxes.lines item=t}
        <div class="jco-totals__row is-tax"><span>{$t.label}</span><span>{$t.value}</span></div>
      {/foreach}
    </div>
  {/if}
  <div class="jco-totals__big"><span>{$cart.totals.total.label}</span><b data-jco-total data-base="{$cart.totals.total.value}" data-base-amount="{$cart.totals.total.amount}">{$cart.totals.total.value}</b></div>
  {if isset($s.tax_free) && $s.tax_free}
    <div class="jco-totals__tax">{l s='(sin impuestos)' mod='josracheckout'}</div>
  {elseif $s.tax_mode == 'none' || $s.tax_mode == 'full'}
    {if isset($cart.labels.tax_short) && $cart.labels.tax_short}<div class="jco-totals__tax">{$cart.labels.tax_short}</div>{/if}
  {elseif isset($cart.subtotals.tax) && $cart.subtotals.tax && $cart.subtotals.tax.value}
    <div class="jco-totals__tax">{$cart.subtotals.tax.label} {$cart.subtotals.tax.value}</div>
  {elseif isset($cart.labels.tax_short) && $cart.labels.tax_short}
    <div class="jco-totals__tax">{$cart.labels.tax_short}</div>
  {/if}
</div>

{if $jco.payment.conditions|count}
  <div id="conditions-to-approve" class="js-conditions-to-approve jco-conditions">
    {foreach from=$jco.payment.conditions key=name item=condition}
      <div class="jco-field" data-jco-field="conditions.{$name}">
        <label class="jco-check">
          <input type="checkbox" id="conditions_to_approve[{$name}]" name="conditions_to_approve[{$name}]" value="1" required>
          <span class="js-terms">{$condition nofilter}</span>
        </label>
        <p class="jco-err" data-jco-err></p>
      </div>
    {/foreach}
  </div>
{/if}

{$jco.payment.hook_before_confirmation nofilter}

<div class="jco-captcha" data-jco-captcha="checkout"></div>

<div id="payment-confirmation" class="js-payment-confirmation">
  <div class="ps-shown-by-js">
    <div class="jco-alert jco-alert--pay" data-jco-pay-errors hidden role="alert"></div>
    <button type="button" class="jco-pay" data-jco-pay>
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M17 9V7a5 5 0 0 0-10 0v2H5v13h14V9h-2zM9 7a3 3 0 0 1 6 0v2H9V7zm4 9.7V19h-2v-2.3a2 2 0 1 1 2 0z"/></svg>
      <span data-jco-pay-label data-tpl="{l s='Pagar %s' sprintf=['%s'] mod='josracheckout'}">{l s='Pagar %s' sprintf=[$cart.totals.total.value] mod='josracheckout'}</span>
    </button>
  </div>
</div>
