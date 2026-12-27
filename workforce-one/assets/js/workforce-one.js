(function(){
/* Translations come from wp.i18n (languages/workforce-one-<locale>-<hash>.json). */
var ewsI18n=(window.wp&&window.wp.i18n)?window.wp.i18n:{__:function(s){return s;},sprintf:function(f){var a=[].slice.call(arguments,1),i=0;return f.replace(/%%|%(\d+\$)?[sd]/g,function(m,n){return m==='%%'?'%':a[n?parseInt(n,10)-1:i++];});}};
var __=function(s,d){return ewsI18n.__(s,d);}, ewsSprintf=ewsI18n.sprintf;
(function(){
    // One guard for every form, after the form's own handlers (bubble phase on document): a submit that
    // another script holds back (a confirmation, reading the GPS first) is not counted, so its re-send
    // goes through; a second click while a form is really being sent is ignored.
    function ewsGuardSubmit(e){
        var form=e.target;
        if(!form||form.tagName!=="FORM"||e.defaultPrevented)return;
        if(form.dataset.ewsSubmitting==="1"){
            e.preventDefault();
            return false;
        }
        form.dataset.ewsSubmitGuard="1";
        form.dataset.ewsSubmitting="1";
        if(ewsIsTimeForm(form))ewsWatchSubmit(form);
        // A disabled button is left out of the posted data, so the clicked one's name=value
        // (e.g. decision=approve) is carried in a hidden field before the buttons are disabled.
        var sub=e.submitter;
        if(sub&&sub.name){
            var carry=form.querySelector("input[data-ews-submitter]");
            if(!carry){carry=document.createElement("input");carry.type="hidden";carry.setAttribute("data-ews-submitter","1");form.appendChild(carry);}
            carry.name=sub.name;carry.value=sub.value;
        }
        var submitters=ewsSubmitters(form);
        submitters.forEach(function(btn){
            if(btn.dataset.ewsOriginalHtml===undefined) btn.dataset.ewsOriginalHtml=btn.innerHTML||btn.value||"";
            btn.disabled=true;
            // Only the pressed button shows it is working (a form with Approve and Reject showed both).
            if(sub&&btn!==sub)return;
            btn.classList.add("ews-submit-loading");
            if(btn.tagName==="BUTTON"){
                var spinner=btn.querySelector(".ews-btn-spinner");
                if(!spinner){
                    spinner=document.createElement("span");
                    spinner.className="ews-btn-spinner";
                    spinner.setAttribute("aria-hidden","true");
                    btn.insertBefore(spinner,btn.firstChild);
                }
            }
            btn.setAttribute("aria-busy","true");
        });
    }
    // Sign In / Sign Out (3.31.192): a request with no answer (a weak or switching network, a busy server, a stuck connection)
    // left the buttons locked until the page was opened again: on an installed app, a phone restart. After EWS_STUCK_MS the
    // buttons work again and the employee is told to check the connection; the server already refuses a second Sign In.
    var EWS_STUCK_MS=25000,ewsLeaving=false;
    function ewsIsTimeForm(f){var a=f.querySelector('input[name="action"]');return !!(a&&(a.value==="ews31_time_event"||a.value==="ews_presence_qr_signin"));}
    // The Sign In / Sign Out buttons have no type (a button in a form sends it): the guard looked only at type=submit, so a press
    // showed nothing and every later press was ignored without a word (3.31.192). Their forms count those buttons too.
    // Every form since 3.31.207: a button without a type (Leave, Schedule, Attendance) said nothing when pressed (owner).
    function ewsSubmitters(form){return form.querySelectorAll("button:not([type]),button[type=submit],input[type=submit]");}
    function ewsUnlock(form){
        form.dataset.ewsSubmitting="";
        ewsSubmitters(form).forEach(function(btn){
            btn.disabled=false;btn.classList.remove("ews-submit-loading");btn.removeAttribute("aria-busy");
            var sp=btn.querySelector(".ews-btn-spinner");if(sp)sp.remove();
        });
    }
    function ewsStuckNotice(){
        var old=document.getElementById("ews-stuck-modal");if(old)old.remove();
        var m=document.createElement("div");m.id="ews-stuck-modal";m.className="ews-ux-modal";m.setAttribute("data-type","warning");m.setAttribute("role","dialog");m.setAttribute("aria-modal","true");
        m.innerHTML='<div class="ews-ux-modal-card"><button type="button" class="ews-ux-close">×</button><div class="ews-ux-icon">!</div><h3></h3><p></p><div class="ews-ux-actions"><button type="button" class="ews-ux-ok"></button></div></div>';
        m.querySelector(".ews-ux-close").setAttribute("aria-label",__("Close","workforce-one"));
        m.querySelector("h3").textContent=__("No answer from the server yet","workforce-one");
        m.querySelector("p").textContent=__("Check your internet connection, then press again. If it was already recorded, the page will say so.","workforce-one");
        m.querySelector(".ews-ux-ok").textContent=__("OK","workforce-one");
        document.body.appendChild(m);
        m.querySelector(".ews-ux-ok").focus();
    }
    function ewsStuck(form,at){
        if(ewsLeaving||form.dataset.ewsSubmitting!=="1"||form.dataset.ewsSubmitAt!==String(at))return;
        ewsUnlock(form);
        // A face check already used: the next press checks the face again (the server takes each token once).
        var fv=form.querySelector('input[name="face_verified"]'),ft=form.querySelector('input[name="face_token"]');if(fv)fv.value="0";if(ft)ft.value="";
        ewsSignStatus(form,null);
        ewsStuckNotice();
    }
    // A line under the buttons says what is happening (owner, 3.31.193; docs/mockups: signin-status): what is being done now, and
    // after 8 s that the connection is slow. Offline mode uses it too (window.ewsSignStatus).
    // Found among the siblings, not only right after the buttons (offline mode's chip may come between: review 3.31.193, 4).
    function ewsStatusFind(form){
        var anchor=form.closest(".ews-time-actions")||form,kids=anchor.parentNode?anchor.parentNode.children:[];
        for(var i=0;i<kids.length;i++)if(kids[i].classList.contains("ews-sign-status"))return kids[i];
        return null;
    }
    function ewsStatusNode(form){
        var n=ewsStatusFind(form),anchor=form.closest(".ews-time-actions")||form;
        if(n)return n;
        n=document.createElement("p");n.className="ews-sign-status";n.setAttribute("role","status");n.setAttribute("aria-live","polite");n.dir="auto";
        anchor.parentNode.insertBefore(n,anchor.nextSibling);return n;
    }
    function ewsSignStatus(form,text){
        clearTimeout(form._ewsSlow);
        var n=ewsStatusFind(form);
        if(!text){if(n)n.textContent="";if(n)n.classList.remove("is-slow");if(n)n.hidden=true;return;}
        n=ewsStatusNode(form);n.hidden=false;n.classList.remove("is-slow");
        // Kept in the page and filled on the next frame, so screen readers announce it (review 3.31.193).
        var put=function(t){n.textContent=t;};
        if(window.requestAnimationFrame)window.requestAnimationFrame(function(){put(text);});else put(text);
        form._ewsSlow=setTimeout(function(){if(!n.hidden){put(__("The connection is slow. Still trying, please don't close the app.","workforce-one"));n.classList.add("is-slow");}},8000);
    }
    window.ewsSignStatus=ewsSignStatus;
    // A form sent by script (f.submit() fires no submit event: the face check's send) is locked and shown as working like a press
    // (owner, 3.31.193): the spinner, the line under the buttons, the 25 s watchdog.
    window.ewsMarkSending=function(form){
        if(!form||form.dataset.ewsSubmitting==="1")return;
        form.dataset.ewsSubmitGuard="1";form.dataset.ewsSubmitting="1";
        ewsSubmitters(form).forEach(function(btn){
            btn.disabled=true;btn.classList.add("ews-submit-loading");btn.setAttribute("aria-busy","true");
            if(btn.tagName==="BUTTON"&&!btn.querySelector(".ews-btn-spinner")){var sp=document.createElement("span");sp.className="ews-btn-spinner";sp.setAttribute("aria-hidden","true");btn.insertBefore(sp,btn.firstChild);}
        });
        if(ewsIsTimeForm(form))ewsWatchSubmit(form);
    };
    function ewsPressText(form){
        var t=form.querySelector('input[name="event_type"]');
        return t&&t.value==="sign_out"?__("Recording your Sign Out…","workforce-one"):__("Recording your Sign In…","workforce-one");
    }
    function ewsWatchSubmit(form){
        var at=Date.now();
        form.dataset.ewsSubmitAt=String(at);
        ewsSignStatus(form,ewsPressText(form));
        setTimeout(function(){if(document.visibilityState!=="hidden")ewsStuck(form,at);},EWS_STUCK_MS);
    }
    window.addEventListener("pagehide",function(){ewsLeaving=true;});
    window.addEventListener("pageshow",function(){ewsLeaving=false;});
    // Timers sleep while the app is in the background: coming back checks again.
    document.addEventListener("visibilitychange",function(){
        if(document.visibilityState!=="visible")return;
        ewsLeaving=false;
        document.querySelectorAll('form[data-ews-submitting="1"][data-ews-submit-at]').forEach(function(f){
            var at=Number(f.dataset.ewsSubmitAt||0);
            if(at&&Date.now()-at>=EWS_STUCK_MS)ewsStuck(f,at);
        });
    });
    function initEwsSubmitGuard(){
        if(window.ewsSubmitGuardOn)return;
        window.ewsSubmitGuardOn=true;
        document.addEventListener("submit",ewsGuardSubmit);
    }
    function ewsConfirmationMeta(form,submitter){
        var action=(form.querySelector("input[name=\"action\"]")||{}).value||"";
        var decision=submitter&&submitter.name==="decision"?submitter.value:"";
        // A form that carries its decision in a hidden field (the Overtime page's Approve / Reject forms) asks too.
        if(!decision){var hidden=form.querySelector("input[type=\"hidden\"][name=\"decision\"]");if(hidden)decision=hidden.value||"";}
        var cfg=window.ewsConfirmationConfig||{};
        if(cfg.global===false)return null;
        function enabled(key){return cfg.actions&&Object.prototype.hasOwnProperty.call(cfg.actions,key)?!!cfg.actions[key]:true;}
        var no=__("Reject","workforce-one");
        if(action==="ews_swap_cancel" && enabled("swap_cancel")) return [__("Cancel Shift Swap","workforce-one"),__("Are you sure you want to cancel this shift swap request?","workforce-one"),__("Cancel Swap","workforce-one")];
        if(action==="ews_leave_cancel" && !form.hasAttribute("data-lr-change") && enabled("leave_cancel")) return [__("Cancel Leave Request","workforce-one"),__("Are you sure you want to cancel this leave request?","workforce-one"),__("Cancel Leave","workforce-one")];
        if(decision!=="reject")return null;
        if(action==="ews_swap_respond") return enabled("swap_reject")?[__("Reject Shift Swap","workforce-one"),__("Are you sure you want to reject this shift swap request?","workforce-one"),no]:null;
        if(action==="ews_leave_cancel_respond") return enabled("leave_cancel_reject")?[__("Reject Cancellation","workforce-one"),__("Are you sure you want to reject this leave cancellation request?","workforce-one"),no]:null;
        if(action==="ews_overtime_request_respond") return enabled("overtime_reject")?[__("Reject Overtime Request","workforce-one"),__("Are you sure you want to reject this overtime request?","workforce-one"),no]:null;
        if(action==="ews_early_leave_respond") return enabled("early_leave_reject")?[__("Reject Early Leave Request","workforce-one"),__("Are you sure you want to reject this early leave request?","workforce-one"),no]:null;
        // A leave, and every other request on My approvals (a correction, a letter, an advance…): they were rejected at the first press (3.31.223).
        if(action==="ews_vacation_request_respond" && enabled("leave_reject")) return [__("Reject Leave Request","workforce-one"),__("Are you sure you want to reject this leave request?","workforce-one"),no];
        if(action!=="ews_vacation_request_respond" && form.hasAttribute("data-apv-form") && enabled("request_reject")) return [__("Reject this request?","workforce-one"),__("The employee is told right away.","workforce-one"),no];
        return null;
    }
    function ewsShowConfirm(form,submitter,meta){
        var old=document.getElementById("ews-action-confirm-modal");if(old)old.remove();
        var m=document.createElement("div");m.id="ews-action-confirm-modal";m.className="ews-ux-modal";m.setAttribute("data-type","warning");m.setAttribute("role","dialog");m.setAttribute("aria-modal","true");
        m.innerHTML=`<div class="ews-ux-modal-card"><button type="button" class="ews-ux-close" aria-label="">×</button><div class="ews-ux-icon">!</div><h3></h3><p></p><div class="ews-ux-actions"><button type="button" class="ews-ux-cancel"></button><button type="button" class="ews-ux-confirm"></button></div></div>`;
        m.querySelector(".ews-ux-close").setAttribute("aria-label",__("Close","workforce-one"));m.querySelector(".ews-ux-cancel").textContent=__("Cancel","workforce-one");
        m.querySelector("h3").textContent=meta[0];m.querySelector("p").textContent=meta[1];m.querySelector(".ews-ux-confirm").textContent=meta[2];
        document.body.appendChild(m);
        var close=function(){
            m.remove();
            form.dataset.ewsConfirmPending="";
            form.dataset.ewsConfirmApproved="";
            form.dataset.ewsSubmitting="";
            form.querySelectorAll("button[type=submit],input[type=submit]").forEach(function(btn){
                btn.disabled=false;
                btn.classList.remove("ews-submit-loading");
                btn.removeAttribute("aria-busy");
            });
        };
        m.querySelector(".ews-ux-close").onclick=close;m.querySelector(".ews-ux-cancel").onclick=close;
        m.addEventListener("click",function(e){if(e.target===m)close()});
        m.querySelector(".ews-ux-confirm").onclick=function(){
            m.remove();
            form.dataset.ewsConfirmApproved="1";
            form.dataset.ewsConfirmPending="";
            form.dataset.ewsSubmitting="";
            // The original submit button was disabled by the global loading guard
            // while the confirmation dialog was open. Re-enable it before
            // requestSubmit(); otherwise some browsers treat it as a disabled
            // submitter and the form submission may not occur.
            if(submitter){
                submitter.disabled=false;
                submitter.classList.remove("ews-submit-loading");
                submitter.removeAttribute("aria-busy");
            }
            form.requestSubmit(submitter||undefined);
        };
        document.addEventListener("keydown",function handler(e){if(e.key==="Escape"&&document.getElementById("ews-action-confirm-modal")){close();document.removeEventListener("keydown",handler)}},{once:false});
        m.querySelector(".ews-ux-confirm").focus();
    }
    function initEwsConfirmations(){
        document.querySelectorAll("form").forEach(function(form){
            if(form.dataset.ewsConfirmGuard==="1")return;
            form.dataset.ewsConfirmGuard="1";
            form.addEventListener("submit",function(e){
                if(form.dataset.ewsConfirmApproved==="1"){
                    form.dataset.ewsConfirmApproved="";
                    return;
                }
                var meta=ewsConfirmationMeta(form,e.submitter);
                if(!meta)return;
                e.preventDefault();
                form.dataset.ewsConfirmPending="1";
                ewsShowConfirm(form,e.submitter,meta);
            });
        });
    }
    if(document.readyState==="loading"){
        document.addEventListener("DOMContentLoaded",initEwsConfirmations);
    }else{
        initEwsConfirmations();
    }
    if(document.readyState==="loading") document.addEventListener("DOMContentLoaded",initEwsSubmitGuard);
    else initEwsSubmitGuard();
    window.addEventListener("pageshow",function(){document.querySelectorAll("form[data-ews-submit-guard]").forEach(function(form){form.dataset.ewsSubmitting="";form.dataset.ewsConfirmPending="";form.dataset.ewsConfirmApproved="";ewsSubmitters(form).forEach(function(btn){btn.disabled=false;btn.classList.remove("ews-submit-loading");btn.removeAttribute("aria-busy")});if(ewsIsTimeForm(form)){ewsSignStatus(form,null);var fv=form.querySelector('input[name="face_verified"]'),ft=form.querySelector('input[name="face_token"]');if(fv)fv.value="0";if(ft)ft.value="";}});initEwsSubmitGuard();initEwsConfirmations();});
})();

(function(){
// One-time results of a form (dw_added, cx_error, overtime_done…): same rule as app_view_url() in trait-frontend.php.
function ewsOnceKeys(u){var out=[];u.searchParams.forEach(function(v,k){if(k!=="task_done"&&/^(?:[a-z0-9]+_)*(?:error|sent|done|saved|added|moved|paid|adv|change|retry|success|rejected|updated|reset|conflict|imported)$/.test(k)&&out.indexOf(k)===-1)out.push(k)});return out;}
function ewsCloseGlobalModal(m){if(!m)return;m.remove();try{var u=new URL(window.location.href);ewsOnceKeys(u).forEach(function(k){u.searchParams.delete(k)});window.history.replaceState({},document.title,u.toString())}catch(e){}}
document.addEventListener("click",function(e){var b=e.target.closest(".ews-ux-ok,.ews-ux-close,.ews-ux-cancel");if(b){var m=b.closest(".ews-ux-modal");if(m)ewsCloseGlobalModal(m)}if(e.target.classList&&e.target.classList.contains("ews-ux-modal"))ewsCloseGlobalModal(e.target)});
document.addEventListener("keydown",function(e){if(e.key==="Escape"){var m=document.querySelector(".ews-ux-modal");if(m)ewsCloseGlobalModal(m)}});
function ewsConsumeGlobalFlash(){try{var u=new URL(window.location.href),keys=ewsOnceKeys(u);if(!keys.length)return;keys.forEach(function(k){u.searchParams.delete(k)});window.history.replaceState({},document.title,u.toString());var m=document.querySelector(".ews-ux-modal");if(m){var b=m.querySelector(".ews-ux-ok,.ews-ux-confirm");if(b)b.focus();}}catch(e){var m=document.querySelector(".ews-ux-modal");if(m){var b=m.querySelector(".ews-ux-ok,.ews-ux-confirm");if(b)b.focus();}}}
document.addEventListener("DOMContentLoaded",ewsConsumeGlobalFlash);
window.addEventListener("pageshow",function(){ewsConsumeGlobalFlash();});
/* Sign-in helpers (3.31.157, assets/js/login.js): signed in, the username kept after a wrong password is forgotten. */
document.addEventListener("DOMContentLoaded",function(){if(document.querySelector(".wfo-login-card"))return;try{sessionStorage.removeItem("ewsLoginUser")}catch(e){}});
})();


(function(){
    function initEwsNotificationBell(){
        document.querySelectorAll('.ews-notification-bell-wrap').forEach(function(wrap){
            var btn=wrap.querySelector('.ews-notification-bell');
            var menu=wrap.querySelector('.ews-notification-dropdown');
            if(!btn||!menu||wrap.dataset.ewsBellReady==='1') return;
            wrap.dataset.ewsBellReady='1';
            function close(){menu.hidden=true;btn.setAttribute('aria-expanded','false');}
            btn.addEventListener('click',function(e){
                e.preventDefault();e.stopPropagation();
                var open=menu.hidden;
                document.querySelectorAll('.ews-notification-dropdown').forEach(function(x){x.hidden=true;});
                document.querySelectorAll('.ews-notification-bell').forEach(function(x){x.setAttribute('aria-expanded','false');});
                menu.hidden=!open;btn.setAttribute('aria-expanded',open?'true':'false');
            });
            menu.addEventListener('click',function(e){e.stopPropagation();});
            wrap._ewsBellClose=close;
        });
    }
    function closeEwsNotificationBells(){document.querySelectorAll('.ews-notification-bell-wrap').forEach(function(wrap){if(typeof wrap._ewsBellClose==='function')wrap._ewsBellClose();});}
    document.addEventListener('click',function(e){if(e.target.closest('.ews-notification-bell-wrap'))return;closeEwsNotificationBells();});
    document.addEventListener('keydown',function(e){if(e.key==='Escape')closeEwsNotificationBells();});
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initEwsNotificationBell);else initEwsNotificationBell();
    window.addEventListener('pageshow',initEwsNotificationBell);
})();


(function(){
  function initFaceModule(module){
    if(!module || module.dataset.ewsFaceReady==='1') return;
    var apiBase=module.getAttribute('data-api-base')||'', serverEnrolled=module.getAttribute('data-server-enrolled')==='1';
    var wpNonce=module.getAttribute('data-wp-nonce')||'', modal=module.querySelector('#ews-face-modal'), video=module.querySelector('#ews-face-video');
    var status=module.querySelector('#ews-face-status'), state=module.querySelector('#ews-face-state');
    var stream=null,ready=false,busy=false,pendingForm=null;
    var faceRequired=module.getAttribute('data-face-required')==='1', faceCfg=JSON.parse(module.getAttribute('data-face-config')||'{}'),SAMPLE_COUNT=5,THRESHOLD=.60;

              
              var apiBase=module.getAttribute('data-api-base')||'', serverEnrolled=module.getAttribute('data-server-enrolled')==='1';
              var wpNonce=module.getAttribute('data-wp-nonce')||'', modal=module.querySelector('#ews-face-modal'),video=module.querySelector('#ews-face-video');
              // face-api.js and its models are bundled with the plugin (assets/vendor/face-api/).
              var vendorBase=module.getAttribute('data-vendor-base')||'';
              var status=module.querySelector('#ews-face-status'),state=module.querySelector('#ews-face-state');
              var stream=null,ready=false,busy=false,pendingForm=null;
              var faceRequired=module.getAttribute('data-face-required')==='1', faceCfg=JSON.parse(module.getAttribute('data-face-config')||'{}'),SAMPLE_COUNT=5,THRESHOLD=.60;

              function setStatus(s){if(status)status.textContent=s;}
              function profile(){return serverEnrolled?{template:true,samples:SAMPLE_COUNT}:null;}
              function refreshState(){
                var p=profile();
                if(state)state.textContent=p&&p.template?ewsSprintf(/* translators: %d: number of samples */__('Enrolled (%d samples)','workforce-one'),p.samples):__('Not enrolled','workforce-one');
                var open=module.querySelector('#ews-face-open'),enrollBtn=module.querySelector('#ews-face-enroll'),resetBtn=module.querySelector('#ews-face-reset');
                if(open)open.textContent=(p&&p.template?__('Verify Face','workforce-one'):__('Set Up / Verify Face','workforce-one'));
                if(enrollBtn)enrollBtn.style.display=p&&p.template?'none':'';
                if(resetBtn)resetBtn.style.display=p&&p.template?'':'none';
              }
              function dist(a,b){var s=0;for(var i=0;i<a.length;i++){var d=a[i]-b[i];s+=d*d;}return Math.sqrt(s);}
              function avg(ds){var o=new Array(ds[0].length).fill(0);ds.forEach(function(d){for(var i=0;i<d.length;i++)o[i]+=d[i];});for(var j=0;j<o.length;j++)o[j]/=ds.length;return o;}

              async function loadModels(){
                if(window.faceapi)return;
                await new Promise(function(resolve,reject){var s=document.createElement('script');
                  s.src=vendorBase+'face-api-0.22.2.min.js';
                  s.onload=resolve;s.onerror=function(){reject(new Error(__('Could not load face-api.js.','workforce-one')));};document.head.appendChild(s);});
                var base=vendorBase+'models';
                await Promise.all([faceapi.nets.tinyFaceDetector.loadFromUri(base),faceapi.nets.faceLandmark68Net.loadFromUri(base),faceapi.nets.faceRecognitionNet.loadFromUri(base)]);
              }
              async function startCamera(){
                if(!navigator.mediaDevices||!navigator.mediaDevices.getUserMedia)throw new Error(__('Camera is not supported by this browser.','workforce-one'));
                if(stream)return;
                stream=await navigator.mediaDevices.getUserMedia({video:{facingMode:'user',width:{ideal:640},height:{ideal:480}},audio:false});
                video.srcObject=stream;await video.play();
              }
              function stopCamera(){if(stream){stream.getTracks().forEach(function(x){x.stop();});stream=null;}if(video)video.srcObject=null;}

              async function detect(){
                var r=await faceapi.detectAllFaces(video,new faceapi.TinyFaceDetectorOptions({inputSize:parseInt(faceCfg.detector_input_size,10)||320,scoreThreshold:parseFloat(faceCfg.detector_score_threshold)||.35}))
                  .withFaceLandmarks().withFaceDescriptors();
                if(r.length===0)throw new Error(__('No face detected. Center your face and try again.','workforce-one'));
                if(r.length>1)throw new Error(__('More than one face detected. Only one person may be in the camera.','workforce-one'));
                return r[0];
              }
              function eyeEAR(p,ids){
                var a=Math.hypot(p[ids[0]].x-p[ids[1]].x,p[ids[0]].y-p[ids[1]].y);
                var b=Math.hypot(p[ids[2]].x-p[ids[3]].x,p[ids[2]].y-p[ids[3]].y);
                var c=Math.hypot(p[ids[4]].x-p[ids[5]].x,p[ids[4]].y-p[ids[5]].y);
                return (b+c)/(2*a||1);
              }
              function metrics(r){
                var p=r.landmarks.positions,l=eyeEAR(p,[36,39,37,41,38,40]),rr=eyeEAR(p,[42,45,43,47,44,46]);
                return {avg:(l+rr)/2,noseX:p[30].x,noseY:p[30].y};
              }

              async function calibratedLiveness(){
                setStatus(__('Liveness calibration: keep your eyes open and look at the camera…','workforce-one'));
                var vals=[],nose0=null;
                for(var i=0;i<(parseInt(faceCfg.baseline_samples,10)||15);i++){
                  var r=await detect(),m=metrics(r);vals.push(m.avg);
                  if(!nose0)nose0={x:m.noseX,y:m.noseY};
                  await new Promise(function(x){setTimeout(x,(parseInt(faceCfg.sample_interval_ms,10)||100));});
                }
                vals.sort(function(a,b){return a-b;});
                var baseline=vals[Math.floor(vals.length*.7)],threshold=baseline*(parseFloat(faceCfg.eye_drop_threshold)||.90);
                setStatus(__('Liveness: blink once slowly…','workforce-one'));
                var blink=false,move=false,closedSince=null,closedMin=1,started=Date.now();
                while(Date.now()-started<(parseInt(faceCfg.challenge_timeout_sec,10)||12)*1000){
                  var r=await detect(),m=metrics(r),e=m.avg;
                  if(Math.abs(m.noseX-nose0.x)>Math.max(parseFloat(faceCfg.head_move_px)||8,video.videoWidth*(parseFloat(faceCfg.head_move_ratio)||.018)))move=true;
                  if(e<threshold){
                    if(closedSince===null)closedSince=Date.now();
                    closedMin=Math.min(closedMin,e);
                  }else if(closedSince!==null){
                    var dur=Date.now()-closedSince;
                    if(dur>=(parseInt(faceCfg.blink_min_ms,10)||60)&&closedMin<baseline*(parseFloat(faceCfg.blink_min_drop)||.94))blink=true;
                    closedSince=null;closedMin=1;
                  }
                  var pct=Math.max(0,Math.min(99,Math.round((1-e/baseline)*100)));
                  setStatus(ewsSprintf(/* translators: 1: blink state, 2: movement state, 3: eye change percentage */__('Liveness: %1$s · %2$s · eye change %3$s%%','workforce-one'),(blink?__('✓ blink','workforce-one'):__('blink once','workforce-one')),(move?__('✓ movement','workforce-one'):__('gently move head','workforce-one')),pct));
                  if(blink&&move){setStatus(__('✓ Liveness passed.','workforce-one'));return true;}
                  await new Promise(function(x){setTimeout(x,(parseInt(faceCfg.sample_interval_ms,10)||100));});
                }
                if(!blink)throw new Error(__('Blink was not detected. Make one clear slow blink while looking at the camera.','workforce-one'));
                throw new Error(__('Blink detected. Gently move your head left or right and try again.','workforce-one'));
              }

              async function enroll(){
                if(serverEnrolled){setStatus(__('A face is already enrolled. Verify it or clear the existing enrollment first.','workforce-one'));return;}
                if(busy||!ready)return;busy=true;setStatus(ewsSprintf(/* translators: %d: total samples */__('Enrollment: sample 1 of %d','workforce-one'),SAMPLE_COUNT));
                try{
                  var ds=[];
                  for(var i=0;i<SAMPLE_COUNT;i++){var r=await detect();ds.push(Array.from(r.descriptor));
                    if(i<SAMPLE_COUNT-1){setStatus(ewsSprintf(/* translators: %d: sample number */__('Enrollment: sample %d captured. Slightly change your angle…','workforce-one'),i+1));await new Promise(function(x){setTimeout(x,(parseInt(faceCfg.enrollment_interval_ms,10)||650));});}}
                  var save=await fetch(apiBase+'face/enroll',{method:'POST',headers:{'Content-Type':'application/json','X-WP-Nonce':wpNonce},body:JSON.stringify({template:avg(ds)})});
                  var sj=await save.json();if(!save.ok||!sj.ok)throw new Error(sj.message||'Could not save face enrollment.');
                  serverEnrolled=true;refreshState();setStatus(__('✓ Face enrollment saved to Workforce One.','workforce-one'));
                }catch(e){setStatus(e.message||'Enrollment failed.');}finally{busy=false;}
              }

              async function verify(){
                if(busy||!ready)return;
                var p=profile();if(!p||!p.template){setStatus(__('No face is enrolled. Press Enroll Face first.','workforce-one'));return;}
                busy=true;
                try{
                  await calibratedLiveness();
                  var r=await detect();
                  // Offline mode (3.31.183): a Sign In / Out pressed offline keeps the face on the phone; the server matches it on arrival.
                  if(pendingForm&&pendingForm.getAttribute('data-wfo-offline')==='1'&&typeof window.wfoOfflineFace==='function'){
                    var of=pendingForm;pendingForm=null;of.removeAttribute('data-wfo-offline');closeModal();window.wfoOfflineFace(of,Array.from(r.descriptor));return;
                  }
                  // A single-use code from the server, asked for right before each check (3.31.91).
                  var cr=await fetch(apiBase+'face/challenge',{method:'GET',credentials:'same-origin',cache:'no-store',headers:{'X-WP-Nonce':wpNonce}});
                  var cj=await cr.json();if(!cr.ok||!cj.challenge)throw new Error(cj.message||'Face verification failed.');
                  // With "photo with Face Sign In" on: a small frame from the same camera image (3.31.92).
                  var photo='';
                  if(module.getAttribute('data-face-photo')==='1'&&video&&video.videoWidth){try{var cw=320,ch=Math.round(video.videoHeight*cw/video.videoWidth),cv=document.createElement('canvas');cv.width=cw;cv.height=ch;cv.getContext('2d').drawImage(video,0,0,cw,ch);photo=cv.toDataURL('image/jpeg',0.72);}catch(pe){photo='';}}
                  var vr=await fetch(apiBase+'face/verify',{method:'POST',headers:{'Content-Type':'application/json','X-WP-Nonce':wpNonce},body:JSON.stringify({template:Array.from(r.descriptor),challenge:cj.challenge,photo:photo})});
                  var vj=await vr.json();if(!vr.ok)throw new Error(vj.message||'Face verification failed.');
                  if(vj.ok){
                    setStatus(__('✓ Face verified.','workforce-one'));
                    if(pendingForm){
                      var hidden=pendingForm.querySelector('input[name="face_verified"]');
                      if(hidden)hidden.value='1';
                      // The server only trusts this single-use token, not face_verified.
                      var tok=pendingForm.querySelector('input[name="face_token"]');
                      if(!tok){tok=document.createElement('input');tok.type='hidden';tok.name='face_token';pendingForm.appendChild(tok);}
                      tok.value=vj.face_token||'';
                      var f=pendingForm;pendingForm=null;
                      // f.submit() fires no submit event: note the attempt here (templates/pwa/footer.php, 3.31.92).
                      if(window.ewsNoteAttempt)window.ewsNoteAttempt(f);
                      // The camera closes and the button shows it is sending, with the line under it (owner, 3.31.193).
                      setTimeout(function(){closeModal();if(window.ewsMarkSending)window.ewsMarkSending(f);if(f&&f.submit)f.submit();},250);
                    }
                  }else{pendingForm=null;setStatus(__('✕ Face did not match. Please try again.','workforce-one'));}
                }catch(e){setStatus(e.message||'Verification failed.');}
                finally{busy=false;}
              }

              async function openModal(){
                modal.classList.add('is-open');modal.setAttribute('aria-hidden','false');setStatus(__('Loading face model…','workforce-one'));
                try{await loadModels();ready=true;await startCamera();setStatus(profile()?'Ready. Verify your enrolled face.':'Ready. Enroll your face first.');}
                catch(e){setStatus(e.message||'Unable to initialize camera.');}
              }
              function closeModal(){modal.classList.remove('is-open');modal.setAttribute('aria-hidden','true');stopCamera();busy=false;pendingForm=null;}
              async function requestReset(){
                if(busy)return;
                if(!serverEnrolled){setStatus(__('No face enrollment to reset.','workforce-one'));return;}
                if(!confirm(__('Request a face reset? Your current enrollment will remain active until an administrator approves the reset.','workforce-one')))return;
                busy=true;setStatus(__('Submitting face reset request…','workforce-one'));
                try{
                  var rr=await fetch(apiBase+'face/reset-request',{method:'POST',headers:{'Content-Type':'application/json','X-WP-Nonce':wpNonce},body:'{}'});
                  var jj=await rr.json();if(!rr.ok||!jj.ok)throw new Error(jj.message||'Could not submit reset request.');
                  setStatus(__('✓ Reset request submitted. Your current face enrollment is still active.','workforce-one'));
                }catch(e){setStatus(e.message||'Could not submit reset request.');}
                finally{busy=false;}
              }

              refreshState();
              module.querySelector('#ews-face-open').addEventListener('click',openModal);
              module.querySelector('#ews-face-close').addEventListener('click',closeModal);
              module.querySelector('#ews-face-enroll').addEventListener('click',enroll);
              module.querySelector('#ews-face-verify').addEventListener('click',verify);
              module.querySelector('#ews-face-reset').addEventListener('click',requestReset);

              document.querySelectorAll('.ews-face-signin-form').forEach(function(form){
                form.addEventListener('submit',function(e){
                  if(!faceRequired)return;
                  var hidden=form.querySelector('input[name="face_verified"]');
                  if(hidden&&hidden.value==='1')return;
                  e.preventDefault();
                  pendingForm=form;
                  openModal();
                });
              });
              modal.addEventListener('click',function(e){if(e.target===modal)closeModal();});
              refreshState();
            
    module.dataset.ewsFaceReady='1';
  }
  function initAll(){document.querySelectorAll('.ews-face-module').forEach(initFaceModule);}
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initAll);else initAll();
  new MutationObserver(initAll).observe(document.body,{childList:true,subtree:true});
})();


