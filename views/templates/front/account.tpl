{**
 * Josra Checkout - crear cuenta / dirección de Mi cuenta con el tipo de cliente
 *}
{extends file='page.tpl'}

{block name='page_title'}{$jcoacc.title}{/block}

{block name='page_content'}
  <section id="jco-account" class="jco jco-acc" data-jco-account
           style="--jco-accent:{$jcoacc.colors.accent|escape:'html':'UTF-8'};--jco-on-accent:{$jcoacc.colors.accent_text|escape:'html':'UTF-8'};--jco-ink:{$jcoacc.colors.ink|escape:'html':'UTF-8'};">
    <form method="post" action="" novalidate data-jco-acc-form>
      <div data-jco-acc-body>
        {include file='module:josracheckout/views/templates/front/partials/account-form.tpl'}
      </div>
      {if $jcoacc.honeypot}
        <div class="jco-hp" aria-hidden="true"><label>Website<input type="text" name="jco[website]" tabindex="-1" autocomplete="off" value=""></label></div>
      {/if}
    </form>
  </section>
{/block}
