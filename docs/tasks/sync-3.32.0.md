# The main version's updates in the SaaS version (3.32.0)

Owner, 2026-12-25: bring the updates made to the main version (WFplugin) into the SaaS version. One way: nothing changes in WFplugin.

## What comes in

WFplugin `main` at 3.31.218 (368f8c3f): 22 releases, merged with their history (3.31.218 was merged there while this was being tested, so it came in a second merge). The two repositories share the commit 4012f343.
Both then used 3.31.197 to 3.31.202 for different releases, so this one is 3.32.0, above both. In CHANGELOG.md and readme.txt this repository's
own ones are marked "(SaaS)". Later releases here are 3.32.x.

Left out: WFplugin PR #108 (3.31.219, the full month badge), not merged there.

## Conflicts (17 files) and what was kept

| Where | Kept |
|---|---|
| version, readme, CHANGELOG, trait list, feature list, golden `expected.json`, CI step names, translations | both sides; the catalogue rebuilt |
| `Support/Lifecycle.php` | both sides' jobs |
| AI on reports: understanding the question (`ReportQueries`, `PickRepair`, `ModelLadder`, the chat sheet, card and buttons) | WFplugin's, with this repository's "general attendance" example and its reading of the current month |
| AI on reports: the answer (`ReportFacts`, answer plus points, the number check per point, 4,096 tokens, the date rule) | this repository's, extended to WFplugin's new measures and its "who is first" headline |
| Gemini's temperature | 0 for the first call (choosing the report), where WFplugin measured it; Google's own for the words on Gemini 3 and later |
| A question with no measure in the pick | WFplugin's: asked once more, never guessed |
| A button after an answer | no AI call (WFplugin's), so the plugin's own sentences under it, with no "withheld" notice |

## The subscription modes

`Policy` denies by default, so every new action starts paused in limited mode. Decided for the new ones:

| | Limited | Suspended |
|---|---|---|
| open an announcement's file, confirm reading | yes | no |
| download who has read it | yes | yes (an export) |
| write, edit, send, pause, withdraw, remind | no | no |
| the job that finishes one already being sent | runs | no |
| the job for planned ones, new employees and reminders | no | no |

`tests/fixtures/limited-paused-actions.txt` lists every registered action that limited mode pauses; the unit test fails when an action is
added and not decided on. The compact attendance page, the hidden row of days, "waiting first" and "overdue first" are the company's own
choices (`FeatureLocks::LOCAL_ONLY`), never locked by a plan.

Announcements read the switch from the loaded options, so they also ask for the plan's lock (as WhatsApp does): a plan can turn them off.
Drafts untouched for a week are deleted by the nightly cleanup; not while the subscription pauses writing, nor in the week after.

## Found in the review and fixed

A read-only review compared the merge with both parents. Fixed, each with a test where a unit or e2e test can hold it:

1. A commitment ranking said "shared by 5" (the rows shown) when 12 had the same rate, and named others than its card. Both now name the same first ones.
2. The plan's lock did not reach Announcements (above).
3. "Is Ali not committed?" at 100%: the sentence said there was nothing about Ali. One person is no longer treated as a ranking.
4. "Nobody below 100%" was said for a department question with no departments.
5. Drafts deleted while the subscription paused writing (above).

New companies get the plugin from the agent's release tag, so they stay on 3.31.202 until a release is tagged after this merge.

## The database

This repository's own releases made no table change, so `ews_schema_target()` goes from 3.31.169 to WFplugin's 3.31.216 by WFplugin's own
steps, on a new site and on an upgrade. The announcement tables are made when the feature is first turned on; the files go in the private
folder (`WFO_PRIVATE_DIR` when set).

## Changes a site sees without turning anything on

- Achievements, where they are on: from 1 January 2027 a new yearly season, and leave or a holiday no longer ends a streak while a late
  sign-in does (the owner's decision in WFplugin 3.31.204).
- Fixes: windows on an iPhone, downloaded files on an iPhone, the attendance page, buttons that show the press, faster System health.

## Open for the owner

1. Is Announcements part of every plan, or only of the larger ones? HQ's plan screen does not list it yet, so today every company may turn it on.
2. Two repositories with the same plugin drift again with each release. New features in one of them only, or this same merge after each release.

# 3.32.1: the main version's 3.31.219 and 3.31.220

Owner, 2026-12-26: carry on with the updates. WFplugin `main` at 9a9e902f, the two releases that were open when 3.32.0 was made. Nothing newer
was open there. Merged the same way, with their history; the subscription work kept.

| | Limited | Suspended | A plan can turn it off |
|---|---|---|---|
| Full month badge: the job that gives it | runs, as a Sign Out gives the other badges | no | with Achievements |
| Office days report: open it, download its Excel file | yes | the page no, the file yes (an export) | yes (`office_days`) |
| Office days report: turn it on, give the permission | no | no | |

- `office_days_on()` reads the loaded options, so it asks for the plan's lock itself, as Announcements does.
- "No plan" had two Arabic meanings, one from each side: no package on the Subscription page, no schedule in the report. The Subscription page's
  text now has a context, so each keeps its own.
- No table change. Conflicts: version, readme, CHANGELOG, trait list, job list, golden `expected.json` (this release's own list), translations.
