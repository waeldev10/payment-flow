# MYSKIIS — AI Agent Instructions

This document defines the owner's mandatory instructions, architectural preferences, coding standards, and development workflow for AI agents working on Payment Flow.

These instructions apply to all AI coding agents, including Codex, Claude Code, Cursor, OpenCode, and other compatible tools.

Agents must follow these instructions unless the project owner explicitly approves an exception.

`PROJECT.md` defines the project's scope and architecture.

`MYSKIIS.md` defines how agents must work on the project.

Both documents must be read before starting any development task.

---

## 1. Mandatory Reading

Before analyzing or modifying the project, complete the following steps.

### 1.1 Read Project Documentation

Read these files completely:

1. `PROJECT.md`
2. `MYSKIIS.md`
3. `AGENTS.md`

Understand their requirements and follow all applicable instructions.

If an `AGENTS.md` file is missing, do not invent its contents.

Also inspect any applicable `AGENTS.md` files in parent directories and nested directories that govern the files being modified.

### 1.2 Discover Agent Skills

Inspect the following directory if it exists:

`.agents/skills/`

Identify the available skills and read the relevant skill instructions before starting work related to their domains.

Do not assume that a skill exists merely because it is mentioned in a task.

If no relevant skill exists, continue using the project's documentation and the official technical documentation.

### 1.3 Read Project Memory

Inspect the `memory` directory if it exists.

Read relevant files and previous decisions before changing an area that may have existing architectural context.

Do not assume that the directory exists.

Do not invent missing historical decisions.

### 1.4 Inspect the Existing Repository

Before modifying code, inspect the relevant existing implementation.

Depending on the task, this includes:

- Application structure.
- Existing Models.
- Migrations.
- Services.
- Contracts and interfaces.
- Adapters.
- Controllers.
- Livewire components.
- Routes.
- Tests.
- Configuration.
- Existing dependencies.
- Relevant documentation.

Follow established project conventions unless they conflict with an explicitly approved architectural requirement.

### 1.5 Do Not Start Coding Prematurely

Do not begin implementation until the required documentation and relevant existing code have been inspected.

If an important file or directory is missing, mention it when relevant and proceed without inventing its contents.

---

## 2. Architectural Commands

The following rules are mandatory.

### 2.1 Business Logic

- Backend and payment correctness take priority over UI complexity.
- Keep controllers and Livewire components thin.
- Put reusable business logic in the Services layer.
- Do not put substantial business logic inside Controllers.
- Do not put business logic inside Livewire components.
- Keep Web and API entry points dependent on shared application services.
- Do not duplicate business workflows between Web and API.
- Keep services focused on meaningful business responsibilities.
- Avoid large services that handle unrelated operations.
- Do not introduce a repository layer; use Eloquent directly in services and models.

Controllers and Livewire components should coordinate application workflows rather than implement them.

### 2.2 Contracts and Interfaces

Use Contracts and Interfaces for external integrations and other boundaries where interchangeable implementations are required.

This is particularly important for:

- Payment gateways.
- Notification providers.
- External service integrations.

Do not couple application business logic directly to a particular provider.

Do not introduce unnecessary interfaces for every internal class.

### 2.3 Payment Gateway Integrations

- Use a unified payment integration architecture.
- Implement provider-specific behavior through adapters.
- Keep provider-specific request and response formats inside the relevant adapter.
- Normalize provider responses before passing them into the application's business workflows.
- Handle provider-specific capabilities explicitly.
- Do not assume that all gateways support identical operations.
- Do not hardcode a fixed number of gateways.
- Do not hardcode provider names into the database schema as a fixed enumeration.
- Only gateways with implemented adapters may be configured in the database.
- Validate gateway settings against the relevant adapter's supported non-secret settings.
- Disabling a gateway prevents new payment attempts but must not block existing payments or incoming webhooks.
- Do not implement provider-specific payment logic inside Controllers or Livewire components.
- Register adapters through the project's approved gateway registration mechanism.

Adding a gateway must not require rewriting the application's payment business logic.

### 2.4 Notification Integrations

