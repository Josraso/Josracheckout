{**
 * Dirección guardada elegida + buscador entre las demás (no se listan todas)
 *}
<div class="jco-picker" data-jco-picker="{$which}">
  <div class="jco-opt is-on jco-picked" data-jco-picked {if !$selected}hidden{/if}>
    <div class="jco-opt__row">
      <span class="jco-rd"></span>
      <span class="jco-opt__t"><b data-jco-picked-alias>{if $selected}{$selected.alias}{/if}</b><span data-jco-picked-html>{if $selected}{$selected.formatted nofilter}{/if}</span></span>
    </div>
    <div class="jco-picked__actions">
      <button type="button" class="jco-chip" data-jco-picker-edit>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 17.2V21h3.8l11-11-3.8-3.8-11 11zM20.7 7a1 1 0 0 0 0-1.4l-2.3-2.3a1 1 0 0 0-1.4 0l-1.8 1.8 3.8 3.8L20.7 7z"/></svg>
        {l s='Editar' mod='josracheckout'}
      </button>
      {if $a.saved_count > 1}
        <button type="button" class="jco-chip jco-chip--main" data-jco-picker-open>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7h11l-3-3 1.4-1.4L21.8 8l-5.4 5.4L15 12l3-3H7V7zm10 10H6l3 3-1.4 1.4L2.2 16l5.4-5.4L9 12l-3 3h11v2z"/></svg>
          {l s='Cambiar dirección' mod='josracheckout'}
        </button>
      {/if}
    </div>
  </div>
  <div class="jco-picker__panel" data-jco-picker-panel hidden>
    <div class="jco-picker__head">
      <b>{l s='Elige otra dirección' mod='josracheckout'}</b>
      <button type="button" class="jco-chip jco-chip--close" data-jco-picker-close aria-label="{l s='Cerrar' mod='josracheckout'}">&times; {l s='Cerrar' mod='josracheckout'}</button>
    </div>
    <label class="jco-float">
      <span class="jco-float__label">{if $a.saved_count > 1}{l s='Busca entre tus %d direcciones (nombre, calle, ciudad…)' sprintf=[$a.saved_count] mod='josracheckout'}{else}{l s='Tus direcciones' mod='josracheckout'}{/if}</span>
      <input type="search" data-jco-picker-q autocomplete="off">
    </label>
    <div class="jco-picker__results" data-jco-picker-results></div>
  </div>
  <div class="jco-picker__actions">
    <button type="button" class="jco-btn jco-btn--ghost" data-jco-picker-new {if !$selected}hidden{/if}>+ {l s='Nueva dirección' mod='josracheckout'}</button>
    <button type="button" class="jco-chip" data-jco-picker-saved {if $selected}hidden{/if}>{l s='Usar una dirección guardada' mod='josracheckout'}</button>
  </div>
</div>
