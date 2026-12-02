# Claude Code — How to Use These Ecommerce Development Files

This folder contains the master requirements and one implementation brief per development phase.

## 1. Folder structure

```text
ecommerce_claude_code_docs/
├── README_CLAUDE_CODE.md
├── MASTER_REQUIREMENTS.md
├── PHASE_TEMPLATE.md
└── phases/
    ├── PHASE_01_FOUNDATION.md
    ├── PHASE_02_TENANT_RESOLUTION.md
    ├── ...
    └── PHASE_25_ENTERPRISE.md
```

## 2. Where to keep the files

Recommended: copy the entire folder into the root of your Ecommerce Application repository:

```text
your-ecommerce-project/
├── docs/
│   └── claude-spec/
│       ├── README_CLAUDE_CODE.md
│       ├── MASTER_REQUIREMENTS.md
│       ├── PHASE_TEMPLATE.md
│       └── phases/
│           └── ...
├── src/
├── frontend/
├── config/
└── ...
```

You may keep the original download folder elsewhere as a backup. Do not scatter the phase files across unrelated directories.

## 3. First prompt to Claude Code

Open the Ecommerce Application repository in Visual Studio and start Claude Code. Paste:

> Read `docs/claude-spec/README_CLAUDE_CODE.md`, `docs/claude-spec/MASTER_REQUIREMENTS.md`, and `docs/claude-spec/phases/PHASE_01_FOUNDATION.md` completely.
>
> Do not modify code yet. First inspect the existing repository, CakePHP and PHP versions, React setup, database configuration, authentication, current tenant-related code, tests and deployment assumptions.
>
> Compare the repository with the master requirements and Phase 01 brief. Produce an implementation plan, list existing components to reuse, identify missing dependencies, risks and any decisions requiring my approval. Do not start Phase 02 or implement future modules. Do not overwrite working code.

Review the plan before asking Claude Code to implement.

## 4. Prompt to implement a phase

After approving the plan, use:

> Implement Phase 01 using `MASTER_REQUIREMENTS.md` and `phases/PHASE_01_FOUNDATION.md` as the authoritative requirements.
>
> Follow the existing repository conventions. Implement only this phase. Create migrations, backend code, frontend code, validation, authorization, tests and documentation required by the phase. Do not use placeholder implementations or claim integrations work without testing them.
>
> Before changing files, summarize the implementation steps. Then implement in small, verifiable steps. Run relevant tests and builds, fix failures, update the phase tracker and provide a completion report. Do not begin Phase 02 without my approval.

Change the phase number and file name for subsequent phases.

## 5. Moving to the next phase

Only move on when:
1. The current phase acceptance criteria pass.
2. Migrations and tests have been run successfully.
3. You have reviewed the changed files and completion report.
4. Any deferred issues are understood.
5. You approve the next phase.

Then prompt:

> Phase 01 has been reviewed. Read the master requirements and `phases/PHASE_02_TENANT_RESOLUTION.md`. Inspect the actual implementation from Phase 01 and identify dependencies. Prepare the Phase 02 plan first. Do not start coding until I approve the plan.

Repeat this pattern for each phase.

## 6. Keep Claude Code aligned

At the beginning of a new Claude Code session, remind it:

> Continue this project using `docs/claude-spec/MASTER_REQUIREMENTS.md`, the current phase brief and `docs/claude-spec/IMPLEMENTATION/PHASE_TRACKER.md`. Inspect the repository state rather than relying on conversation history. Do not repeat completed work. Do not skip tests or start a later phase without approval.

Ask Claude Code to update the phase tracker and implementation documentation at the end of each phase.

## 7. Important working rules

- Commit or back up the repository before each major phase.
- Review database migrations before applying them to production.
- Use development/test databases, never production data for initial experiments.
- Keep secrets in environment configuration or an approved secrets manager.
- Never paste production passwords, payment secrets or private API keys into prompts or source code.
- Review generated SQL, migrations, authorization and tenant-isolation logic carefully.
- Test with at least two separate tenants before considering tenant isolation complete.
- Do not let Claude Code silently change the approved architecture.
- Keep master requirements stable. If a business requirement changes, update the master document and the affected phase brief deliberately.

## 8. What the phase files mean

The phase files are implementation briefs, not a claim that the feature already exists. Claude Code must inspect dependencies and implement the actual code. Later phases deliberately depend on earlier foundations.

The first phase is the starting point. Do not ask Claude Code to build the whole platform in one prompt.
