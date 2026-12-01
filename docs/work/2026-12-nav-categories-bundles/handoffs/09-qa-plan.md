# Handoff 09 - qa - 2026-12-nav-categories-bundles (NCB-P1-09 step 1: test plan)
Status: done (plan only, nothing executed, no code changes, no commits)
Summary: Phase 1 test plan written at `docs/work/2026-12-nav-categories-bundles/TEST_PLAN-P1.md`. Covers isolated env (throwaway sqlite per app, ports 9101/8101/3101, token wiring INTERNAL_API_KEY = STORE_API_TOKEN, VITE_API_URL baked at build), the user's golden path G0-G11, an AC1-AC27 method/pass table, 16 risk-based tests (X1-X16), negative/security/resilience (N1-N14), frontend checks, regression list, out of scope.

Key findings at plan time:
- Frontend working tree is dirty (ListingPage, ListingView, tools.tsx uncommitted). qa will build from a clean worktree of the committed HEAD.
- Playwright/axe/Lighthouse are not installed; existing e2e specs are all `test.skip(true)`. Plan uses a scratch project, optional `-qa` branch.
- Frontend has no `typecheck` script; 9 tsc errors and ~8000 CRLF lint errors pre-exist, so AC25 can only be baseline-equal.
- ea-hub worktree vendor junction breaks autoload; plan uses a QA worktree with copied vendor.
- AC2 wording looks inconsistent with the lock rules for `currency_pairs` (see OQ-4).

OPEN QUESTIONS: see TEST_PLAN-P1.md section 12 (OQ-1 to OQ-6).
NEEDS: user approval of the plan before execution; dev-frontend to commit or discard the dirty files.
