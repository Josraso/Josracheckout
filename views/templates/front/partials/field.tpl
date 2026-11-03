{**
 * Un campo de formulario de PrestaShop (FormField) con el aspecto del checkout
 *}
{if $field.type == 'hidden'}
  <input type="hidden" name="{$field.input_name}" value="{$field.value}">
{else}
  {assign var=err value=!empty($field.errors)}
  <div class="jco-field jco-field--{$field.type}{if $field.required} is-required{/if}{if $err} has-error{/if}" data-jco-field="{$field.key}">
    {if $field.type == 'checkbox'}
      <label class="jco-check">
        <input type="checkbox" name="{$field.input_name}" id="{$field.input_id}" value="1" {if $field.value}checked{/if} {if $field.required}required{/if}>
        <span>{$field.label nofilter}</span>
      </label>
    {elseif $field.type == 'radio-buttons'}
      <div class="jco-radios">
        <span class="jco-radios__label">{$field.label}</span>
        {foreach from=$field.availableValues key=v item=l}
          <label class="jco-radio"><input type="radio" name="{$field.input_name}" value="{$v}" {if $field.value == $v}checked{/if}> <span>{$l}</span></label>
        {/foreach}
      </div>
    {elseif $field.type == 'select' || $field.type == 'countrySelect'}
      <label class="jco-float" for="{$field.input_id}">
        <span class="jco-float__label">{$field.label}{if !$field.required} <em>({l s='opcional' mod='josracheckout'})</em>{/if}</span>
        <select name="{$field.input_name}" id="{$field.input_id}" {if $field.required}required{/if}
                {if $field.name == 'id_country'}data-jco-country{elseif $field.name == 'id_state'}data-jco-state{/if}>
          {if $field.type == 'select'}<option value="" disabled {if !$field.value}selected{/if}>{l s='Elige…' mod='josracheckout'}</option>{/if}
          {foreach from=$field.availableValues key=v item=l}
            <option value="{$v}" {if $field.value == $v}selected{/if}>{$l}</option>
          {/foreach}
        </select>
      </label>
    {elseif $field.type == 'textarea'}
      <label class="jco-float jco-float--area" for="{$field.input_id}">
        <span class="jco-float__label">{$field.label}{if !$field.required} <em>({l s='opcional' mod='josracheckout'})</em>{/if}</span>
        <textarea name="{$field.input_name}" id="{$field.input_id}" rows="2" {if $field.required}required{/if}>{$field.value}</textarea>
      </label>
    {else}
      {if $field.type == 'email'}{assign var=itype value='email'}{elseif $field.type == 'password'}{assign var=itype value='password'}{elseif $field.name == 'phone' || $field.name == 'phone_mobile' || $field.type == 'tel'}{assign var=itype value='tel'}{else}{assign var=itype value='text'}{/if}
      <label class="jco-float" for="{$field.input_id}">
        <span class="jco-float__label">{$field.label}{if !$field.required} <em>({l s='opcional' mod='josracheckout'})</em>{/if}</span>
        <input type="{$itype}" name="{$field.input_name}" id="{$field.input_id}" value="{$field.value}"
               {if $field.maxLength}maxlength="{$field.maxLength|intval}"{/if} {if $field.required}required{/if}
               {if $field.name == 'email'}autocomplete="email"{elseif $field.name == 'firstname'}autocomplete="given-name"{elseif $field.name == 'lastname'}autocomplete="family-name"{elseif $field.name == 'address1'}autocomplete="address-line1" data-jco-street{elseif $field.name == 'address2'}autocomplete="address-line2"{elseif $field.name == 'postcode'}autocomplete="postal-code" data-jco-postcode{elseif $field.name == 'city'}autocomplete="address-level2" data-jco-city{elseif $field.name == 'phone' || $field.name == 'phone_mobile'}autocomplete="tel"{elseif $field.type == 'password'}autocomplete="new-password"{/if}>
        {if $itype == 'password'}<button type="button" class="jco-eye" data-jco-eye aria-label="{l s='Mostrar contraseña' mod='josracheckout'}" title="{l s='Mostrar contraseña' mod='josracheckout'}"></button>{/if}
      </label>
    {/if}
    {if $field.help}<p class="jco-help">{$field.help}</p>{/if}
    {if $field.name == 'email'}<div class="jco-note" data-jco-note hidden></div>{/if}
    <p class="jco-err" data-jco-err>{if $err}{foreach from=$field.errors item=e}{$e} {/foreach}{/if}</p>
  </div>
{/if}
