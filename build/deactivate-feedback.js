(function(){
function p(e,a){return e.querySelector(a)}function _(e){const a=document.createElement("div");a.id="wpapm-deactivate-feedback-root",a.hidden=!0;const v=e.reasons.map(t=>`
      <label class="wpapm-radio">
        <input type="radio" name="wpapm-deact-reason" value="${h(t.id)}" />
        <span>${s(t.label)}</span>
      </label>`).join("");a.innerHTML=`
    <div class="wpapm-backdrop" data-wpapm-deact-dismiss aria-hidden="true"></div>
    <div class="wpapm-dialog wpapm-dialog--md" role="dialog" aria-modal="true" aria-labelledby="wpapm-deact-title" tabindex="-1">
      <div class="wpapm-dialog__header">
        <h2 id="wpapm-deact-title" class="wpapm-dialog__title">${s(e.i18n.title)}</h2>
        <button type="button" class="wpapm-icon-btn" data-wpapm-deact-dismiss aria-label="${h(e.i18n.close)}">×</button>
      </div>
      <div class="wpapm-dialog__body">
        <p class="wpapm-section-lead">${s(e.i18n.lead)}</p>
        <fieldset class="wpapm-field">
          <legend>
            ${s(e.i18n.reasonLegend)}
            <span class="wpapm-field__optional">(${s(e.i18n.optional)})</span>
          </legend>
          <div class="wpapm-radio-stack">
            ${v}
          </div>
        </fieldset>
        <div class="wpapm-field">
          <label for="wpapm-deact-details">
            ${s(e.i18n.detailsLabel)}
            <span class="wpapm-field__optional">(${s(e.i18n.optional)})</span>
          </label>
          <textarea id="wpapm-deact-details" rows="3" maxlength="2000" placeholder="${h(e.i18n.detailsPlaceholder)}"></textarea>
        </div>
        <div class="wpapm-field">
          <label class="wpapm-checkbox">
            <input type="checkbox" id="wpapm-deact-diagnostics" />
            <span>${s(e.i18n.diagnosticsLabel)}</span>
          </label>
          <p class="wpapm-field-hint">${s(e.i18n.diagnosticsHint)}</p>
        </div>
      </div>
      <div class="wpapm-dialog__footer">
        <div class="wpapm-actions wpapm-actions--dialog wpapm-actions--spread">
          <button type="button" class="wpapm-btn wpapm-btn--secondary" data-wpapm-deact-skip>${s(e.i18n.skip)}</button>
          <button type="button" class="wpapm-btn" data-wpapm-deact-submit aria-live="polite" aria-busy="false">${s(e.i18n.submit)}</button>
        </div>
      </div>
    </div>
  `,document.body.appendChild(a);let d="",r=!1,l=null;const u=p(a,".wpapm-dialog"),o=p(a,"[data-wpapm-deact-submit]"),m=p(a,"[data-wpapm-deact-skip]"),k=t=>{r=t,o&&(o.disabled=t,o.setAttribute("aria-busy",t?"true":"false"),o.textContent=t?e.i18n.sending:e.i18n.submit),m&&(m.disabled=t)},f=()=>{r||(a.hidden=!0,d="",document.removeEventListener("keydown",E),document.removeEventListener("focusin",L),l==null||l.focus())},y=()=>{const t=d;f(),t&&(window.location.href=t)},E=t=>{if(t.key==="Escape"){t.preventDefault(),f();return}if(t.key==="Tab"){const i=Array.from(a.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]),textarea:not([disabled]),select:not([disabled]),[tabindex]:not([tabindex="-1"])')),n=i[0],c=i[i.length-1];!n||!c?(t.preventDefault(),u==null||u.focus()):t.shiftKey&&(document.activeElement===n||document.activeElement===u)?(t.preventDefault(),c.focus()):!t.shiftKey&&document.activeElement===c&&(t.preventDefault(),n.focus())}},L=t=>{var n;if(a.hidden||a.contains(t.target))return;(n=a.querySelector('a[href],button:not([disabled]),input:not([disabled]),textarea:not([disabled]),select:not([disabled]),[tabindex]:not([tabindex="-1"])')||u)==null||n.focus()},g=t=>{var b;l=document.activeElement instanceof HTMLElement?document.activeElement:null,d=t;const i=p(a,"#wpapm-deact-details"),n=p(a,"#wpapm-deact-diagnostics");a.querySelectorAll('input[name="wpapm-deact-reason"]').forEach(w=>{w.checked=!1}),i&&(i.value=""),n&&(n.checked=!1),a.hidden=!1,document.addEventListener("keydown",E),document.addEventListener("focusin",L),(b=a.querySelector('a[href],button:not([disabled]),input:not([disabled]),textarea:not([disabled]),select:not([disabled]),[tabindex]:not([tabindex="-1"])')||u)==null||b.focus()};return a.querySelectorAll("[data-wpapm-deact-dismiss]").forEach(t=>{t.addEventListener("click",()=>f())}),m==null||m.addEventListener("click",()=>y()),o==null||o.addEventListener("click",async()=>{if(r||!d)return;const t=a.querySelector('input[name="wpapm-deact-reason"]:checked'),i=p(a,"#wpapm-deact-details"),n=p(a,"#wpapm-deact-diagnostics"),c=(t==null?void 0:t.value)??"",b=(i==null?void 0:i.value.trim())??"",w=!!(n!=null&&n.checked);if(c===""&&b===""&&!w){y();return}k(!0);try{await fetch(e.restUrl,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-WP-Nonce":e.nonce},body:JSON.stringify({reason:c,details:b,include_diagnostics:w})})}catch{}finally{k(!1),y()}}),{root:a,open:g,close:f}}function s(e){return e.replaceAll("&","&amp;").replaceAll("<","&lt;").replaceAll(">","&gt;").replaceAll('"',"&quot;").replaceAll("'","&#39;")}function h(e){return s(e)}function $(){const e=window.wpapmDeactivateFeedback;if(!(e!=null&&e.pluginBasename)||!e.restUrl)return;const a=_(e),v=`tr[data-plugin="${CSS.escape(e.pluginBasename)}"] span.deactivate a`;document.addEventListener("click",d=>{const r=d.target;if(!(r instanceof Element))return;const l=r.closest(v);l instanceof HTMLAnchorElement&&(d.preventDefault(),d.stopPropagation(),a.open(l.href))},!0)}document.readyState==="loading"?document.addEventListener("DOMContentLoaded",$):$();

})();