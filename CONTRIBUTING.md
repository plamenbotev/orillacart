# Contributing to OrillaCart

Start with [AGENTS.md](AGENTS.md) for setup, checks and code rules. The
[architecture](docs/architecture.md) shows where each part belongs. These rules apply whether you work by
hand or with a coding assistant.

## Pick a task

Search issues, open pull requests and [PLAN.md](PLAN.md) for the same work. If someone has started, coordinate
there. Otherwise choose a form under **Issues → New issue**.

| Form | What helps the next person start |
| --- | --- |
| Bug report | Steps to reproduce, what happened, what you expected and the versions involved |
| Feature request | Who needs it, a concrete example and what should stay the same |
| Technical task | Evidence, affected files, a proposed approach and checks with expected results |
| Design decision | One question, options, trade-offs and who can settle it |

Issues and pull requests are public. Use made-up customer and order data. Leave out credentials, private
reports and licensed plugin packages. If you suspect a security problem, use
[GitHub's private report form](https://github.com/plamenbotev/orillacart/security/advisories/new).

An issue holds the discussion and acceptance checks. The plan keeps a short record of the work, its priority
and its commit. If you know the PLAN number, mention it. You can report an issue without one.
For work marked 📝, wait for the owner's decision before implementing it. Record the decision in the
relevant [design](docs/designs/) and link it from the discussion.

## Make the change

1. Say which part you will take and note dependencies. Start a focused branch from current `master`,
   in your fork if needed. Keep unrelated work separate.
2. Reuse the PLAN row for the work. For a new item, check the latest plan and open PRs for numbers already
   taken. The issue number and the PLAN number are independent.
3. For a fix, reproduce the problem and add a test that fails first. Fix the rule where it is owned and
   check its other callers. Keep the affected documentation with the change.
4. End the commit subject with the PLAN reference, for example `Keep the invoice line price (PLAN 1403)`.
   In the same commit, move the finished row to the end of [docs/plan-done.md](docs/plan-done.md), marked ✅. Leave
   outstanding work in the plan.

Using Codex or Claude Code? Give it the issue, the PLAN row, the agreed scope and the checks below.
Ask it to read the current branch and repository rules first. Review the diff and the actual test output
before publishing. An open design question still needs a decision.

## Verify and submit

Run `bin/check` after the last edit. For database, WordPress hook, container, storefront or admin changes,
also start the disposable site with `npx wp-env start` and run `bin/check site`. See
[the checks and setup](AGENTS.md#before-you-call-a-change-done) for prerequisites and additional checks.

Open a pull request against `master`. Explain the result, link the PLAN item and show how to verify it.
Distinguish local results from CI and name any skipped checks. Use `Closes #N` in the description when
merging the PR completes issue N. For partial work, use `Refs #N` and say what remains.