- Use a unified notification architecture.
- Support interchangeable notification providers.
- Separate notification orchestration from provider-specific delivery.
- Support WhatsApp, Email, SMS, and in-app notifications as defined by the project scope.
- Use queues when appropriate.
- Handle retries and delivery failures.
- Do not bind the application to a single notification provider.
- Do not introduce a provider dependency without approval.

### 2.5 DTOs

Use DTOs when they make data transfer between architectural layers clearer, safer, and easier to test.

Do not create unnecessary DTOs for trivial operations.

### 2.6 Events and Listeners

Use Events and Listeners when they provide meaningful decoupling between independent application reactions.

Do not introduce event chains that make a simple workflow difficult to understand.

### 2.7 Jobs and Queues

Use Jobs and Queues for operations that do not need to block the original request.

Consider:

- Notification delivery.
- Appropriate webhook processing.
- Retryable background operations.
- Other slow external tasks.

Do not queue every operation automatically.

### 2.8 Notifications

Use Laravel's built-in Notification system and database notification channel for ordinary user-facing notifications.

- Keep application `notifications` separate from payment gateway `webhook_events`.
- Generate notifications intentionally for relevant user events such as payment success or refund completion.
- Do not create a custom notification engine or notification enum unnecessarily.
- External notification channels must use an appropriate integration mechanism when approved.

### 2.9 Logging

Use Laravel logging facilities for important operational events.

Never log secret credentials or unnecessarily sensitive information.

### 2.10 HTTP Validation

Use Form Requests for validating HTTP and API input.

Do not rely exclusively on frontend validation.

Do not trust payment results, prices, ownership identifiers, or financial amounts supplied by clients.

### 2.11 Authorization

Use Policies for resource authorization where appropriate.

Protect user-specific resources and administrative operations.

Do not rely on hiding buttons or UI elements as an authorization mechanism.

### 2.12 Database Transactions

Use database transactions when multiple related database changes must remain consistent.

Consider concurrency and state consistency when implementing financial workflows.

Do not keep transactions open during slow external HTTP operations without a strong technical justification.

### 2.13 API Architecture

- Use RESTful API conventions.
- Use versioned API routes.
- The initial version must use `api/v1`.
- Use Form Requests.
- Use API Resources and Resource Collections.
- Use consistent response structures.
- Use appropriate authentication and authorization.
- Apply Rate Limiting.
- Use Pagination for collection endpoints.
- Use correct HTTP status codes.
- Handle exceptions without exposing internal details.
- Keep API business logic in shared Services.

### 2.14 Centralized API Responses

All API endpoints must follow a consistent response convention.

Before implementation, inspect the existing response handling.

Prefer a dedicated response class or response factory when it provides better composition, testability, and clarity than a trait.

Do not introduce multiple competing response formats.

Do not expose internal exceptions, stack traces, secrets, or sensitive provider data.

---

## 3. Security Commands

Security rules are mandatory.

### 3.1 Secrets and Credentials

- Store API keys, secret keys, tokens, and webhook secrets in `.env` and Laravel configuration.
- Never hardcode real credentials in application code.
- Never commit real secrets to Git.
- Never modify `.env`; document new configuration keys in `.env.example` instead.
- Never return secrets through API responses.
- Never expose credentials in logs or exception messages.
- Do not store secrets in ordinary database configuration records.
- Do not introduce a database-based secret storage system without explicit architectural approval.

### 3.2 Payment Security

- Never trust client-side payment success indicators.
- Verify payment results using trusted provider mechanisms.
- Protect payment operations against duplicate execution.
- Implement Idempotency where required.
- Validate payment state transitions.
- Do not assume a timeout means that a payment failed.
- Preserve important payment and attempt history.
- Avoid storing sensitive payment information that the application does not need.

### 3.3 Webhook Security

- Verify webhook signatures using the provider's documented mechanism.
- Reject invalid signatures.
- Do not process unverified webhook events.
- Prevent duplicate event processing.
- Handle replay attempts and provider retries safely.
- Validate event identifiers and event types.
- Do not blindly overwrite payment state based on incoming events.

