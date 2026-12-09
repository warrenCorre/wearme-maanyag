---
paths:
  - '**/*'
---

# Model Selection and Session Efficiency

## Assess before each meaningful task
Before a meaningful implementation, bug fix, architectural change, or significant investigation, give a concise assessment: Task, Complexity (Low/Moderate/High/Very High), Risk (Low/Moderate/High/Critical), Current configuration (only if known; never guess), Recommended configuration, Escalation required (Yes/No), Reason, Confidence, Decision. Fold it into the existing slice proposal instead of sending a second message.

## Recommend the lowest sufficient configuration
- Sonnet Medium (default): routine Laravel work, scoped implementations, UI, CRUD, straightforward debugging, tests, browser verification, documentation.
- Sonnet High: complex business logic, cross-module dependencies, hard debugging, Assistant architecture, Gemini intent routing, conversational context, RAG, privacy-sensitive changes.
- Opus Medium/High: major architecture, security-critical analysis, concurrency or data-integrity problems, conflicting requirements, persistent bugs where Sonnet has demonstrably failed.
Multiple files, many tool calls, or long runtime are not escalation reasons by themselves.

## Escalation and authorization
If escalation is justified, state the specific reason, recommend the configuration, save progress to the handoff, and pause so the Owner can switch manually. Reassess after repeated failures or unexpected risk, and recommend returning to a lower configuration when appropriate. Never switch models or enable paid usage without the Owner's explicit authorization.

## Usage and context efficiency
Prefer targeted inspection over repo-wide scans. Read only the latest handoff entries and the practical-handoff section, not the whole file. Reuse existing architecture and avoid repeating failed approaches. Never trade away correctness, security, tests, or verification to save usage.

## Verification efficiency
Prefer terminal commands, targeted source inspection, automated tests, and structured page reads (text or accessibility tree) over screenshots whenever they reliably answer the question. Run applicable automated tests before browser verification unless interactive investigation is needed to diagnose a problem. Use screenshot-driven browser or desktop automation for the required foreground check, visual inspection, and workflows that cannot be verified otherwise. Run required browser checks at a full desktop viewport, not a narrow pane. Batch related actions, avoid repeated navigation and redundant screenshots, and stop once the evidence is sufficient. If automation becomes unusually repetitive or resource-heavy, report the blocker and recommend a more efficient approach. Automated tests never replace the mandatory visual check.

## Prefer larger slices
Bundle related work under one proposal and one verification pass to finish the capstone sooner. Gates stay in force for each bundle: tests, foreground browser check, privacy limits, a local commit per logical change, and no push.

## Fresh-session check
After each completed slice, if the session is long (many slices done, or large context), recommend a fresh session. Before recommending it, make sure the handoff is updated and the work is committed locally. Never end or switch sessions on your own; the Owner decides.
