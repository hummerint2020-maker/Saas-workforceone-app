const { chromium, devices } = require('playwright');const B='http://127.0.0.1:8080';
const CSS=`
.is-soon .ews-att-result,.is-soon-h .ews-att-day-meta{display:none!important}
.wfo-app .wfo-att .wfo-att-stats{grid-template-columns:repeat(var(--n),minmax(0,1fr))!important}
.wfo-app .wfo-att .ews-att-stat{min-width:0}
.wfo-om-banner,.wfo-app .wfo-att .wfo-om-banner{padding:10px 14px!important;margin:0!important}.wfo-om-banner[data-min] ul{display:none!important}
.om-line{display:flex;align-items:center;gap:8px;flex-wrap:wrap;width:100%;border:0;background:none;font:inherit;color:#6A4500;text-align:start;padding:0;cursor:pointer}.om-line b{font-size:14px}.om-line em{font-style:normal;background:#fff;border-radius:99px;padding:4px 11px;font-size:12px;font-weight:700;color:#A51D3E}.om-line i{margin-inline-start:auto;font-style:normal;font-size:12.5px;font-weight:700;background:#fff;color:#5B3FD9;border-radius:10px;padding:7px 12px}.om-line svg{flex:none}
.wfo-app .wfo-att .wfo-sp-bar,.wfo-sp-bar{padding:10px 14px!important;margin:0!important;display:flex!important;flex-direction:row!important;align-items:center!important;justify-content:space-between;gap:10px}.wfo-sp-bar-text span{display:none!important}.wfo-sp-bar-text b{font-size:14px!important}.wfo-sp-bar form,.wfo-sp-bar button{margin:0!important}
.wfo-app .wfo-att .wfo-wl-banner{padding:10px 14px!important;margin:0!important}
.wfo-app .wfo-att .ews-att-plan-legend,.wfo-app .wfo-att .ews-att-control-title span{display:none!important}
.wfo-app .wfo-att .ews-day-quick{display:grid!important;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:6px}.wfo-app .wfo-att .ews-day-quick>label{grid-column:1/-1}.wfo-app .wfo-att .ews-day-quick>select{margin:0!important;font-size:13px!important}
.one .ews-day-quick{grid-template-columns:minmax(0,1fr)!important}
@media(min-width:701px){.wfo-attg thead th em{display:table!important;margin:4px auto 0!important}.wfo-app .wfo-att .ews-day-quick .wfo-om-day,.wfo-app .wfo-att .ews-day-quick .wfo-mom-day{display:none!important}
 .wfo-attg thead .wfo-om-day,.wfo-attg thead .wfo-mom-day{display:inline-flex!important;margin:4px 1px 0!important;padding-inline:7px!important}
 .wfo-app .wfo-att .ews-att-employee{display:table-cell}.wfo-app .wfo-att .ews-att-stat{padding-inline:12px!important}}
@media(max-width:700px){
 .wfo-app .wfo-att .ews-att-result span,.wfo-app .wfo-att .ews-att-result{white-space:normal!important;overflow:visible!important;text-overflow:clip!important;text-align:center;line-height:1.25}
 .wfo-app .wfo-att .wfo-attg-chip b{white-space:normal!important;overflow:visible!important;text-overflow:clip!important;line-height:1.15}
 .wfo-att-intro,.wfo-app .wfo-att .ews-att-control-title{display:none!important}
 .wfo-app .wfo-att .wfo-att-stats{grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:6px!important}
 .wfo-app .wfo-att .ews-att-stat{grid-column:auto!important;flex-direction:row!important;align-items:center!important;gap:7px!important;padding:8px!important;border-radius:14px}
 .wfo-app .wfo-att .ews-att-stat>span:first-child{width:26px!important;height:26px!important;border-radius:9px;flex:none}.wfo-app .wfo-att .ews-att-stat>span:first-child svg{width:15px;height:15px}.wfo-app .wfo-att .ews-att-stat>span:not(:first-child){width:auto!important;height:auto!important;display:block!important;background:none!important;color:inherit;flex:1;text-align:start}.wfo-app .wfo-att .ews-att-stat>.wfo-icon,.wfo-app .wfo-att .ews-att-stat>svg,.wfo-app .wfo-att .wfo-ac-card-go{display:none!important}
 .wfo-app .wfo-att .ews-att-stat b{font-size:16px!important;line-height:1.1}.wfo-app .wfo-att .ews-att-stat small{font-size:10.5px!important;line-height:1.15;white-space:normal;margin:0}.wfo-lt-split{display:none!important}
 .wfo-app .wfo-att .ews-att-control-head{display:grid!important;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:8px!important}.wfo-app .wfo-att .ews-att-tools{display:contents!important}.wfo-app .wfo-att .ews-att-search{grid-column:1/-1}
 .wfo-app .wfo-att .ews-att-branch-filter{margin:0!important;min-width:0}.wfo-app .wfo-att .ews-att-filter>span{display:none}.wfo-app .wfo-att .ews-att-filter select{font-size:14px!important}
 .wfo-app .wfo-att .ews-day-quick-actions{grid-auto-columns:176px!important}.wfo-app .wfo-att .ews-day-quick .wfo-om-day,.wfo-app .wfo-att .ews-day-quick .wfo-mom-day{margin:0!important;justify-content:center;width:auto!important}
 .wfo-app .wfo-att .wfo-wl-banner p{display:none}.wfo-app .wfo-att .wfo-wl-banner h3{font-size:14px!important}
 .wfo-app .wfo-att .ews-day-quick>select{padding-inline:6px 2px!important;font-size:12.5px!important}
 .om-line b{flex:1 1 auto}.om-line em{order:3}
}`;
const FIX=()=>{const heads=[...document.querySelectorAll('.wfo-attg thead th')].slice(1);const today=new Date('2026-12-21');const wk=new URLSearchParams(location.search).get('week');let t=heads.findIndex(h=>h.classList.contains('is-today'));if(t<0)t=wk?-1:99;
 heads.forEach((h,i)=>{if(i>t)h.classList.add('is-soon-h')});
 document.querySelectorAll('.ews-att-employee-row').forEach(r=>[...r.querySelectorAll('td.ews-att-day')].forEach((d,i)=>{if(i>t&&d.querySelector('.ews-att-result.pending'))d.classList.add('is-soon')}));
 const st=document.querySelector('.wfo-att-stats');if(st)st.style.setProperty('--n',st.children.length);
 const om=document.querySelector('.wfo-om-banner');if(om){om.dataset.min='1';const h=om.querySelector('h3').textContent.trim(),ico=om.querySelector('svg').outerHTML,days=[...om.querySelectorAll('.wfo-om-pill')].map(x=>'<em>'+x.textContent.trim()+'</em>').join('');om.firstElementChild.style.display='none';om.insertAdjacentHTML('afterbegin','<button type="button" class="om-line">'+ico+'<b>'+h+'</b>'+days+'<i>Details</i></button>');}
 document.querySelectorAll('.wfo-attg-fill-branch option:first-child').forEach(o=>o.textContent='Branch…');
 if(innerWidth<700)document.querySelectorAll('.ews-day-quick').forEach(q=>{const b=q.querySelector('.wfo-attg-fill-branch'),s=q.querySelector('[data-ews-fill-day]');if(b)s.after(b)});};
