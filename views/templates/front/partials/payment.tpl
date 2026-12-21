{**
 * 3. Pago (mismos ids y clases que el checkout de PrestaShop para que el JS de los módulos de pago funcione)
 *}
{assign var=p value=$jco.payment}
<h2 class="jco-h"><span class="jco-n">3</span> {l s='Pago' mod='josracheckout'}</h2>
<div id="checkout-payment-step" class="jco-payment">
  {$p.hook_top nofilter}
  {if $p.is_free}
    <p class="jco-sub">{l s='Este pedido no necesita pago.' mod='josracheckout'}</p>
  {/if}
  <div class="payment-options" data-jco-payments data-jco-pay-default="{$p.default|escape:'html':'UTF-8'}" {if $p.is_free}hidden{/if}>
    {foreach from=$p.options item=option}
      <div class="jco-opt jco-opt--pay{if !empty($option.jco_more)} jco-opt--more{/if}" data-jco-pay-option="{$option.id}"{if !empty($option.jco_more)} hidden{/if}>
        <div id="{$option.id}-container" class="payment-option">
          <label class="jco-opt__row" for="{$option.id}">
            <input class="ps-shown-by-js{if $option.binary} binary{/if}" id="{$option.id}" data-module-name="{$option.module_name}" data-jco-key="{if isset($option.jco_key)}{$option.jco_key|escape:'html':'UTF-8'}{/if}"{if !empty($option.jco_pending)} data-jco-pending="1"{/if} name="payment-option" type="radio" required
                   {if $p.is_free || $p.options|count == 1}checked{/if}>
            <span class="jco-rd"></span>
            <span class="jco-opt__t"><b>{$option.call_to_action_text}</b></span>
            {if $option.logo}<span class="jco-paylogo"><img src="{$option.logo}" alt="" loading="lazy"></span>{/if}
          </label>
        </div>
        {if $option.additionalInformation}
          <div id="{$option.id}-additional-information" class="js-additional-information definition-list additional-information jco-pay-info" hidden>
            {$option.additionalInformation nofilter}
          </div>
        {/if}
        <div id="pay-with-{$option.id}-form" class="js-payment-option-form jco-pay-form" hidden>
          {if $option.form}
            {$option.form nofilter}
          {else}
            <form id="payment-{$option.id}-form" method="POST" action="{$option.action nofilter}">
              {foreach from=$option.inputs item=input}
                <input type="{$input.type}" name="{$input.name}" value="{$input.value}">
              {/foreach}
              <button style="display:none" id="pay-with-{$option.id}" type="submit"></button>
            </form>
          {/if}
        </div>
      </div>
    {foreachelse}
      <p class="jco-warn">{l s='No hay ningún método de pago disponible para este pedido.' mod='josracheckout'}</p>
    {/foreach}
    {if $p.more}
      <button type="button" class="jco-paymore" data-jco-pay-more>{l s='Ver más formas de pago (%d)' sprintf=[$p.more] mod='josracheckout'}</button>
    {/if}
  </div>
  {$p.hook_binaries nofilter}
</div>
