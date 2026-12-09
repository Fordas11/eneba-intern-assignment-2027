# AI logs

There is no `01` file. Before and during the build I also used a separate Claude chat partly for drafting prompts; that chat is not included here. The logs here are the full Claude Code session where all the code was written, and the first prompt in `02` is where the build started.

The AI chat history for this project (a deliverable of the assignment). The whole build was done in one Claude Code session that was compacted twice, so the history is in two files:

| file | what it is |
|---|---|
| [02-claude-code-full-session.md](02-claude-code-full-session.md) | The complete session, converted from Claude Code's raw transcript (`~/.claude/projects/.../*.jsonl`): every prompt and reply in order with UTC timestamps. Each tool call is one line. Tool output and the model's hidden reasoning are not included. The two points where the context was compacted are marked, and the auto-generated compaction summaries are included as written. |
| [03-claude-code-after-compact.md](03-claude-code-after-compact.md) | The plain `/export` of the session, which only covers the later part of the session (from just before the first `/compact`, which is why it starts at the checkout push). Kept as Claude Code wrote it, so it is a subset of `02`. |

There is no `01` file: no earlier session exists for this project. The first prompt in `02` is the start of the work.

Before committing, both files were searched for secrets (connection strings, `APP_KEY`, tokens, passwords). Only placeholders and the local-only demo credentials (`demo@example.com` / `password`, database password `eneba`) appear.