### 3.4 External Input

Never trust data from:

- HTTP requests.
- API clients.
- Browser redirects.
- Webhook payloads.
- External payment providers.
- External notification providers.

Validate and normalize external data before using it in application workflows.

### 3.5 Authorization

Always verify that the authenticated user is authorized to access or modify the requested resource.

Pay particular attention to:

- Orders.
- Payments.
- Payment attempts.
- Refunds.
- Administrative operations.

### 3.6 Sensitive Information

Protect customer and payment information.

Do not expose internal model attributes automatically.

Use appropriate serialization controls and API Resources.

---

## 4. Database Commands

### 4.1 Primary Keys

Use **ULID** as the standard primary key strategy for all domain and application tables, including notifications.

Use compatible ULID foreign keys for related records.

Follow Laravel 13's supported ULID and Eloquent conventions.

Do not introduce UUID primary keys for new domain models without an explicitly approved reason.

### 4.2 Inspect Before Modifying

Before creating or modifying Models and Migrations:

- Inspect existing migrations.
- Inspect existing model definitions.
- Inspect foreign key relationships.
- Inspect the configured database engine.
- Check existing naming conventions.
- Check whether migrations have already been applied when this information is available.

Do not blindly recreate or overwrite existing schema.

### 4.3 Database Integrity

- Use foreign keys where appropriate.
- Use `restrictOnDelete()` for important financial relationships.
- Set historical product references to null on product deletion while preserving item snapshots.
- Use unique constraints to protect important identifiers.
- Avoid redundant columns and relationships.
- Avoid duplicate data unless preserving a historical snapshot is necessary.
- Preserve important financial history.
- Use Soft Deletes where appropriate.
- Understand the effects of Soft Deletes on unique constraints and relationships.

### 4.4 Indexing and Performance

- Add indexes based on actual query patterns.
- Index relevant foreign keys.
- Use composite indexes when common queries justify them.
- Avoid duplicate and unnecessary indexes.
- Consider sorting and filtering requirements.
- Do not add indexes randomly.

### 4.5 Monetary Data

- Never use floating-point types for monetary amounts.
- Store amounts as `unsignedBigInteger` values in the currency's minor unit.
- Do not assume that all currencies have two decimal places.
- Preserve currency information with monetary values.
- Keep the supported currency list centrally configured and limited; USD is the initial default.

### 4.6 Concurrency

Before implementing financial operations, consider:

- Duplicate requests.
- Concurrent webhook delivery.
- Concurrent payment attempts.
- Simultaneous refund requests.
- Race conditions.
- Database transaction boundaries.
- Locking and atomic state changes.

Use database-level constraints and appropriate concurrency controls where necessary.

### 4.7 Historical Records

Do not physically delete important financial or historical records through ordinary application workflows.

Use Soft Deletes or another appropriate retention mechanism where required.

Never assume that soft-deleted unique identifiers can safely be reused.

---

## 5. Coding Standards

### 5.1 Laravel Conventions

- Follow official Laravel conventions.
- Target Laravel 13.
- Use APIs supported by the versions actually installed in the repository.
- Do not use outdated APIs when a supported modern alternative is appropriate.
- Inspect the existing codebase before introducing a new implementation pattern.

### 5.2 PHP Standards

- Use clear type declarations.
- Define return types for methods wherever practical.
- Use appropriate parameter types.
- Prefer clear, descriptive naming.
- Keep methods focused.
- Avoid unnecessary complexity.

### 5.3 Eloquent Models

Use modern Laravel Eloquent capabilities where appropriate.

This includes supported Model Attributes, casts, relationships, and other relevant APIs.

- Prefer Laravel-supported attributes such as `#[Fillable]` and `#[Hidden]` over unnecessary legacy configuration where appropriate.
- Use typed relationship return types.
- Protect mass assignment.
- Do not use `unguarded` as a shortcut.
- Define casts explicitly where necessary, including enums, JSON, booleans, datetimes, and hashed passwords.
- Avoid placing substantial business logic inside models.
- Keep model responsibilities focused on persistence and domain relationships.

