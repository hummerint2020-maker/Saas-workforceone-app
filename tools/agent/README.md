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
# PHP for the command line with curl, git, python3 and zip (CloudPanel servers usually have all of them).
apt-get install -y php8.3-cli php8.3-curl git python3 zip

# The code, at a fixed version (replace v1.0.0 with the release you were given).
git clone --branch v1.0.0 --depth 1 https://github.com/hummerint2020-maker/Saas-workforceone-app.git /opt/wfo-agent
chown -R root:root /opt/wfo-agent
# Folders 755 and files 644: every company site user must be able to read tools/agent/invite.php.
find /opt/wfo-agent -type d -exec chmod 755 {} +
find /opt/wfo-agent -type f -exec chmod 644 {} +

# The plugin zip that new sites get.
cd /opt/wfo-agent && zip -qr /root/workforce-one.zip workforce-one && chmod 600 /root/workforce-one.zip
```

## 3. Hide other users' processes (once per server)

While a site is being made, its passwords pass through command lines for a few seconds. This setting stops the
company sites' users from seeing other users' commands.

```bash
grep -q 'hidepid' /etc/fstab || echo 'proc /proc proc defaults,hidepid=2 0 0' >> /etc/fstab
mount -o remount,hidepid=2 /proc
```

## 4. The config file

```bash
install -m 600 -o root -g root /opt/wfo-agent/tools/agent/wfo-agent.conf.example /etc/wfo-agent.conf
nano /etc/wfo-agent.conf
```

Fill in `hq_url`, `agent_token` (the `wfoa_…` token from step 1), `base_domain` and `operator_email`. Save with
Ctrl+O, Enter, then Ctrl+X. Now you can close the HQ page with the token.

Check that the agent reaches HQ:

```bash
php /opt/wfo-agent/tools/agent/wfo-agent.php --check
```

It should print `OK` or "provisioning is off in HQ". Anything else tells you what to fix.

## 5. Run it every minute, and keep its log small

```bash
install -m 644 /opt/wfo-agent/tools/agent/cron.d/wfo-agent /etc/cron.d/wfo-agent
install -m 644 /opt/wfo-agent/tools/agent/logrotate/wfo-agent /etc/logrotate.d/wfo-agent
```

## 6. Turn it on in HQ and try one company

1. HQ: **Provisioning → Settings**: tick "Provisioning: On". Leave "Send it by itself after the site's first check"
   off for now.
2. Add a test company with "Create the site now" ticked (or press **Create site** on its page).
3. Within a minute or two the job moves to "running". A site takes up to 30 minutes, mostly the certificate.
4. Watch it on the server: `tail -f /var/log/wfo-agent.log` (Ctrl+C to stop watching).
5. When the job says "succeeded", open the site address. On the company page press **Send invite** and check that
   the company admin's email arrives (the site needs working email for this; see step 8).

## 7. When a site fails

The job goes to **Review** in HQ, with the step it stopped at. The agent never runs the site script twice for one
company, so a half-made site waits for you:

```bash
# Look first (changes nothing):
bash /opt/wfo-agent/tools/remove_failed_company.sh --slug acme --base workforceone.example
# Remove it (asks you to type the slug; the database is saved in /root/wfo-backups/removed/):
bash /opt/wfo-agent/tools/remove_failed_company.sh --slug acme --base workforceone.example --yes
```

Only when it prints **Cleaned**, press **Cleaned up — retry** in HQ. If the site failed only at the certificate or
a check and you fixed it by hand, press **Mark site OK** instead.

## 8. Things to check once on the staging server

These depend on how CloudPanel behaves on your server, so look once and tell me if any differ:

- After the first site: `ls /etc/nginx/sites-enabled/` shows `<slug>.<domain>.conf`, and `ls /var/lib/mysql/`
  shows `wfo_<slug>`. The agent uses these to refuse making a site twice.
- After a test removal: CloudPanel's Sites and Databases pages no longer show the test company, and
  `id wfo-<slug>` says "no such user".
- `clpctl db:export` and `clpctl db:delete` exist on your CloudPanel version (`clpctl list`).
- Email from company sites: the invitation is WordPress's own "set your password" email. Until company sites can
  send email (an SMTP plugin or the server's mail), keep auto-invite off and give the password from the logins file
  in `/root/wfo-companies/<slug>.txt`, then press **Confirm admin access** in HQ.

## Updating the agent

```bash
cd /opt/wfo-agent && git fetch --depth 1 origin tag v1.0.1 && git checkout -q v1.0.1
find /opt/wfo-agent -type d -exec chmod 755 {} + ; find /opt/wfo-agent -type f -exec chmod 644 {} +
cd /opt/wfo-agent && rm -f /root/workforce-one.zip && zip -qr /root/workforce-one.zip workforce-one && chmod 600 /root/workforce-one.zip
```

Running sites are updated with `tools/update_company.sh`, not by the agent.

## Stopping it

Untick "Provisioning: On" in HQ: the agent then does nothing. To remove it from the server:
`rm /etc/cron.d/wfo-agent`.
