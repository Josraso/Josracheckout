{**
 * Formulario de crear cuenta / dirección (se vuelve a pintar al cambiar el tipo o el país)
 *}
<div class="jco-alert" data-jco-errors hidden role="alert"></div>
<input type="hidden" name="jco[create_account]" value="1">
{if isset($jcoacc.id_address)}<input type="hidden" name="jco[id_address]" value="{$jcoacc.id_address|intval}">{/if}
{if $jcoacc.back}<input type="hidden" name="back" value="{$jcoacc.back|escape:'html':'UTF-8'}">{/if}

<div class="jco-card jco-acc__card">
  <p class="jco-sub jco-acc__intro">{$jcoacc.intro}</p>

  {if count($jcoacc.types) > 1}
    <div class="jco-itype jco-acc__type">
      <span class="jco-itype__label">{l s='¿Cómo quieres tus facturas?' mod='josracheckout'}</span>
      <div class="jco-seg" role="radiogroup">
        {foreach from=$jcoacc.types item=t}
          <label class="jco-seg__opt">
            <input type="radio" name="jco[invoice_type]" value="{$t.id}" data-jco-itype {if $t.id == $jcoacc.type}checked{/if}>
            <span>{$t.name}</span>
          </label>
        {/foreach}
      </div>
      {if $jcoacc.type_note}<p class="jco-itype__note">{$jcoacc.type_note}</p>{/if}
    </div>
  {else}
    <input type="hidden" name="jco[invoice_type]" value="{$jcoacc.type}">
  {/if}

  {if !$jcoacc.known}
    <h2 class="jco-h jco-h--sub jco-acc__h">{l s='Tus datos' mod='josracheckout'}
      <a href="{$jcoacc.login_url}" class="jco-link jco-h__aside">{l s='¿Ya tienes cuenta? Inicia sesión' mod='josracheckout'}</a>
    </h2>
    <div class="jco-customer" data-jco-customer>
      {foreach from=$jcoacc.customer_fields item=field}
        {include file='module:josracheckout/views/templates/front/partials/field.tpl' field=$field}
      {/foreach}
      {if $jcoacc.password}
        {include file='module:josracheckout/views/templates/front/partials/field.tpl' field=$jcoacc.password}
      {/if}
    </div>
  {/if}

  <h2 class="jco-h jco-h--sub jco-acc__h">{$jcoacc.address_title}</h2>
  {if $jcoacc.address_sub}<p class="jco-sub">{$jcoacc.address_sub}</p>{/if}
  <div class="jco-addr-form" data-jco-addr="delivery" {if $jcoacc.photon}data-jco-photon{/if}>
    {foreach from=$jcoacc.address_fields item=field}
      {include file='module:josracheckout/views/templates/front/partials/field.tpl' field=$field}
    {/foreach}
  </div>

  {if !$jcoacc.known && $jcoacc.hook_create_account_form}<div class="jco-hook">{$jcoacc.hook_create_account_form nofilter}</div>{/if}
  {if !$jcoacc.known}<div class="jco-captcha" data-jco-captcha="register"></div>{/if}

  <div class="jco-acc__actions">
    <button type="submit" class="jco-pay jco-acc__submit" data-jco-acc-submit>{$jcoacc.button}</button>
    {if $jcoacc.mode == 'address'}<a href="{$jcoacc.addresses_url}" class="jco-link">{l s='Volver a mis direcciones' mod='josracheckout'}</a>{/if}
  </div>
</div>
