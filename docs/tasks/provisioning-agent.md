# The provisioning agent (phase 7.2)

The design is in the HQ repository: `docs/tasks/phase-7-provisioning.md` (workforce-one-subscription), section 4.
This repository holds the server side:

- `tools/agent/wfo-agent.php` and `tools/agent/src/`: the agent (PHP CLI, run every minute by cron as root).
- `tools/new_company.sh --progress-file`: one `step=<id>` line per step, the check outcomes, and `done=1` only at the end.
- `tools/lockdown/check_site.py`: reads each login field from the start of its own line (the company name now comes from HQ).
- `tests/e2e_agent.py`: the agent against a fake HQ over real HTTPS, with a fake site script, killed at each point of
  the recovery table; the site script must never run twice for one company.

The rule that everything else follows: the agent never runs `new_company.sh` again for a company once anything
may exist for it, because the script has no rollback. A stopped run is reported as `interrupted` with its last step,
and Ahmed cleans up with `tools/remove_failed_company.sh` (phase 7.4) before HQ queues the site again.