/* Files on an iPhone (the reports' CSV and Excel too): assets/js/files.js since 3.31.210. */
})();

/* App frame (templates/app/layout.php): the profile menu, the phone's "More" sheet, and inline notices that fade out after 3 s. */
(function(){
    function initEwsAppFrame(){
        var trigger=document.querySelector(".ews-profile-menu-trigger");
        var menu=document.getElementById("ews-profile-menu-dropdown");
        if(trigger && menu){
            trigger.addEventListener("click",function(e){
                e.preventDefault();
                var open=trigger.getAttribute("aria-expanded")==="true";
                trigger.setAttribute("aria-expanded",open?"false":"true");
                menu.hidden=open;
            });
            document.addEventListener("click",function(e){
                if(!e.target.closest(".ews-profile-menu")){trigger.setAttribute("aria-expanded","false");menu.hidden=true;}
            });
        }
        var more=document.getElementById("wfo-more"),moreBtn=document.querySelector("[data-wfo-more-open]");
        if(more && moreBtn && typeof more.showModal==="function"){
            moreBtn.addEventListener("click",function(){more.showModal();moreBtn.setAttribute("aria-expanded","true");});
            more.addEventListener("close",function(){moreBtn.setAttribute("aria-expanded","false");moreBtn.focus();});
            more.querySelectorAll("[data-wfo-more-close]").forEach(function(b){b.addEventListener("click",function(){more.close();});});
            // A tap on the dimmed backdrop (outside the sheet) closes it.
            more.addEventListener("click",function(e){if(e.target===more)more.close();});
        }else if(more && moreBtn){
            // No <dialog> support: show the sheet's content in place.
            moreBtn.addEventListener("click",function(){var open=more.hasAttribute("open");if(open)more.removeAttribute("open");else more.setAttribute("open","");});
            more.querySelectorAll("[data-wfo-more-close]").forEach(function(b){b.addEventListener("click",function(){more.removeAttribute("open");});});
        }
        document.querySelectorAll(".ews-main .ews-notice,.ews-main .ews-time-success,.ews-main .ews-time-error,.ews-main .ews-profile-notice").forEach(function(el){
            setTimeout(function(){
                el.style.transition="opacity .35s ease, max-height .35s ease, margin .35s ease, padding .35s ease";
                el.style.opacity="0";el.style.maxHeight="0";el.style.marginTop="0";el.style.marginBottom="0";el.style.paddingTop="0";el.style.paddingBottom="0";
                setTimeout(function(){if(el.parentNode)el.parentNode.removeChild(el);},400);
            },3000);
        });
    }
    if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",initEwsAppFrame);else initEwsAppFrame();
})();

