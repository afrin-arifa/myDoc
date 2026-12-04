# myDoc Documentation

Start here. Each file answers one question.

| File | Read it when you want to know… |
|---|---|
| [PRD.md](PRD.md) | **What** the product is, who uses it, requirements, scope and glossary |
| [ARCHITECTURE.md](ARCHITECTURE.md) | **How** it is built: stack, folders, request flow, design decisions, status machines |
| [DATABASE_SCHEMA.md](DATABASE_SCHEMA.md) | Every table, column, index and foreign key, with an ER diagram |
| [ROLES_AND_PERMISSIONS.md](ROLES_AND_PERMISSIONS.md) | Who can do what, and how access is enforced |
| [FEATURES.md](FEATURES.md) | The detailed business rules of each feature |
| [ROUTES.md](ROUTES.md) | Every URL, its name, controller action and middleware |
| [OPERATIONS.md](OPERATIONS.md) | Setup, `.env`, notifications, queue, scheduler, SMS, Google Calendar, deployment |
| [TESTING.md](TESTING.md) | How to run tests and where each area is tested |
| [TASKS.md](TASKS.md) | What is done, known limitations and the backlog |

For AI coding agents: also read [../CLAUDE.md](../CLAUDE.md) / [../AGENTS.md](../AGENTS.md).

**Suggested reading order for a newcomer:** PRD → ARCHITECTURE → ROLES_AND_PERMISSIONS → FEATURES (the area you
work on) → DATABASE_SCHEMA → TESTING.

**Keep docs current:** when you change behaviour, update the matching file in the same commit. If code and docs
disagree, the code and its tests are the truth — fix the doc.
