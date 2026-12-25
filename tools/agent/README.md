# Installing the Workforce One agent on the server

The agent is a small program that runs every minute on the CloudPanel server. It asks HQ for new company sites and
invitations, makes the site with `tools/new_company.sh`, checks it, and tells HQ the result. Nothing happens until
you finish these steps and turn provisioning on in HQ.

You copy each block into the server's terminal (SSH as root, or start with `sudo -i`). Lines starting with `#` are
notes; you can paste them too. Do the steps on a test (staging) server first.

## 1. On HQ: make the agent's key

1. In HQ: **Provisioning → Agents**, under "Add an agent". Name it after the server. Put the server's public IP in
   "Server IP" (optional but safer), and your company domain in "Base domain". Press **Create token**.
2. HQ shows a token that starts with `wfoa_` **once**. Keep the page open until step 4.

## 2. On the server: get the code

```bash
# PHP for the command line with curl, sudo, git, python3 and zip (CloudPanel servers usually have all of them).
apt-get update && apt-get install -y php8.3-cli php8.3-curl sudo git python3 zip

# The code, at a fixed release. AGENT_VERSION is the release tag I give you with the go-ahead, a name without dots
# (agent2, agent3, ...). Don't install the older release "Agents": agent2 fixes the bugs found on staging.
AGENT_VERSION=agent2
git clone --branch "$AGENT_VERSION" --depth 1 https://github.com/hummerint2020-maker/Saas-workforceone-app.git /opt/wfo-agent \
  && chown -R root:root /opt/wfo-agent \
  && chmod -R a+rX,go-w /opt/wfo-agent
# (a+rX: every company site user can read tools/agent/invite.php; go-w: only root can change the code.)

# The plugin zip that new sites get.
cd /opt/wfo-agent && zip -qr /root/workforce-one.zip workforce-one && chmod 600 /root/workforce-one.zip
```

## 3. The config file

```bash
install -m 600 -o root -g root /opt/wfo-agent/tools/agent/wfo-agent.conf.example /etc/wfo-agent.conf
nano /etc/wfo-agent.conf
```

Fill in `hq_url`, `agent_token` (the `wfoa_…` token from step 1), `base_domain` and `operator_email`.
`base_domain` must be exactly the "Base domain" you typed in HQ (and the `--base` you give the cleanup script). Save with
Ctrl+O, Enter, then Ctrl+X. Now you can close the HQ page with the token.

Check that the agent reaches HQ:

```bash
php /opt/wfo-agent/tools/agent/wfo-agent.php --check
```

It should print `OK` or "provisioning is off in HQ". Anything else tells you what to fix.

## 4. Run it every minute, and keep its log small

```bash
install -m 644 /opt/wfo-agent/tools/agent/cron.d/wfo-agent /etc/cron.d/wfo-agent
install -m 644 /opt/wfo-agent/tools/agent/logrotate/wfo-agent /etc/logrotate.d/wfo-agent
```

## 5. Turn it on in HQ and try one company

1. HQ: **Provisioning → Settings**: tick "Provisioning: On". Leave "Send it by itself after the site's first check"
   off for now.
2. Add a test company with "Create the site now" ticked (or press **Create site** on its page).
3. Within a minute or two the job moves to "running". A site takes up to 30 minutes, mostly the certificate.
4. Watch it on the server: `tail -f /var/log/wfo-agent.log` (Ctrl+C to stop watching).
5. When the job says "succeeded", open the site address. On the company page press **Send invite** and check that
   the company admin's welcome email arrives, "[company] Your Workforce One site is ready", with a link to choose a
   password that works once, for 24 hours (the site needs working email for this; see step 7).

## 6. When a site fails

The job goes to **Review** in HQ, with the step it stopped at. The agent never runs the site script twice for one
company, so a half-made site waits for you:

```bash
# Look first (changes nothing):
bash /opt/wfo-agent/tools/remove_failed_company.sh --slug acme --base workforceone.example
# Remove it (asks you to type the slug; the database is saved in /root/wfo-backups/removed/):
bash /opt/wfo-agent/tools/remove_failed_company.sh --slug acme --base workforceone.example --yes
```

Only when it prints **Cleaned**, press **Cleaned up — retry** in HQ. It refuses when the company looks live or
used, when the agent is still working on it, or when the database cannot be saved whole; it says why. If the site
failed only at the certificate or a check and you fixed it by hand, press **Mark site OK** instead (and never run
the cleanup on it).

## 7. Things to check once on the staging server

These depend on how CloudPanel behaves on your server, so look once and tell me if any differ:

- After the first site: `ls /etc/nginx/sites-enabled/` shows `<slug>.<domain>.conf`, and `ls /var/lib/mysql/`
  shows `wfo_<slug>`. The agent uses these to refuse making a site twice.
- After the first site, the job's log line says `result: ok`. If it says `checks_failed at uploads_check`, CloudPanel's
  WordPress vhost on your version lets PHP run from `wp-content/uploads`: new_company.sh prints the one line to add
  in **Sites → the site → Vhost**. Tell me, and I will add it for every new site.
- After a test removal: CloudPanel's Sites and Databases pages no longer show the test company, and
  `id wfo-<slug>` says "no such user".
- `clpctl db:export` and `clpctl db:delete` exist on your CloudPanel version (`clpctl list`), and the site's
  nginx file has a line `root /home/wfo-<slug>/htdocs/<slug>.<domain>;` (the cleanup checks it).
- Optional, staging first, with the provider's web console open in case the server stops answering: while a site
  is being made, its passwords pass through command lines for a few seconds, which other users on the server can
  see. Hiding other users' processes (`hidepid` on `/proc`) stops that, but it can disturb logins and CloudPanel on
  some systems, so do it only with someone who manages servers.
- Email from company sites: the invitation is a welcome email with WordPress's own "set your password" link. Company
  sites can't add plugins (the Company Admin can't, and the code is locked to root), so their email has to go through
  the server itself, connected once to an email sending service (SMTP). Ask me for those steps when you have the
  service's account. Until then, keep auto-invite off and give the password from the logins file in
  `/root/wfo-companies/<slug>.txt`, then press **Confirm admin access** in HQ.

## Updating the agent

```bash
# The release tag I give you with the go-ahead (agent3, agent4, ...).
AGENT_VERSION=agent3
cd /opt/wfo-agent && git fetch --depth 1 origin tag "$AGENT_VERSION" && git checkout -q "$AGENT_VERSION" \
  && chmod -R a+rX,go-w /opt/wfo-agent \
  && rm -f /root/workforce-one.zip && zip -qr /root/workforce-one.zip workforce-one && chmod 600 /root/workforce-one.zip \
  && echo "Updated to $AGENT_VERSION"
```

If it does not print "Updated", nothing new is in use; send me what it printed.

Running sites are updated with `tools/update_company.sh`, not by the agent.

## Stopping it

Untick "Provisioning: On" in HQ: the agent then does nothing. To remove it from the server:
`rm /etc/cron.d/wfo-agent`.
