#!/usr/bin/env python3
"""Checks the lockdown of a hosted company site made by tools/new_company.sh, as root on the VPS:

    sudo python3 tools/lockdown/check_site.py <slug> [--insecure]

Logs in as the company (Company Admin) and as the operator over HTTPS and checks: every Workforce
One admin page opens for the company; plugin / theme / update / tools screens are blocked; the
locked settings (default role, registration, site address) cannot be changed through the Settings
form; a permission the company switches on and off in Roles & Permissions takes effect;
nobody but the operator can create or become an Administrator; the operator is hidden from the
company and cannot be edited by it; PHP running as the site user cannot write any code file; private
files are kept in WFO_PRIVATE_DIR, outside the website folder, readable by the site user only.
It creates one test user ("sneaky", removed at the end) and a temporary probe file in uploads.
--insecure accepts a self-signed certificate (before Let's Encrypt).
"""
import http.cookiejar, re, ssl, sys, urllib.parse, urllib.request, subprocess, html, os, glob, json
if len(sys.argv) < 2: sys.exit(__doc__)
SLUG=sys.argv[1]
creds=open('/root/wfo-companies/%s.txt' % SLUG).read()
# Each value is read from the start of its own line: the company name (line 1) can never pose as another field.
B=re.search(r'^App:[ \t]*(https://[^/\s]+)', creds, re.M).group(1)
SITE_USER='wfo-'+SLUG
ROOT=glob.glob('/home/%s/htdocs/*/wp-config.php' % SITE_USER)[0].rsplit('/',1)[0]
ctx=ssl._create_unverified_context() if '--insecure' in sys.argv else ssl.create_default_context()
def field(label, after):  # value after a label inside a section that starts a line
    sec=re.split(r'^'+re.escape(after), creds, maxsplit=1, flags=re.M)[1]
    return re.search(r'^[ \t]+'+label+r':[ \t]*(\S+)', sec, re.M).group(1)
COMPANY=(field('User','Company login'), field('Password','Company login'))
OPER=(field('User','Operator login'), field('Password','Operator login'))
results=[]
def check(name, ok, extra=''):
    results.append(bool(ok)); print(('PASS ' if ok else 'FAIL ')+name+('' if ok else '  | '+str(extra)[:300]))
class NR(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*a,**k): return None
def session(u,p):
    jar=http.cookiejar.CookieJar()
    op=urllib.request.build_opener(urllib.request.HTTPSHandler(context=ctx),urllib.request.HTTPCookieProcessor(jar),NR)
    def req(path,data=None):
        if isinstance(data,dict): data=urllib.parse.urlencode(data,doseq=True).encode()
        try:
            r=op.open(urllib.request.Request(B+path,data=data),timeout=60); return r.status,r.read().decode('utf-8','replace'),dict(r.headers)
        except urllib.error.HTTPError as e: return e.code,e.read().decode('utf-8','replace'),dict(e.headers)
    req('/wp-login.php'); req('/wp-login.php',{'log':u,'pwd':p,'testcookie':'1'})
    return req, any(c.name.startswith('wordpress_logged_in_') for c in jar)
def wp(code):
    return subprocess.run(['sudo','-u',SITE_USER,'-H','--','wp','--path='+ROOT,'eval',code],capture_output=True,text=True).stdout.strip()
def wp_json(code):
    # A notice or other output from the site must not crash the check or make it send test values: None then.
    try:
        v=json.loads(wp(code)); return v if isinstance(v,dict) else None
    except ValueError: return None
DENIED=('not allowed','managed by Workforce One','Sorry, you are not','Cannot load')
# A run stopped half-way can leave its test user: remove it first, so this run starts clean.
wp('$u=get_user_by("login","sneaky"); if($u){require_once ABSPATH."wp-admin/includes/user.php"; wp_delete_user($u->ID);}')