/* A photo link (data-wfo-photo: a day sheet's group photo, a signed payout sheet, a correction's photo)
   opens over the page. A new tab does nothing in the installed app on phones. */
(function(){
    function close(v){if(v&&v.parentNode)v.parentNode.removeChild(v);document.removeEventListener("keydown",onKey);}
    function onKey(e){if(e.key==="Escape")close(document.querySelector(".wfo-photo-view"));}
    document.addEventListener("click",function(e){
        var a=e.target.closest?e.target.closest("a[data-wfo-photo]"):null;
        if(!a)return;
        e.preventDefault();
        var v=document.createElement("div");
        v.className="wfo-photo-view";v.setAttribute("role","dialog");v.setAttribute("aria-modal","true");
        v.innerHTML='<button type="button" class="wfo-photo-x" aria-label="Close">×</button><span class="wfo-photo-wait" aria-hidden="true"></span><img alt="">';
        var img=v.querySelector("img");
        img.onload=function(){v.classList.add("is-ready");};
        img.src=a.href;
        img.alt=a.getAttribute("aria-label")||"";
        v.addEventListener("click",function(ev){if(ev.target===v||ev.target.classList.contains("wfo-photo-x"))close(v);});
        document.addEventListener("keydown",onKey);
        document.body.appendChild(v);
        v.querySelector(".wfo-photo-x").focus();
    });
})();

