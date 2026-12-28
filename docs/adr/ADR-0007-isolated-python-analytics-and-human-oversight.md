# ADR-0007: Isolated Python Analytical Service and Human-Led Decision Support

- **Status:** Accepted
- **Date:** 2026-12-28

## Context
BORDERWATCH provides trend analysis, geographic clustering, duplicate/related incident detection, and explainable prioritisation indicators. Running heavy analytical workloads inside PHP request threads degrades transactional reliability, and opaque automated scoring creates legal and human-rights risks.

## Decision
1. Implement analytical processing as an **isolated Python service** (`analytics/`) invoked asynchronously on tenant-scoped data snapshots—never inside synchronous transactional API requests.
2. Require every analytical output to include structured explainability metadata: `data_sources`, `time_window`, `method_or_rule`, `reason`, `confidence_or_uncertainty`, and `known_limitations`.
3. Strictly enforce tenant isolation: analytical runs operate on a single tenant's data only; no cross-tenant model training or data pooling is permitted.
4. Prohibit automated enforcement, detention, arrest, or demographic/nationality/ethnicity threat profiling. All outputs are advisory for authorised human review.

## Consequences
- **Positive:** Transactional API stays fast and predictable; analytical outputs are auditable, explainable, and ethically bounded.
- **Negative / Mitigation:** Requires a clean internal API contract between Laravel queue workers and the Python service; documented and tested in Stage 8.