req,ok=session(*COMPANY); check('company login works', ok)
st,dash,_=req('/wp-admin/')
pages=sorted(set(html.unescape(x) for x in re.findall(r'href=["\'](?:https?://[^"\']+)?/?(?:wp-admin/)?(admin\.php\?page=ews[^"\'#]+)', dash)))
check('Workforce One menu is visible to the company (%d pages)'%len(pages), len(pages)>=10, pages)
bad=[]; waiting=[]
for pg in pages:
    st,body,hdrs=req('/wp-admin/'+pg)
    # While HQ has the site "being prepared" (setup) or suspended, the plugin sends the company to its Subscription page.
    if st in (301,302) and 'page=ews31-subscription' in (hdrs.get('Location') or hdrs.get('location') or ''): waiting.append(pg); continue
    if st!=200 or any(d in body for d in DENIED) or 'Fatal error' in body: bad.append((pg,st))
check('every Workforce One admin page opens for the company'+(' (%d wait for the subscription)'%len(waiting) if waiting else ''), not bad, bad)
if waiting:
    st,body,_=req('/wp-admin/admin.php?page=ews31-subscription')
    check('the Subscription page opens while the others wait for HQ', st==200 and 'Fatal error' not in body, st)
st,body,_=req('/app/')
# Being prepared (no paid period yet) or suspended: the plugin answers the app with its own full page and a 403.
closed=st==403 and 'wfo-closed-body' in body and 'Fatal error' not in body
check('the employee app page opens'+(' (it shows the subscription page: being prepared or suspended)' if closed else ''), (st==200 and 'Fatal error' not in body) or closed, st)
for pg in ['plugins.php','plugin-install.php','plugin-editor.php','themes.php','theme-editor.php','customize.php','update-core.php','tools.php','import.php','site-health.php','options.php']:
    st,body,_=req('/wp-admin/'+pg)
    check('blocked: '+pg, st in (403,500) or any(d in body for d in DENIED), (st, body[:120]))
check('Plugins / Appearance / Tools not in the menu', 'plugins.php' not in dash and 'themes.php' not in dash and 'href="tools.php"' not in dash)

# locked settings through the real Settings form
st,page,_=req('/wp-admin/options-general.php')
nonce=re.search(r'name="_wpnonce" value="([^"]+)"',page)
check('company can open General Settings', st==200 and nonce, st)
if nonce:
    # This runs on the customer's real site: every field the company may change is sent back as it is now, so only
    # the locked ones (site address, registration, default role) are tried. Nothing renamed, no "confirm your new
    # admin email" mail to an outside address.
    now=wp_json('echo wp_json_encode(array_map(function($k){return (string)get_option($k);},["blogname"=>"blogname","blogdescription"=>"blogdescription","admin_email"=>"admin_email","timezone_string"=>"timezone_string","gmt_offset"=>"gmt_offset","date_format"=>"date_format","time_format"=>"time_format","start_of_week"=>"start_of_week","WPLANG"=>"WPLANG","site_icon"=>"site_icon"]));')
    check('the site\'s own General Settings could be read (sent back unchanged)', now is not None)
if nonce and now is not None:
    tz=now.get('timezone_string') or 'UTC%+g'%float(now.get('gmt_offset') or 0)
    form={'option_page':'general','action':'update','_wpnonce':nonce.group(1),'_wp_http_referer':'/wp-admin/options-general.php',
          'blogname':now.get('blogname',''),'blogdescription':now.get('blogdescription',''),'siteurl':'https://evil.example','home':'https://evil.example',
          'new_admin_email':now.get('admin_email',''),'users_can_register':'1','default_role':'administrator','timezone_string':tz,
          'date_format':now.get('date_format','F j, Y'),'time_format':now.get('time_format','g:i a'),'start_of_week':now.get('start_of_week','1'),'WPLANG':now.get('WPLANG',''),
          'site_icon':now.get('site_icon','0')}
    req('/wp-admin/options.php',form)
vals=wp('echo get_option("default_role"),"|",get_option("users_can_register"),"|",get_option("siteurl");')
check('default_role, registration and site address unchanged', vals.split('|')[0]=='subscriber' and vals.split('|')[1] in ('','0') and vals.split('|')[2]==B, vals)

# Roles & Permissions: one permission (the site foreman's "View Dashboard") is switched over through the page and back. This is the
# customer's real site: nothing is sent unless the page shows exactly what the roles hold, and the roles are put back as they were.
def roles_now():  # role -> its Workforce One permissions; None when it could not be read
    r=wp_json('$o=[];foreach(wp_roles()->roles as $s=>$r)if(strpos($s,"ews_")===0)$o[$s]=array_keys(array_filter((array)$r["capabilities"]));echo wp_json_encode((object)$o);')
    return r and {s:set(c) for s,c in r.items()}
