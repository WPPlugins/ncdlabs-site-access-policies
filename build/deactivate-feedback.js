(function(){
function i(e,a){return e.querySelector(a)}function L(e){const a=document.createElement("div");a.id="wpapm-deactivate-feedback-root",a.hidden=!0;const w=e.reasons.map(t=>`
      <label class="wpapm-radio">
        <input type="radio" name="wpapm-deact-reason" value="${v(t.id)}" />
        <span>${n(t.label)}</span>
      </label>`).join("");a.innerHTML=`
    <div class="wpapm-backdrop" data-wpapm-deact-dismiss aria-hidden="true"></div>
    <div class="wpapm-dialog wpapm-dialog--md" role="dialog" aria-modal="true" aria-labelledby="wpapm-deact-title" tabindex="-1">
      <div class="wpapm-dialog__header">
        <h2 id="wpapm-deact-title" class="wpapm-dialog__title">${n(e.i18n.title)}</h2>
        <button type="button" class="wpapm-icon-btn" data-wpapm-deact-dismiss aria-label="${v(e.i18n.close)}">×</button>
      </div>
      <div class="wpapm-dialog__body">
        <p class="wpapm-section-lead">${n(e.i18n.lead)}</p>
        <fieldset class="wpapm-field">
          <legend>
            ${n(e.i18n.reasonLegend)}
            <span class="wpapm-field__optional">(${n(e.i18n.optional)})</span>
          </legend>
          <div class="wpapm-radio-stack">
            ${w}
          </div>
        </fieldset>
        <div class="wpapm-field">
          <label for="wpapm-deact-details">
            ${n(e.i18n.detailsLabel)}
            <span class="wpapm-field__optional">(${n(e.i18n.optional)})</span>
          </label>
          <textarea id="wpapm-deact-details" rows="3" maxlength="2000" placeholder="${v(e.i18n.detailsPlaceholder)}"></textarea>
        </div>
        <div class="wpapm-field">
          <label class="wpapm-checkbox">
            <input type="checkbox" id="wpapm-deact-diagnostics" />
            <span>${n(e.i18n.diagnosticsLabel)}</span>
          </label>
          <p class="wpapm-field-hint">${n(e.i18n.diagnosticsHint)}</p>
        </div>
      </div>
      <div class="wpapm-dialog__footer">
        <div class="wpapm-actions wpapm-actions--dialog wpapm-actions--spread">
          <button type="button" class="wpapm-btn wpapm-btn--secondary" data-wpapm-deact-skip>${n(e.i18n.skip)}</button>
          <button type="button" class="wpapm-btn" data-wpapm-deact-submit>${n(e.i18n.submit)}</button>
        </div>
      </div>
    </div>
  `,document.body.appendChild(a);let s="",d=!1;const l=i(a,".wpapm-dialog"),p=i(a,"[data-wpapm-deact-submit]"),r=i(a,"[data-wpapm-deact-skip]"),f=t=>{d=t,p&&(p.disabled=t,p.textContent=t?e.i18n.sending:e.i18n.submit),r&&(r.disabled=t)},m=()=>{d||(a.hidden=!0,s="",document.removeEventListener("keydown",h))},b=()=>{const t=s;m(),t&&(window.location.href=t)},h=t=>{t.key==="Escape"&&(t.preventDefault(),m())},g=t=>{s=t;const c=i(a,"#wpapm-deact-details"),o=i(a,"#wpapm-deact-diagnostics");a.querySelectorAll('input[name="wpapm-deact-reason"]').forEach(u=>{u.checked=!1}),c&&(c.value=""),o&&(o.checked=!1),a.hidden=!1,document.addEventListener("keydown",h),l==null||l.focus()};return a.querySelectorAll("[data-wpapm-deact-dismiss]").forEach(t=>{t.addEventListener("click",()=>m())}),r==null||r.addEventListener("click",()=>b()),p==null||p.addEventListener("click",async()=>{if(d||!s)return;const t=a.querySelector('input[name="wpapm-deact-reason"]:checked'),c=i(a,"#wpapm-deact-details"),o=i(a,"#wpapm-deact-diagnostics"),u=(t==null?void 0:t.value)??"",y=(c==null?void 0:c.value.trim())??"",k=!!(o!=null&&o.checked);if(u===""&&y===""&&!k){b();return}f(!0);try{await fetch(e.restUrl,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-WP-Nonce":e.nonce},body:JSON.stringify({reason:u,details:y,include_diagnostics:k})})}catch{}finally{f(!1),b()}}),{root:a,open:g,close:m}}function n(e){return e.replaceAll("&","&amp;").replaceAll("<","&lt;").replaceAll(">","&gt;").replaceAll('"',"&quot;").replaceAll("'","&#39;")}function v(e){return n(e)}function $(){const e=window.wpapmDeactivateFeedback;if(!(e!=null&&e.pluginBasename)||!e.restUrl)return;const a=L(e),w=`tr[data-plugin="${CSS.escape(e.pluginBasename)}"] span.deactivate a`;document.addEventListener("click",s=>{const d=s.target;if(!(d instanceof Element))return;const l=d.closest(w);l instanceof HTMLAnchorElement&&(s.preventDefault(),s.stopPropagation(),a.open(l.href))},!0)}document.readyState==="loading"?document.addEventListener("DOMContentLoaded",$):$();

})();