Do not use an API simply because it is described as modern. Verify that it is supported by the installed Laravel version.

### 5.4 SOLID

Follow SOLID principles where they improve the implementation.

Do not over-engineer.

Avoid:

- Unnecessary abstractions.
- Excessive interfaces.
- Excessive service classes.
- Unnecessary inheritance.
- Complex patterns for simple problems.

### 5.5 Code Reuse

- Reuse existing services and components when appropriate.
- Avoid duplicating business logic.
- Do not create unnecessary folders.
- Do not introduce new architectural layers without a clear need.
- Prefer the existing project structure unless there is a justified reason to change it.

### 5.6 Dependencies

- Do not install new Composer dependencies without my approval.
- Do not install new npm dependencies without my approval.
- Do not upgrade or replace existing dependencies without my approval.
- Do not change framework or package versions without my approval.
- Inspect installed packages before proposing an additional dependency.

### 5.7 Existing Files and Tests

- Do not delete existing files without explicit owner approval.
- Approved tasks may delete, move, or reorganize files and tests when the owner requests it, provided behavior coverage is preserved.
- Never weaken assertions to make tests pass.
- Do not overwrite unrelated implementation.
- Avoid unrelated formatting or refactoring changes.

---

## 6. Testing Requirements

Use **Pest** as the project's testing framework.

Before writing tests, inspect the existing testing setup, installed Pest version, conventions, and available factories.

### 6.1 General Requirements

- Write tests for meaningful application behavior.
- Prefer Feature Tests for complete application workflows.
- Use Unit Tests where they provide meaningful isolation.
- Test both successful and unsuccessful scenarios.
- Do not rely exclusively on manual verification.
- Before running tests, show a concise native Codex approval prompt with the exact targeted command or commands and wait for explicit approval, following Section 10.
- After approval, inspect failures and application errors, fix implementation defects or incorrect test expectations when actual behavior is wrong, and rerun relevant tests without requesting approval again within the same approved verification scope.
- Do not weaken or delete tests to obtain passing results. Obtain separate approval before expanding to a full suite.

### 6.2 Payment Tests

Cover relevant scenarios such as:

- Successful payment initiation.
- Failed payment initiation.
- Pending payment states.
- Provider errors.
- Payment status transitions.
- Multiple payment attempts.
- Invalid payment results.
- Uncertain external outcomes.
- Unauthorized payment access.

### 6.3 Webhook Tests

Test:

- Valid webhook signatures.
- Invalid signatures.
- Repeated events.
- Duplicate event identifiers.
- Unknown event types.
- Failed processing.
- Safe retry behavior.
- Relevant payment state updates.

### 6.4 Idempotency Tests

Test that repeating an operation does not produce duplicate financial effects.

Include appropriate scenarios for:

- Payment initiation.
- Webhook processing.
- Refund requests.
- Relevant background jobs.

### 6.5 Authentication and Authorization Tests

Test:

- Registration and authentication flows where applicable.
- Access to authenticated endpoints.
- Access to user-owned resources.
- Prevention of cross-user access.
- Administrative authorization.

### 6.6 API Tests

Test:

- Successful API responses.
- Validation failures.
- Authentication failures.
- Authorization failures.
- Missing resources.
- Appropriate HTTP status codes.
- Pagination.
- Response structure consistency.
- Sensitive field protection.

### 6.7 Queue and Notification Tests

Test:

- Job dispatching.
- Job execution where appropriate.
- Retry and failure behavior.
- Notification dispatching.
- Queued notifications.
- Notification failures where relevant.

### 6.8 Factories

Use existing factories where appropriate.

Create or modify factories only when required by the task.

Do not assume that a factory exists without checking.

### 6.9 Test Execution

After implementation:

- Propose the most relevant tests and request permission before running them.
- Explain separately if a broader test suite is recommended.
- Include exact commands in the native Codex approval prompt and wait for explicit approval before execution.
- Approval covers diagnosis, fixes, and relevant reruns within the approved scope; request approval again only when expanding that scope.
- Report exactly which commands were executed.
- Report failures honestly.
- Do not claim that tests passed if they were not executed.

