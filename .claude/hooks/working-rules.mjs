// Keeps an AI session inside the Owner's working rules (AGENTS.md, .ai/rules/general.md).
// UserPromptSubmit: repeats the short checklist. PreToolUse: blocks pushes, and commits without a handoff entry.
import { execFileSync } from 'node:child_process';
import { readFileSync, statSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const project = resolve(dirname(fileURLToPath(import.meta.url)), '..', '..');
const handoff = join(project, '..', 'WearMe_Maanyag_Whole_Directory_Understanding.md');
const input = JSON.parse(readFileSync(0, 'utf8') || '{}');

const CHECKLIST = `Owner's working rules for this project:
1. Before a new change slice: share its goal, exact files, checks and risks, then wait for the Owner's yes (unless an autonomous run was authorized).
2. Before a commit: run the tests, check the affected page in the built-in browser at desktop and phone size, and add the handoff entry.
3. After the last check: leave the tested page open and working for the Owner.
4. One local Conventional Commit per slice. Never push.
5. After the slice: short explanation, what was verified, what remains, commit hash.`;

const deny = (reason) => console.log(JSON.stringify({
    hookSpecificOutput: { hookEventName: 'PreToolUse', permissionDecision: 'deny', permissionDecisionReason: reason },
}));

const runsGit = (command, action) => new RegExp(
    String.raw`(?:^|[\s;&|(])git(?:\.exe)?(?:\s+(?:-[Cc]\s+(?:"[^"]*"|'[^']*'|\S+)|--?[\w-]+(?:=\S+)?))*\s+${action}(?=$|[\s;&|)])`, 'm',
).test(command);

if (input.hook_event_name === 'UserPromptSubmit') {
    console.log(JSON.stringify({ hookSpecificOutput: { hookEventName: 'UserPromptSubmit', additionalContext: CHECKLIST } }));
} else if (input.hook_event_name === 'PreToolUse') {
    const command = String(input.tool_input?.command ?? '');

    if (runsGit(command, 'push')) {
        deny('Only the Owner pushes. Tell them the commits are ready to push.');
    } else if (runsGit(command, 'commit')) {
        const lastCommit = Number(execFileSync('git', ['log', '-1', '--format=%ct'], { cwd: project, encoding: 'utf8' })) * 1000;

        if (statSync(handoff).mtimeMs <= lastCommit) {
            deny('The handoff has no entry since the last commit. Add one to ../WearMe_Maanyag_Whole_Directory_Understanding.md in its own command, then commit.');
        }
    }
}