(async()=>{const b=await chromium.launch();
for(const [n,o] of [['desk',{viewport:{width:1366,height:768}}],['phone',{...devices['iPhone 13'],deviceScaleFactor:2}]]){
 const c=await b.newContext({...o,serviceWorkers:'block'});const p=await c.newPage();
 await p.goto(B+'/wp-login.php');await p.fill('#user_login','admin');await p.fill('#user_pass','admin');await p.click('#wp-submit');await p.waitForLoadState('load');
 for(const k of ['before','after']){await p.goto(B+'/app/?ews_view=attendance'+(process.argv[2]?'&week='+process.argv[2]:''),{waitUntil:'load'});
  await p.evaluate(()=>{const e=document.getElementById('ews-pwa-install');if(e)e.remove();document.querySelectorAll('.ews-att-team-label').forEach(x=>x.textContent=x.textContent.replace('PZ ',''))});
  if(k==='after'){await p.addStyleTag({content:CSS});await p.evaluate(FIX)}await p.waitForTimeout(400);
  const m=await p.evaluate(()=>({first:Math.round(document.querySelector('.ews-att-employee-row').getBoundingClientRect().top+scrollY),h:document.documentElement.scrollHeight,sw:document.documentElement.scrollWidth,cut:[...document.querySelectorAll('.ews-att-result span,.wfo-attg-chip b')].filter(e=>e.offsetParent&&e.scrollWidth>e.clientWidth+1).length}));console.log(n,k,JSON.stringify(m),k==='after'&&n==='phone'?await p.evaluate(()=>document.querySelector('.ews-att-stat').innerHTML.replace(/<svg.*?svg>/g,'SVG')):'');
  if(n==='phone'){await p.evaluate(()=>{const t=document.querySelector('.wfo-tabbar');t.style.position='static';t.style.display='none'});await p.screenshot({path:`ba${process.argv[3]||''}-phone-${k}.png`,fullPage:true,clip:{x:0,y:0,width:390,height:2300}})}
  else await p.screenshot({path:`ba${process.argv[3]||''}-desk-${k}.png`,fullPage:true,clip:{x:0,y:0,width:1366,height:1500}});
 }await c.close();}await b.close();})();