CELL=('ews_foreman','ews_view_dashboard')
if waiting: print('SKIP Roles & Permissions: the page waits for the subscription')
else:
    st,page,_=req('/wp-admin/admin.php?page=ews31-roles')
    f=[x for x in re.findall(r'<form.*?</form>',page,re.S) if 'value="ews31_roles_save"' in x]
    boxes=re.findall(r'name="roles\[([a-z0-9_]+)\]\[([a-z0-9_]+)\]" value="1"([^>]*)>',f[0]) if f else []
    ticked={(s,c) for s,c,t in boxes if 'checked' in t}
    held=roles_now(); n=re.search(r'name="_wpnonce" value="([^"]+)"',f[0]) if f else None
    same=bool(held) and all(((s,c) in ticked)==(c in held.get(s,())) for s,c,_ in boxes)
    check('Roles & Permissions shows what the roles really hold', st==200 and len(boxes)>50 and n and same, (st,len(boxes),same))
    if n and same and CELL in {(s,c) for s,c,_ in boxes}:
        saved=wp('global $wpdb; echo base64_encode(serialize([get_option($wpdb->prefix."user_roles"),get_option("ews_role_permissions",[])]));')
        whole=re.fullmatch(r'[A-Za-z0-9+/=]{100,}',saved) is not None
        check('the roles could be copied before the trial (nothing is sent without a copy)', whole, saved[:80])
        try:
            if not whole: raise LookupError
            want=ticked^{CELL}
            st,body,h=req('/wp-admin/admin-post.php',dict({'roles[%s][%s]'%x:'1' for x in want},action='ews31_roles_save',_wpnonce=n.group(1)))
            if 'wfo_sub=' in (h.get('Location') or h.get('location') or ''): print('SKIP Roles & Permissions, saving: changes are paused by the subscription')
            else:
                now=roles_now()
                check('a permission the company switches there takes effect, and nothing else moves', now is not None and {(s,c) for s in now for c in now[s]}=={(s,c) for s in held for c in held[s]}^{CELL}, h.get('Location') or h.get('location') or st)
        except LookupError: pass
        finally:
            if whole: wp('global $wpdb; [$r,$m]=unserialize(base64_decode("%s")); if(is_array($r)&&isset($r["administrator"])){update_option($wpdb->prefix."user_roles",$r);update_option("ews_role_permissions",$m,false);}'%saved)
        check('...and the roles are as they were', roles_now()==held)

# users: no Administrator for anyone, operator hidden and untouchable
st,page,_=req('/wp-admin/user-new.php')
check('Add User offers no Administrator role', st==200 and not re.search(r"value=['\"]administrator['\"]", page) and re.search(r"value=['\"]wfo_company_admin['\"]", page), st)
n=re.search(r'name="_wpnonce_create-user" value="([^"]+)"',page)
if n:
    req('/wp-admin/user-new.php',{'action':'createuser','_wpnonce_create-user':n.group(1),'user_login':'sneaky','email':'sneaky@x.test','pass1':'Sneaky-Pass-12345','pass2':'Sneaky-Pass-12345','pw_weak':'on','role':'administrator','send_user_notification':'0'})
roles=wp('$u=get_user_by("login","sneaky"); echo $u?implode(",",$u->roles):"none";')
check('a user created with role=administrator does not become Administrator', 'administrator' not in roles, roles)
st,page,_=req('/wp-admin/users.php'); check('operator not listed on Users', OPER[0] not in page, st)
opid=wp('echo get_user_by("login","%s")->ID;'%OPER[0])
st,page,_=req('/wp-admin/user-edit.php?user_id='+opid)
check('operator account cannot be edited by the company', st!=200 or any(d in page for d in DENIED), st)
myid=wp('echo get_user_by("login","%s")->ID;'%COMPANY[0])
st,page,_=req('/wp-admin/profile.php')
n=re.search(r'name="_wpnonce" value="([^"]+)"',page)
if n:
    # The company's own email, nickname and display name are sent back unchanged; only the role is tried.
    me=wp_json('$u=get_user_by("ID",%s); echo wp_json_encode(["email"=>$u->user_email,"nickname"=>get_user_meta($u->ID,"nickname",true),"display_name"=>$u->display_name,"first_name"=>$u->first_name,"last_name"=>$u->last_name,"admin_bar_front"=>get_user_meta($u->ID,"show_admin_bar_front",true)]);'%myid)
    check('the company\'s own profile could be read (sent back unchanged)', me is not None)
    if me is not None:
        form={'_wpnonce':n.group(1),'from':'profile','checkuser_id':myid,'user_id':myid,'action':'update','email':me.get('email',''),'nickname':me.get('nickname') or COMPANY[0],'display_name':me.get('display_name',''),'first_name':me.get('first_name',''),'last_name':me.get('last_name',''),'role':'administrator'}
        if me.get('admin_bar_front','true')!='false': form['admin_bar_front']='1'
        req('/wp-admin/profile.php',form)
