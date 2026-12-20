# NuzulEdu — Instructions for coding agents

Read `docs/PRD.md` before making changes. It is the product baseline. Follow existing repository conventions and inspect existing files first.

- Required stack: React TypeScript frontend, Laravel core API, Go internal analytics/report service, PostgreSQL, Docker. Keep the application single-subject, with admin/teacher and student roles only. No exams, quizzes, question bank, discussion forum, chat or payments.
- Use the purple/white design tokens in the PRD. Implement accessible, responsive UI with real API integrations and clear loading, empty, error and success states. Never expose mock data as production data.
- Laravel owns domain rules, authorization, migrations and writes to domain tables. Go is internal and uses least privilege. Browser talks to Laravel only. Keep API contracts in `docs/openapi.yaml` synchronized with code.
- Enforce authorization on the server, including files and object ownership. Never commit secrets. Preserve existing user changes, data and history. Never run destructive commands or deploy production without explicit authorization.
- Start with an implementation plan in `docs/implementation-plan.md`; work milestone by milestone. Complete one vertical slice with tests before expanding scope. Keep changes focused and avoid speculative abstractions.
- Use lockfiles and pinned compatible runtime versions. Run relevant lint, typecheck, unit, integration and E2E tests. Use a separate test database. Do not claim tests passed unless actually executed.
- Update docs and implementation status after each milestone. Summarize changed files, commands/results, remaining gaps, assumptions and risks. Escalate security-sensitive, irreversible or scope-changing decisions; document reversible defaults.
