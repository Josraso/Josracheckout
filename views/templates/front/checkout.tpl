{**
 * Josra Checkout - página de compra en un paso
 *}
{extends file=$layout}

{block name='header'}
  {if $jco.simple_header}
    {include file='module:josracheckout/views/templates/front/partials/head.tpl'}
  {else}
    {$smarty.block.parent}
  {/if}
{/block}

{block name='content'}
  <section id="jco" class="jco" data-jco
           style="--jco-accent:{$jco.colors.accent|escape:'html':'UTF-8'};--jco-on-accent:{$jco.colors.accent_text|escape:'html':'UTF-8'};--jco-ink:{$jco.colors.ink|escape:'html':'UTF-8'};">
    <div class="jco-alert" data-jco-errors hidden role="alert"></div>
    {if $jco.honeypot}
      <div class="jco-hp" aria-hidden="true"><label>jco-hp<input type="text" name="jco[jco_hp]" tabindex="-1" autocomplete="one-time-code" data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other" value=""></label></div>
    {/if}
    <div class="jco-grid">
      <div class="jco-col jco-col--data">
        <div class="jco-card" id="jco-block-customer" data-jco-block="customer">
          {include file='module:josracheckout/views/templates/front/partials/customer.tpl'}
        </div>
        <div class="jco-card" id="jco-block-addresses" data-jco-block="addresses">
          {include file='module:josracheckout/views/templates/front/partials/addresses.tpl'}
        </div>
      </div>
      <div class="jco-col jco-col--ship">
        <div class="jco-card" id="jco-block-delivery" data-jco-block="delivery">
          {include file='module:josracheckout/views/templates/front/partials/delivery.tpl'}
        </div>
        <div class="jco-card" id="jco-block-payment" data-jco-block="payment">
          {include file='module:josracheckout/views/templates/front/partials/payment.tpl'}
        </div>
      </div>
      <div class="jco-col jco-col--summary">
        <div class="jco-card jco-summary" id="jco-block-summary" data-jco-block="summary">
          {include file='module:josracheckout/views/templates/front/partials/summary.tpl'}
        </div>
      </div>
    </div>
    <div class="jco-mbar" data-jco-mbar>
      <div class="jco-mbar__t"><span>{l s='Total' mod='josracheckout'}</span><b data-jco-mbar-total>{$jco.summary.cart.totals.total.value|escape:'html':'UTF-8'}</b></div>
      <button type="button" class="jco-pay jco-pay--small" data-jco-pay-proxy>{l s='Pagar' mod='josracheckout'}</button>
    </div>
  </section>
{/block}

{block name='footer'}
  {if $jco.simple_header}
    {include file='module:josracheckout/views/templates/front/partials/foot.tpl'}
  {else}
    {$smarty.block.parent}
  {/if}
{/block}