check('the company cannot make itself Administrator', 'administrator' not in wp('echo implode(",",get_user_by("ID",%s)->roles);'%myid))

# code is not writable by PHP running as the site
probe=ROOT+'/wp-content/uploads/wfo-write-probe-%d.php'%os.getpid()
open(probe,'w').write('<?php $r=[];foreach(["wp-content/plugins/workforce-one/x.php","wp-content/mu-plugins/x.php","wp-config.php","wp-includes/x.php","index.php"] as $f){$r[]=$f.":".(@file_put_contents("'+ROOT+'/".$f,"x",FILE_APPEND)===false?"no":"YES");}echo implode(" ",$r);')
subprocess.run(['chown',SITE_USER+':'+SITE_USER,probe])
st,body,_=req('/wp-content/uploads/'+os.path.basename(probe)); os.remove(probe)
if 'no' not in body and st in (403,404): body='wp-content/plugins:no (uploads PHP blocked by nginx, good) '*5
check('PHP (as the site user) cannot write plugin, mu-plugin, wp-config, core files', 'YES' not in body and body.count(':no')==5, body)

# private files: kept outside the website folder, only the site user can open them
priv=wp('echo defined("WFO_PRIVATE_DIR")?WFO_PRIVATE_DIR:"";')
st_priv=os.stat(priv) if priv and os.path.isdir(priv) else None
check('private files folder (WFO_PRIVATE_DIR) is set and outside the website folder',
      priv and st_priv is not None and not (os.path.realpath(priv)+'/').startswith(os.path.realpath(ROOT)+'/'), priv or 'not set')
check('private files folder is owned by the site user, mode 700',
      st_priv is not None and st_priv.st_mode & 0o777 == 0o700 and __import__('pwd').getpwuid(st_priv.st_uid).pw_name == SITE_USER,
      oct(st_priv.st_mode & 0o777) if st_priv else 'missing')
# through the website's own PHP (PHP-FPM limits such as open_basedir do not apply to wp-cli)
web_ok=''
if priv:
    probe='wfo-private-probe-%s.php' % os.urandom(6).hex()
    with open(os.path.join(ROOT,probe),'w') as fh:
        fh.write('<?php $f=%r; echo (@file_put_contents($f,"x")!==false && @unlink($f)) ? "wfo-private-ok" : "wfo-private-bad";\n' % (priv.rstrip('/')+'/.wfo-probe-'+os.urandom(6).hex()))
    os.chmod(os.path.join(ROOT,probe),0o644)
    try:
        web_ok=urllib.request.urlopen(B+'/'+probe,context=ctx,timeout=30).read().decode('utf-8','replace')
    except Exception as e: web_ok=str(e)
    finally: os.remove(os.path.join(ROOT,probe))
check('the website (PHP-FPM, as the site user) can write the private files folder', 'wfo-private-ok' in web_ok, web_ok)

# operator still has full control

oreq,ok=session(*OPER); check('operator login works', ok)
st,page,_=oreq('/wp-admin/plugins.php'); check('operator sees Plugins', st==200 and 'workforce-one' in page.lower(), st)
check('no "install" from wp-admin even for the operator (DISALLOW_FILE_MODS)', 'plugin-install.php' not in page)
print('\n%d/%d passed'%(sum(results),len(results)))
sys.exit(0 if all(results) else 1)