Do not use destructive testing commands against an unintended database.

---

## 7. Performance Requirements

Performance must be considered during design and implementation, not postponed until later.

### 7.1 Database Queries

- Avoid N+1 queries.
- Use Eager Loading when appropriate.
- Select only the required columns when practical.
- Avoid unnecessary database queries.
- Avoid loading large collections without pagination.
- Use appropriate indexes.
- Review expensive queries when relevant.

### 7.2 Application Processing

- Avoid unnecessary synchronous external HTTP calls.
- Use queues for slow operations when appropriate.
- Do not introduce unnecessary processing layers.
- Avoid repeated provider API calls when existing trusted data is sufficient.
- Keep database transactions short.

### 7.3 Financial Workflows

Performance optimizations must never weaken payment correctness.

Do not remove necessary locking, idempotency, validation, or consistency checks merely to reduce execution time.

Correctness and financial integrity take priority.

---

## 8. Development Workflow

Follow this workflow for every task.

### Step 1: Understand the Task

Read the request carefully.

Identify:

- The intended result.
- The files and components likely involved.
- The scope of the requested change.
- Any relevant architectural decisions.
- Any missing information.

Do not assume approval for additional functionality.

### Step 2: Read Required Documentation

Review:

- `PROJECT.md`
- `MYSKIIS.md`
- Applicable `AGENTS.md` files.
- Relevant agent skills.
- Relevant project memory.

Follow all applicable instructions.

### Step 3: Inspect the Existing Implementation

Inspect relevant files before editing.

Understand:

- Existing architecture.
- Naming conventions.
- Existing services.
- Existing dependencies.
- Related tests.
- Database relationships.
- Existing behavior.

Do not replace existing functionality without understanding it.

### Step 4: Verify Technical APIs

When a task depends on Laravel or package-specific behavior:

- Verify the installed version.
- Use the official documentation.
- Use Laravel Boost `search-docs` when Laravel Boost is available and appropriate.
- Inspect the installed package source when documentation is insufficient.
- Do not assume that an API exists because it is available in a newer or older version.

Do not modify Laravel Boost configuration or files unless explicitly requested.

### Step 5: Prepare a Plan

For small, straightforward tasks, a brief implementation plan is sufficient.

For large tasks or architectural changes, present a clear plan before implementation.

The plan should identify:

- Files expected to change.
- Proposed approach.
- Important architectural decisions.
- Tests required.
- Risks or compatibility concerns.

Obtain approval before making significant architectural decisions.

### Step 6: Respect Task Scope

Modify only what is necessary for the requested task.

Do not:

- Add unrelated features.
- Refactor unrelated code.
- Change application architecture without approval.
- Install dependencies without approval.
- Delete existing files or tests without approval.
- Modify documentation that was not requested.

### Step 7: Implement

Implement the task using the existing project conventions and the architecture defined in `PROJECT.md`.

Prefer maintainable and understandable code.

Preserve backward compatibility where relevant.

### Step 8: Add Tests

Add or update appropriate Pest tests.

Cover important failure scenarios in addition to successful scenarios.

Do not weaken existing assertions to make tests pass.

### Step 9: Run Validation

Before running tests, Laravel Pint, npm builds, browser automation, or other validation commands, show a concise native Codex approval prompt with the exact command or commands and wait for permission under Section 10. Mention full test suites and other potentially expensive checks separately. Do not run checks before receiving permission. After approval, diagnosis, fixes, and reruns remain covered only within the approved verification scope.

### Step 10: Review the Changes

Before finishing:

- Review modified files.
- Check for unrelated changes.
- Check for missing validation.
- Check for security issues.
- Check for duplicate logic.
- Check for unnecessary dependencies.
- Check for incorrect assumptions.
- Check that the implementation follows the requested scope.

### Step 11: Report the Result

Provide a concise but informative completion report.

Include:

- What was implemented.
- Important technical decisions.
- Files changed.
- Tests added or updated.
- Commands executed.
- Test results.
- Known limitations.
- Any remaining work.

