---
paths:
  - '**/*'
---

# General

## Propose each change slice first
Before starting a new change slice, share its goal, exact file scope, verification plan, and material risks with the Owner. Wait for approval when the slice is outside an Owner-authorized autonomous run. During an explicitly authorized autonomous run, proceed through related slices without requesting file-scope permission again. Complete each slice through verification and local commit; ask before a material change of objective or a destructive migration.

## Owner performs independent browser verification
The Owner independently checks application changes in their local browser and reports their sign-off. Agent-observed checks are separate and must not be presented as the Owner's browser pass. Never expose customer or individual-sale details in test prompts or change the Gemini-sharing flag just to test.

## Assistant commits slices; owner pushes
After each approved, verified code slice, the assistant stages and commits that slice locally and reports its hash and message. Only the Owner pushes or performs GitHub actions; the assistant must never push on the Owner’s behalf.

## Agent browser checks before application slice commits
For every approved application change or slice, run relevant automated tests and an agent-observed local browser check of the affected workflow before committing. For Assistant changes, use the normal app at `http://127.0.0.1:8000`, live Gemini and its configured real database with fictional, non-identifying prompts. Store checks may read already-authorized aggregate facts; never expose customer or individual-sale details, write test records, or change sharing flags. Report exactly what the live app showed separately from Owner sign-off. If browser access fails, do not claim verification or commit the application slice. For documentation/rule-only changes with no browser behavior, explain why no browser check applies.

## Use the built-in browser for verification
Use the built-in browser (the app's browser pane) by default. Allow background browser testing while the Owner works. Inspect rendered screenshots at desktop size and relevant narrower sizes, alongside automated tests. DOM checks alone are insufficient. Reserve Computer Use for workflows the built-in browser cannot handle, coordinating any focus takeover with the Owner.

## Use Conventional Commit messages
Use `type(scope): concise description` for every new local commit. Choose a fitting type such as `feat`, `fix`, `docs`, `refactor`, `test`, or `chore`, and a meaningful scope such as `assistant` or `dashboard`; use `feat` only for a feature.

## Leave final browser result visible for Owner review
After the last agent browser check for a slice, leave the final tested result open in the built-in browser without taking focus, with its local server still running. Do not refresh, navigate away, start a new chat, or clear that view after testing; the Owner reviews it later. Restore any temporary code/config test mode without disturbing the displayed page.

## Autonomous runs use standing Owner approval
When the Owner explicitly authorizes an autonomous run, that authorization covers related implementation slices within the stated objective. Share each slice's goal, files, verification, and material risks in a progress update, then proceed without requesting separate file-scope approval. Ask only before a material change of objective or a destructive migration; keep all test, visual browser, privacy, local-commit, and no-push gates.