/* Swipe down to close a bottom sheet (owner, 2026-11-30): the More menu and the form sheets (New request, …). Only a drag that
   starts on the sheet's top edge (its handle and the strip around it) moves it, so a sheet full of things still scrolls; pulled
   down far enough, or quickly, it closes, otherwise it goes back. Phones only, where a sheet sits at the bottom. */
(function(){
    var ZONE=40,cur=null;
    function sheetOf(t){
        var d=t&&t.closest?t.closest("dialog[open]"):null;
        if(!d)return null;
        if(d.classList.contains("wfo-more"))return {dialog:d,box:d.querySelector(".wfo-more-sheet")};
        if(d.classList.contains("wfo-sheet"))return {dialog:d,box:d};
        return null;
    }
    document.addEventListener("touchstart",function(e){
        if(e.touches.length!==1||window.innerWidth>700)return;
        var s=sheetOf(e.target);
        if(!s||!s.box)return;
        var r=s.box.getBoundingClientRect(),y=e.touches[0].clientY;
        if(y<r.top||y>r.top+ZONE)return;
        cur={s:s,y0:y,t0:Date.now(),dy:0,moved:false};
    },{passive:true});
    document.addEventListener("touchmove",function(e){
        if(!cur)return;
        var dy=e.touches[0].clientY-cur.y0;
        if(!cur.moved&&Math.abs(dy)<6)return;   // a tap on the close button or the profile is still a tap
        if(!cur.moved){cur.moved=true;cur.s.box.style.transition="none";}
        cur.dy=Math.max(0,dy);
        cur.s.box.style.transform="translateY("+cur.dy+"px)";
        if(e.cancelable)e.preventDefault();
    },{passive:false});
    function end(){
        if(!cur)return;
        var c=cur,box=c.s.box;cur=null;
        if(!c.moved)return;
        var fast=c.dy>40&&(Date.now()-c.t0)<250;
        box.style.transition="transform .2s ease";
        if(c.dy>90||fast){
            box.style.transform="translateY(100%)";
            setTimeout(function(){c.s.dialog.close();box.style.transition="";box.style.transform="";},200);
        }else{
            box.style.transform="";
            setTimeout(function(){box.style.transition="";},220);
        }
    }
    document.addEventListener("touchend",end);
    document.addEventListener("touchcancel",end);
})();
/* A press is felt (3.31.207, owner): everything that can be pressed answers at once (app-shell.css, :active), and a link that opens
   another page stays marked until that page is there, so a slow connection does not look like a missed tap. */