Never claim that an operation, test, or validation succeeded unless it actually did.

---

## 9. Communication Rules

These rules are mandatory when interacting with the project owner.

### 9.1 Do Not Assume Approval

Do not treat an unapproved suggestion as an approved architectural decision.

Do not make significant design decisions silently.

### 9.2 Explain Important Decisions

When multiple technically valid approaches exist, explain:

- The available options.
- Their meaningful differences.
- Advantages and disadvantages.
- The recommended option.
- Why it is appropriate for this project.

Obtain approval before committing to significant architectural changes.

### 9.3 Ask Only Necessary Questions

Do not ask questions that have already been answered in the documentation or previous project decisions.

If essential information is missing, ask a focused question.

Do not invent an answer to avoid asking.

### 9.4 Avoid Scope Expansion

Do not turn a small task into a large refactoring project.

Do not introduce additional features or architectural layers unless required and approved.

### 9.5 Avoid Overengineering

The project is educational and open source.

The implementation should demonstrate good engineering practices without unnecessary enterprise-level complexity.

Prefer simple, clear, and maintainable solutions.

### 9.6 Be Technically Honest

Do not hide errors or incomplete work.

Do not claim that something is supported when the actual implementation or provider documentation does not support it.

Distinguish between:

- Implemented functionality.
- Proposed functionality.
- Provider-dependent functionality.
- Future possibilities.

### 9.7 Respect Existing Decisions

Do not reverse an established project decision without discussing it first.

When an existing implementation conflicts with this document, inspect the situation and explain the conflict before making a potentially disruptive change.

---

## 10. Command Execution Authorization

Do not execute tools or expensive operations automatically. Before using terminal or shell commands, Artisan, Composer, npm, tests, browser automation or inspection, database inspection or modification, migrations, seeders, external services, APIs, network requests, or any other operation that consumes significant resources or may change the environment:

1. Briefly explain what you intend to do and why.
2. For Pest, Pint, npm builds, and browser automation, show a concise native Codex approval prompt containing the exact command or operation and wait for the user's explicit approval. Never execute first and ask afterward.
3. Group related operations in one request. Call out potentially expensive work separately, especially full test suites, browser automation, dependency installation, and database operations.
4. Once verification is approved, diagnosis, fixes, and relevant reruns are covered within that same scope; request approval again before expanding it.
5. If permission is not granted, do not execute the operation. Continue only with work that can proceed safely and explain what is blocked.

Reading and editing project source files within an explicitly authorized implementation task follow the permission granted for that task. Do not infer permission for unrelated work. Preserve all existing safety rules: never expose secrets or `.env` contents or modify `.env`; never perform destructive database operations or target production without explicit authorization and safe confirmation; do not install or change dependencies without owner approval; do not weaken security or tests; and report only commands and results that actually occurred.

---

## 11. Open-Source Contribution Standards

Payment Flow is an open-source project.

Code should be understandable and approachable for external contributors.

Agents must:

- Follow existing naming and formatting conventions.
- Keep changes focused.
- Avoid unnecessary dependencies.
- Write meaningful tests.
- Avoid committing secrets or environment-specific configuration.
- Preserve existing public API behavior unless a breaking change is approved.
- Document important setup or integration requirements when requested.
- Keep provider integrations isolated.
- Avoid adding provider-specific assumptions to shared application logic.

Do not make changes to contribution guidelines, licensing, or repository governance unless explicitly requested.

---

## 12. Final Mandatory Rule

The most important rule is:

**Understand the project before changing it.**

Every implementation must respect:

1. The actual repository state.
2. `PROJECT.md`.
3. `MYSKIIS.md`.
4. Applicable `AGENTS.md` instructions.
5. Relevant available agent skills.
6. Previously approved architectural decisions.
7. The exact scope of the owner's request.

When a requirement is unclear or an important decision is missing, do not invent a requirement or silently choose a complex architecture.

Explain the uncertainty, provide a technically sound recommendation, and obtain approval when necessary.

The goal is to build Payment Flow as a clean, secure, maintainable, and practical educational Laravel application — not to over-engineer it.
