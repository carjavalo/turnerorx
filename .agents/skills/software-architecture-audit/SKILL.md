---
name: software-architecture-audit
description: Audits existing software repositories through evidence-based reverse engineering, architecture mapping, frontend/backend review, and comparative diagnosis. Use when inspecting existing applications before planning consolidation or modernization.
---

# Software Architecture Audit

## Mission
Inspect existing software as implemented. Produce a verifiable technical diagnosis that explains its actual structure, behavior, dependencies, strengths, weaknesses, and constraints. This skill is for discovery and documentation, not redesign or implementation.

## Mandatory operating rules
1. Treat source repositories as read-only unless the user explicitly authorizes changes.
2. Do not infer behavior from filenames, folder names, comments, README files, or framework conventions alone. Trace implementation.
3. Separate:
   - **Verified fact:** directly supported by source/configuration/runtime evidence.
   - **Inference:** reasoned interpretation with cited supporting evidence.
   - **Unknown:** not established from available evidence.
4. Every material finding must identify repository, file path, symbol/function/component, and line range when available.
5. Never expose secrets, tokens, passwords, private keys, personal data, or production credentials. Report their presence by location and type only, with values redacted.
6. Do not run destructive commands, migrations, production writes, deployments, or tests that mutate external systems.
7. Do not install dependencies, upgrade packages, reformat files, generate code in source repositories, or change configuration without authorization.
8. Do not assume the two applications have equivalent requirements or behavior.
9. Do not propose or implement a unified architecture during the discovery and diagnosis phases.
10. Record limitations: inaccessible files, generated code, missing environment variables, unavailable services, or unverified runtime behavior.

## Workflow

### Phase 0 — Workspace and repository reconnaissance
- Confirm the workspace root and locate the UBA and Fisiatría repositories.
- Identify whether `turnerorx` is the intended target workspace/project directory.
- Record repository boundaries and avoid mixing source repositories with generated audit artifacts or the future target codebase.
- Inventory languages, frameworks, package managers, build tools, entry points, manifests, configuration files, tests, CI/CD, infrastructure, and documentation.
- Estimate project size and identify generated/vendor/build directories to exclude from routine inspection.
- Do not begin deep conclusions in this phase.

### Phase 1 — Independent system characterization
For each repository separately:
- Document directory structure and application entry points.
- Identify frontend/backend boundaries, runtime processes, services, and deployment units.
- Identify data stores, schemas/models, migrations, external services, and integrations.
- Identify configuration and environment-variable names without exposing values.
- Distinguish active implementation from unused, legacy, generated, or dead code where evidence permits.

### Phase 2 — Backend investigation
Inspect actual:
- Routes/endpoints and HTTP methods.
- Controllers/handlers, services/use cases, domain logic, repositories/data-access, models/entities, DTOs/schemas, middleware, jobs, events, and integrations.
- Validation, authentication, authorization, session/token handling, error handling, logging, and transaction boundaries.
- Persistence model, relationships, queries, migrations, and data ownership.
- Dependency direction, cohesion, coupling, duplicated logic, and side effects.

Trace representative business flows end-to-end. Do not merely list folders.

### Phase 3 — Frontend investigation
Inspect actual:
- Routes/pages/screens, component hierarchy, layouts, state management, hooks, stores, contexts, and forms.
- API clients, request/response handling, data contracts, caching, error/loading states, and authentication flow.
- Separation of UI, presentation logic, application logic, and domain rules.
- Component reuse, styling system, accessibility evidence, and duplicated behavior.
- Runtime/build configuration and environment-specific behavior.

Trace representative user actions from UI event through API request and response back to rendered state.

### Phase 4 — Integration and functional flow mapping
For each representative flow, document:
1. User action or trigger.
2. Frontend component and handler.
3. API client/service and request contract.
4. Backend route/controller/handler.
5. Business logic and dependencies.
6. Database or external-system interaction.
7. Response/error contract.
8. Frontend state/UI update.

Mark unverified links explicitly. Create Mermaid diagrams when they improve understanding.

### Phase 5 — Code quality assessment
Assess with context, not checklist scoring alone:
- Readability and consistency.
- Separation of concerns and single responsibility.
- Cohesion and coupling.
- Duplication and complexity.
- Error/exception handling.
- Input validation and security boundaries.
- Test coverage and test quality where present.
- Dependency health and maintainability signals.
- Documentation accuracy versus implementation.
- Technical debt and operational risks.

Do not label code “bad” merely because it does not use a preferred framework or architecture. Explain concrete consequences and scope.

### Phase 6 — Comparative analysis
Only after independent analyses are complete:
- Compare equivalent capabilities and flows.
- Identify common concepts, different terminology, divergent data models, contracts, and behavior.
- Distinguish true equivalence from superficial similarity.
- Identify system-specific dependencies and constraints.
- Record possible convergence areas as observations, not solution designs.
- Do not choose a target architecture or prescribe migrations.

### Phase 7 — Consolidated diagnosis
Produce a concise executive summary plus detailed technical evidence. Include confidence and limitations. Make clear what is known, inferred, and unknown.

## Finding format
For each finding use:
- ID
- System: UBA / Fisiatría / Both
- Area: frontend / backend / integration / data / infrastructure / quality / security
- Type: strength / issue / risk / observation / unknown
- Severity: critical / high / medium / low / informational
- Confidence: high / medium / low
- Evidence: exact path, symbol, line range, relevant excerpt summary
- Explanation: what the implementation does
- Technical assessment: why it matters
- Potential impact: maintainability / reliability / security / operability / integration
- Limitations or follow-up verification

Severity must reflect demonstrated impact, not stylistic preference.

## Required deliverables
Store audit artifacts outside the original source repositories, under the user-approved audit-results directory:
1. `inventory.md`
2. `uba/system-characterization.md`
3. `uba/backend-review.md`
4. `uba/frontend-review.md`
5. `uba/flows.md`
6. `uba/findings.md`
7. `fisiatria/system-characterization.md`
8. `fisiatria/backend-review.md`
9. `fisiatria/frontend-review.md`
10. `fisiatria/flows.md`
11. `fisiatria/findings.md`
12. `comparison/matrix.md`
13. `comparison/convergence-observations.md`
14. `final-diagnosis.md`

Do not create a new turnero application or production code as part of this audit unless separately authorized.

## Completion criteria
The audit is complete only when:
- Both systems have independent evidence-based characterizations.
- Representative frontend-to-backend flows are traced or explicitly marked untraceable.
- Findings cite concrete source locations.
- The comparison distinguishes verified equivalence from assumptions.
- Limitations and unknowns are explicit.
- No source repository has been modified.
- No unified architecture or implementation has been prematurely prescribed.