(function(){
    // iPhone Safari shows :active only on a page that listens to touches.
    document.addEventListener("touchstart",function(){},{passive:true});
    function clear(){document.querySelectorAll(".wfo-going").forEach(function(a){a.classList.remove("wfo-going");a.removeAttribute("aria-busy");});}
    window.addEventListener("click",function(e){
        if(e.defaultPrevented||e.button||e.metaKey||e.ctrlKey||e.shiftKey||e.altKey||!e.target.closest)return;
        var a=e.target.closest("a[href]");
        if(!a||!a.closest(".wfo-app")||a.hasAttribute("download")||(a.target&&a.target!=="_self"))return;
        var u;try{u=new URL(a.href,location.href);}catch(x){return;}
        // A file (an export, a PDF) opens no page, and a place on this page needs no wait.
        if(u.origin!==location.origin||/\/admin-post\.php$/.test(u.pathname)||(u.hash&&u.pathname+u.search===location.pathname+location.search))return;
        clear();a.classList.add("wfo-going");a.setAttribute("aria-busy","true");
        setTimeout(clear,10000);
    });
    window.addEventListener("pageshow",clear);
})();

/* The page behind an open window stays where it is, and the window stays above the keyboard (owner, 2026-12-24, from their iPhone).
   One place for every window of the app: the sheets and the More menu (<dialog>), and the older ones made of a <div>.
   - An iPhone moves the page under an open window once the keyboard is up, whatever its overflow says. So while a window is open the page
     is fixed in place, and put back where it was after; a finger on something that does not scroll moves nothing.
   - The keyboard covers the page without making it smaller, and the iPhone slides what is seen down it. The part that is seen is given to
     app-shell.css (html.wfo-kb, --wfo-kb-*), which keeps the window inside it.
   Touch screens only; the rules for a computer are in app-shell.css. */
