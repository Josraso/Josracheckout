{**
 * 2. Envío (mismas clases y nombres que el checkout de PrestaShop para los módulos de transporte)
 *}
{assign var=d value=$jco.delivery}
<h2 class="jco-h"><span class="jco-n">2</span> {l s='Envío' mod='josracheckout'}</h2>

{if $d.freebar}
  <div class="jco-freebar{if $d.freebar.reached} is-done{/if}">
    {if $d.freebar.reached}
      <p>{l s='¡Tienes el envío gratis!' mod='josracheckout'}</p>
    {else}
      <p>{l s='Te faltan %s para el envío gratis' sprintf=[$d.freebar.left] mod='josracheckout'}</p>
    {/if}
    <span class="jco-freebar__bar"><i style="width:{$d.freebar.pct|intval}%"></i></span>
  </div>
{/if}

<div id="checkout-delivery-step" class="jco-delivery">
  {$d.hook_before nofilter}
  {if $d.options|count}
    <div class="delivery-options" id="js-delivery" data-jco-delivery>
      {foreach from=$d.options item=carrier}
        {assign var=on value=$d.selected == $carrier.key}
        <div class="delivery-option js-delivery-option jco-opt{if $on} is-on{/if}">
          <label class="jco-opt__row" for="delivery_option_{$carrier.id|intval}">
            <input type="radio" name="delivery_option[{$d.id_address|intval}]" id="delivery_option_{$carrier.id|intval}" value="{$carrier.key}" {if $on}checked{/if} data-jco-carrier>
            <span class="jco-rd"></span>
            {if $carrier.logo}<span class="jco-logo"><img src="{$carrier.logo}" alt="" loading="lazy"></span>{/if}
            <span class="jco-opt__t">
              <b class="carrier-name">{$carrier.name}</b>
              {if $carrier.delay}<span class="carrier-delay">{$carrier.delay}</span>{/if}
            </span>
            <span class="jco-opt__p carrier-price{if $carrier.is_free_price} is-free{/if}">{$carrier.price}</span>
          </label>
          {if $carrier.extraContent}
            <div class="carrier-extra-content js-carrier-extra-content" {if !$on}hidden{/if}>{$carrier.extraContent nofilter}</div>
          {/if}
        </div>
      {/foreach}
    </div>
  {elseif $d.needs_carrier}
    {if $d.needs_postcode}
      <p class="jco-info">{l s='Escribe tu código postal para ver los transportes disponibles.' mod='josracheckout'}</p>
    {else}
      <p class="jco-warn">{l s='No hay transportes disponibles para esta dirección. Revisa el país y el código postal o escríbenos.' mod='josracheckout'}</p>
    {/if}
  {/if}

  {foreach from=$d.unavailable item=u}
    <div class="jco-opt is-off">
      <div class="jco-opt__row">
        <span class="jco-rd"></span>
        {if $u.logo}<span class="jco-logo"><img src="{$u.logo}" alt="" loading="lazy"></span>{/if}
        <span class="jco-opt__t"><b>{$u.name}</b><span>{l s='No disponible para tu zona' mod='josracheckout'}</span></span>
      </div>
    </div>
  {/foreach}

  {$d.hook_after nofilter}

  {if $d.gift.allowed || $d.recyclable_allowed || $d.message_allowed}
    <div class="jco-extras">
      {if $d.recyclable_allowed}
        <label class="jco-check"><input type="checkbox" name="jco[recyclable]" value="1" data-jco-giftwrap {if $d.recyclable}checked{/if}> <span>{l s='Prefiero embalaje reciclado' mod='josracheckout'}</span></label>
      {/if}
      {if $d.gift.allowed}
        <label class="jco-check"><input type="checkbox" name="jco[gift]" value="1" data-jco-giftwrap data-jco-gift-toggle {if $d.gift.is_gift}checked{/if}> <span>{l s='Envolver para regalo' mod='josracheckout'}{if $d.gift.price} (+{$d.gift.price}){/if}</span></label>
        <label class="jco-float jco-float--area" data-jco-gift-msg {if !$d.gift.is_gift}hidden{/if}>
          <span class="jco-float__label">{l s='Mensaje para la tarjeta (opcional)' mod='josracheckout'}</span>
          <textarea name="jco[gift_message]" rows="2" maxlength="1000">{$d.gift.message}</textarea>
        </label>
      {/if}
      {if $d.message_allowed}
        <label class="jco-float jco-float--area">
          <span class="jco-float__label">{l s='Comentario del pedido (opcional)' mod='josracheckout'}</span>
          <textarea name="jco[message]" rows="2" maxlength="1200">{$d.message}</textarea>
        </label>
      {/if}
    </div>
  {/if}
</div>
