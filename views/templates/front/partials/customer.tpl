{**
 * 1. Tus datos
 *}
{assign var=c value=$jco.customer}
<h2 class="jco-h"><span class="jco-n">1</span> {l s='Tus datos' mod='josracheckout'}
  {if !$c.known}<button type="button" class="jco-link jco-h__aside" data-jco-toggle-login>{l s='¿Ya tienes cuenta? Inicia sesión' mod='josracheckout'}</button>{/if}
</h2>

{if $c.known}
  <div class="jco-known">
    <p><strong>{$c.firstname} {$c.lastname}</strong><br><span>{$c.email}</span></p>
    <a href="{$c.logout_url}" class="jco-link">{if $c.is_guest}{l s='No soy yo' mod='josracheckout'}{else}{l s='Cerrar sesión' mod='josracheckout'}{/if}</a>
  </div>
{else}
  <div class="jco-login" data-jco-login hidden>
    <p class="jco-sub">{l s='Inicia sesión y usa tus direcciones guardadas.' mod='josracheckout'}</p>
    <label class="jco-float"><span class="jco-float__label">{l s='Email' mod='josracheckout'}</span><input type="email" data-jco-login-email autocomplete="email"></label>
    <label class="jco-float"><span class="jco-float__label">{l s='Contraseña' mod='josracheckout'}</span><input type="password" data-jco-login-password autocomplete="current-password"><button type="button" class="jco-eye" data-jco-eye aria-label="{l s='Mostrar contraseña' mod='josracheckout'}" title="{l s='Mostrar contraseña' mod='josracheckout'}"></button></label>
    <div class="jco-captcha" data-jco-captcha="login"></div>
    <p class="jco-err" data-jco-login-err></p>
    <div class="jco-login__actions">
      <button type="button" class="jco-btn" data-jco-login-submit>{l s='Entrar' mod='josracheckout'}</button>
      <a href="{$c.password_url}" class="jco-link">{l s='¿Has olvidado la contraseña?' mod='josracheckout'}</a>
      <button type="button" class="jco-link" data-jco-toggle-login>{l s='Seguir sin iniciar sesión' mod='josracheckout'}</button>
    </div>
  </div>

  <div class="jco-customer" data-jco-customer>
    {foreach from=$c.fields item=field}
      {include file='module:josracheckout/views/templates/front/partials/field.tpl' field=$field}
    {/foreach}

    {if $c.guest_allowed}
      <label class="jco-switch">
        <input type="checkbox" name="jco[create_account]" value="1" data-jco-create-account {if $c.create_account}checked{/if}>
        <span class="jco-switch__ui"></span>
        <span>{l s='Crear una cuenta' mod='josracheckout'}<small>{l s='Para seguir el pedido y comprar más rápido la próxima vez.' mod='josracheckout'}</small></span>
      </label>
    {else}
      <input type="hidden" name="jco[create_account]" value="1">
    {/if}
    {if $c.password}
      <div class="jco-password" data-jco-password {if !$c.create_account}hidden{/if}>
        {assign var=pf value=$c.password}
        {include file='module:josracheckout/views/templates/front/partials/field.tpl' field=$pf}
      </div>
    {/if}
    {if $c.hook_create_account_form}<div class="jco-hook">{$c.hook_create_account_form nofilter}</div>{/if}
  </div>
{/if}