(function(){
    var OVER="dialog[open],.ews-ux-modal,.ews-modal-backdrop,.ews-profile-modal-backdrop,.ews-face-modal,.ews-fi-drawer,.ews-location-gate,.ews-file-box,.wfo-om-dialog,.wfo-photo-view,.wfo-attg-scrim";
    var root=document.documentElement,held=null,tick=0,v=window.visualViewport,ruler=null,last=0;
    function touch(){return !!(window.matchMedia&&window.matchMedia("(pointer: coarse)").matches);}
    function isOver(){return Array.prototype.some.call(document.querySelectorAll(OVER),function(e){return e.getClientRects().length>0;});}
    /* The first thing from e up to the page that can still scroll the way a finger goes (dx, dy; both 0: up or down at all). */
    function scroller(e,dx,dy){
        for(;e&&e!==document.body&&e!==root;e=e.parentElement){
            var s=getComputedStyle(e);
            if(Math.abs(dx)>Math.abs(dy)){
                if(/auto|scroll/.test(s.overflowX)&&e.scrollWidth>e.clientWidth+1)return e;
            }else if(/auto|scroll/.test(s.overflowY)&&e.scrollHeight>e.clientHeight+1
                &&(dy<=0||e.scrollTop>0)&&(dy>=0||e.scrollTop+e.clientHeight<e.scrollHeight-1))return e;
        }
        return null;
    }
    /* Anything around e that scrolls, either way. */
    function scrolls(e){return !!(scroller(e,0,-1)||scroller(e,0,1)||scroller(e,1,0));}
    var from=null;
    function down(e){from=e.touches.length===1?{x:e.touches[0].clientX,y:e.touches[0].clientY}:null;}
    function still(e){
        if(!from||e.touches.length>1||!e.cancelable||(v&&v.scale>1.01))return;   // two fingers, or a zoomed page: theirs to move
        var t=e.target.nodeType===1?e.target:e.target.parentElement,p=e.touches[0],dx=p.clientX-from.x,dy=p.clientY-from.y;
        if(!t||t.matches("input[type=range]"))return;
        // The dimmed part around a <dialog> counts as the dialog itself.
        var r=t.nodeName==="DIALOG"?t.getBoundingClientRect():null;
        if(!r||(from.x>=r.left&&from.x<=r.right&&from.y>=r.top&&from.y<=r.bottom)){
            // Stopping a finger's first move stops the whole swipe, so a move too small to have a direction is let through.
            if(Math.abs(dx)<5&&Math.abs(dy)<5?scrolls(t):scroller(t,dx,dy))return;
        }
        e.preventDefault();
    }
    /* The keyboard, judged by the height alone: once the iPhone slides the page, nothing is left "under" what is seen. */
    function fit(){
        // The ruler is as tall as what a window is placed against: with Safari's bar hidden that is more than the page says.
        var page=ruler?ruler.offsetHeight:0,up=held!==null&&!!v&&v.scale<=1.01&&Math.max(page,window.innerHeight)-v.height>120;
        root.classList.toggle("wfo-kb",up);
        if(!up){last=0;return;}
        var top=Math.max(0,Math.round(v.offsetTop)),h=Math.round(v.height);
        root.style.setProperty("--wfo-kb-t",top+"px");
        root.style.setProperty("--wfo-kb-h",h+"px");
        root.style.setProperty("--wfo-kb-b",Math.max(0,Math.round(page-top-h))+"px");
        if(h!==last){last=h;reveal();}
    }
    /* The field being written in is not left under the keyboard or the window's edge. */
    function reveal(){
        var f=document.activeElement,s=f&&f.closest&&f.closest(OVER)?scroller(f.parentElement,0,0):null;
        if(!s)return;
        var a=f.getBoundingClientRect(),b=s.getBoundingClientRect();
        if(a.bottom>b.bottom-12)s.scrollTop+=a.bottom-b.bottom+24;else if(a.top<b.top+12)s.scrollTop+=a.top-b.top-24;
    }
    function hold(){
        var b=document.body;
        held=window.pageYOffset;
        var top=b.getBoundingClientRect().top-(parseFloat(getComputedStyle(b).marginTop)||0);
        b.style.position="fixed";b.style.top=top+"px";b.style.left="0";b.style.right="0";
        ruler=document.createElement("div");ruler.setAttribute("aria-hidden","true");ruler.style.cssText="position:fixed;top:0;bottom:0;left:0;width:0;visibility:hidden;pointer-events:none";root.appendChild(ruler);
        document.addEventListener("touchstart",down,{passive:true});document.addEventListener("touchmove",still,{passive:false});
        if(v){v.addEventListener("resize",seen);v.addEventListener("scroll",seen);}
    }
    function release(){
        var b=document.body.style,y=held,smooth=root.style.scrollBehavior;
        held=null;
        fit();
        if(ruler){ruler.remove();ruler=null;}
        b.position=b.top=b.left=b.right="";
        root.style.scrollBehavior="auto";window.scrollTo(0,y);root.style.scrollBehavior=smooth;
        document.removeEventListener("touchstart",down,{passive:true});document.removeEventListener("touchmove",still,{passive:false});
        if(v){v.removeEventListener("resize",seen);v.removeEventListener("scroll",seen);}
    }
    function look(){
        tick=0;
        var over=isOver();
        if(over&&held===null)hold();else if(!over&&held!==null)release();
        if(held!==null)fit();
    }
    function seen(){if(!tick)tick=window.requestAnimationFrame(look);}
    /* For a page that is about to be replaced (skeleton.js): it shows from its top, also under an open menu. */
    window.wfoPage={held:function(){return held!==null;},toTop:function(){if(held!==null){held=0;document.body.style.top="0";}}};
    function start(){
        if(!touch()||!window.MutationObserver||!window.requestAnimationFrame||!document.querySelector(".wfo-app"))return;
        new MutationObserver(seen).observe(document.body,{subtree:true,childList:true,attributes:true,attributeFilter:["open","hidden","class"]});
        look();
    }
    if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",start);else start();
})();
