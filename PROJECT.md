# Payment Flow — Project Scope & Architecture

## 1. Project Overview

Payment Flow is an educational, open-source Laravel application that demonstrates how to integrate and manage multiple payment gateways through a unified, extensible architecture.

The project is a practical Laravel application, **not** a Laravel package, payment processor, accounting system, or complete e-commerce platform. Its goal is to show reliable backend payment engineering while keeping provider integrations separate from application business logic.

The project includes:

- User accounts and authentication (no guest checkout).
- A simple storefront for products and orders.
- Orders with purchase-time item snapshots.
- Multiple payment gateways through provider adapters.
- Logical payments, individual payment attempts, and retries.
- Partial and full refunds.
- Verified, deduplicated webhook processing.
- Ordinary Laravel user notifications.
- An administrative interface for operational visibility.
- A versioned REST API under `api/v1`.
- Automated Pest tests for important payment and schema behavior.

Backend quality, payment correctness, security, and architectural clarity take priority over UI complexity.

## 2. Technology Stack

| Technology | Installed / Choice | Purpose |
|---|---|---|
| PHP | 8.5 | Backend language |
| Laravel | 13 | Application framework |
| Laravel Sanctum | 4 | API token authentication |
| Livewire | 4 | Server-driven UI |
| Tailwind CSS | 4 | Styling |
| Alpine.js | Bundled with the frontend stack | Lightweight interactions |
| Pest | 5 | Testing framework |
| MySQL / SQLite | MySQL configured locally; SQLite in-memory for tests | Persistence |

Installed versions in `composer.json`, `composer.lock`, and `package.json` are authoritative. Dependencies must not be added or changed without approval.

## 3. Multi-Gateway Architecture

Payment gateway integrations are implemented in code through contracts and provider-specific adapters.

- The database stores configured, enabled gateway records (`payment_gateways`) using a stable unique `code`, display `name`, `is_active`, optional `supported_currencies`, and optional non-secret `settings`.
- Gateway names and counts are **not** hardcoded in database logic or enums.
- Only gateways with an implemented adapter may be configured.
- Gateway `settings` must be validated against the relevant adapter's supported non-secret settings.
- Secrets — API keys, private keys, webhook secrets, access tokens — live only in `.env` and Laravel configuration, never in the database.
- Disabling a gateway prevents **new** payment attempts but must not block processing existing payments or incoming webhooks.
- Provider responses and statuses are normalized by adapters before reaching application services.

Each adapter handles its provider API, authentication, request/response translation, status mapping, error mapping, webhook signature verification, and any provider-specific amount conversion.

## 4. Application Structure

### Storefront and Admin Dashboard

The storefront lets authenticated users browse active products, create orders, and proceed to payment. The admin dashboard provides operational views for products, orders, payments, attempts, refunds, gateway configuration status, and webhook events without exposing secrets or sensitive provider payloads.

Products record their administrator owner through `created_by`. Creation workflows assign this value from the authenticated admin guard on the server; administrators can only view and manage their own products. Products without an identifiable creator remain safely inaccessible to dashboard management, and storefront visibility is governed by product status.

Dashboard authentication, profile, and user-management forms use Livewire components for in-page validation and updates. Authorization is enforced with policies, and Arabic validation messages are provided from `lang/ar`. The application locale and fallback locale are Arabic.

User management includes debounced name/email search, a role filter applied with the `تصفية` action, equal-width active/deleted tabs, and a confirmation modal with Arabic loading feedback for delete and restore. When editing a user, the role field remains hidden for the signed-in administrator and forged self-role changes are rejected on the server, while roles of other administrators and customers remain editable with existing last-active-admin safeguards preserved. Profile details are shown as labeled information cards with Arabic date formatting, and password fields include visibility toggles.

The initial administrator is created with `php artisan db:seed` from `DefaultAdminSeeder` using `DEFAULT_ADMIN_NAME`, `DEFAULT_ADMIN_EMAIL`, and `DEFAULT_ADMIN_PASSWORD` from `.env` (see `.env.example`). The seeder is idempotent: it skips an existing active admin, and fails safely if the email belongs to a customer or a soft-deleted user. No default password is hardcoded.

### Controllers and Livewire

Controllers and Livewire components coordinate workflows: receive validated input, call application services, and return responses. They do not contain substantial business logic.

### Services

Reusable business logic lives in focused services shared by Web, Livewire, API, jobs, and webhook processing. Examples include order creation, payment initiation, attempts, refunds, gateway resolution, and webhook processing. There is no repository layer.

### Supporting Components

- **Contracts and adapters** for payment gateways and external integrations.
- **Form Requests** for server-side HTTP and API validation.
- **Policies** for resource authorization.
- **Events, listeners, jobs, queues, and Laravel notifications** where they provide real value.
- **API Resources** and a consistent response convention.
- **DTOs** where they clarify payment initiation, normalized results, refunds, or webhook data.

## 5. REST API

The API uses RESTful conventions under `api/v1`, Laravel Sanctum authentication, Form Requests, API Resources, pagination, rate limiting, correct HTTP status codes, and standardized error responses that never expose stack traces or secrets. Web and API entry points share the same service layer.

## 6. Payment Lifecycle and Attempts

A **Payment** is one logical payment cycle for an order. A **PaymentAttempt** is one actual interaction with a gateway.

`PaymentStatus`: `pending`, `processing`, `succeeded`, `failed`, `cancelled`, `expired`, `partially_refunded`, `refunded`.

`PaymentAttemptStatus`: `pending`, `processing`, `succeeded`, `failed`, `cancelled`, `expired`.

Lifecycle rules:

- `payments` belongs to an order and may have multiple attempts and multiple refunds.
- `payment_attempts` belongs to a payment and a gateway; `attempt_number` is sequential per payment, generated safely under concurrency.
- A failed attempt does not automatically mark the order failed.
- Failed attempts may be retried with the same Payment by creating a new PaymentAttempt.
- Switching gateways after a failed attempt creates another PaymentAttempt under the same Payment.
- A new Payment may be created only when the previous Payment expired without useful attempts, following business rules.
- Do not create another attempt while an earlier attempt has an uncertain or `processing` result until reconciled.
- Never charge again after a successful payment.
- A network timeout is not automatically a failed payment.
- Each attempt has a unique `idempotency_key`; provider references are unique per gateway.
- Provider request/response data must be sanitized; no secrets or sensitive card data (including CVV) are stored.

`OrderStatus`: `pending`, `paid`, `partially_refunded`, `refunded`, `cancelled`.

Order and payment status are distinct: returning from checkout does not prove payment. Only verified provider results or verified webhooks may advance financial state.

## 7. Refunds

Refunds support partial and full amounts, multiple refunds per payment, and stored provider refund identifiers.

`RefundStatus`: `pending`, `processing`, `succeeded`, `failed`, `cancelled`.

Rules:

- Every refund references a Payment and a **required** PaymentAttempt.
- The referenced attempt must be a successful attempt belonging to the same Payment.
- Refunds use the original payment provider.
- Successful and in-progress refunds must never exceed the original paid amount.
- Refund validation runs in a database transaction with appropriate locking.
- Do not mark a refund succeeded merely because the provider accepted the request; wait for final confirmation or a verified status.
- `processed_at` records when the refund reaches a terminal state (`succeeded`, `failed`, or `cancelled`).
- Payments become `partially_refunded` or `refunded` based on completed refunds.

## 8. Webhooks

`WebhookEvent` represents an incoming provider notification, not a payment or refund itself.

`WebhookEventStatus`: `pending`, `processing`, `processed`, `failed`, `ignored`.

Rules:

- Verify webhook signatures according to the provider's documented mechanism before trusting or processing payloads.
- Store only sanitized payloads; preserve the provider's original `event_type` and `event_id`.
- Deduplicate using the unique (`gateway_id`, `event_id`) constraint.
- An event may belong to a PaymentAttempt, a Refund, or neither — never both simultaneously.
- Unmatched events are preserved and may be matched later.
- Duplicate and out-of-order events must be handled idempotently and must not revert successful payments or refunds to older states.
- Process safely and idempotently; support retries through queued jobs where appropriate.
- Payment gateway webhooks must not be stored in the ordinary `notifications` table.

## 9. Ordinary Notifications

Application notifications use Laravel's built-in Notification system and database notification channel.

- The separate `notifications` table stores ordinary user notifications with ULID `id`, `type`, ULID-compatible polymorphic `notifiable`, JSON `data`, nullable `read_at`, and timestamps.
- The User model uses `Notifiable`.
- A ULID-aware database channel ensures database notification IDs are ULIDs.
- Notifications are generated intentionally for meaningful user-facing events such as payment success or refund completion — not for every webhook.
- Do not create a custom notification engine or notification enum without a real need. External channels, if added later, belong behind explicit integration boundaries.

## 10. Currency and Money Storage

- All monetary values use `unsignedBigInteger` in the currency's minor unit. No `decimal` or floating-point arithmetic is used for financial calculations.
- Examples: USD $100.00 is stored as `10000`.
- Amounts are not guaranteed to use two decimal places across all currencies; provider adapters handle provider-specific conversion.
- Currency columns use `char(3)` ISO 4217 codes.
- Supported currencies are centrally configured in `config/payment.php`, initially limited to `USD`, `SAR`, and `YER`.
- Initial default currency is `USD`; products default to `USD`.
- Users and clients must not supply arbitrary currency codes.
- Order items inherit the order currency; there is no currency column on `order_items`.

## 11. Database Design

- All domain tables and new tables use ULID primary keys (`char(26)`); foreign keys use compatible ULID columns.
- Sanctum `personal_access_tokens` uses ULID-compatible polymorphic `tokenable` references.
- The `notifications` table uses a ULID primary key and `ulidMorphs('notifiable')`.
- Soft deletes preserve historical records on users, products, gateways, orders, order items, payments, attempts, refunds, and webhook events. Soft-deleted users cannot authenticate and can be restored by administrators.
- Important financial relationships use `restrictOnDelete()`; deleting a product sets `order_items.product_id` to `null` while preserving the historical item.
- Financial identifiers and idempotency keys remain unique even after soft deletion.
- Database transactions, constraints, row locks where supported, and safe state transitions protect financial workflows.
- Core tables: `users`, `products`, `payment_gateways`, `orders`, `order_items`, `payments`, `payment_attempts`, `refunds`, `webhook_events`, and `notifications`.
- Full schema details are documented in `memory/DATABASE.md`.

## 12. Security Requirements

- Secrets stay in `.env` and Laravel configuration; never commit, log, serialize, or store them in database records.
- Never store sensitive card data or CVV.
- Validate all HTTP, API, webhook, and provider input server-side.
- Never trust client-supplied prices, totals, statuses, ownership, or refund results.
- Enforce authorization with policies; prevent cross-user access to orders, payments, attempts, and refunds.
- Sanitize provider data before persistence and serialization.
- Use idempotency keys, unique constraints, transactions, and locking for payment and refund operations.
- Handle timeouts and unknown outcomes as uncertain, not automatically failed.

## 13. Testing and Development

- Pest feature tests cover schema constraints, ULID keys, relationships, enum casts, notification polymorphism, payment/refund relationships, and webhook deduplication, with workflow tests added as services are implemented.
- Use factories and `RefreshDatabase` with the in-memory SQLite test database.
- Request permission before running Laravel Pint, Pest tests, or other verification commands, as defined in the Tool Permission Policy.

## 14. Scope Boundaries

Out of scope unless explicitly approved: accounting ledgers, wallets, subscriptions, full inventory or e-commerce suites, complex permissions platforms, automatic support for arbitrary providers without adapter code, and unnecessary infrastructure or abstractions.

## 15. Tool Permission Policy

Do not execute tools or resource-intensive operations automatically. Before using terminal or shell commands, Artisan, Composer, npm, tests, browser automation, database operations, migrations, seeders, external services, APIs, network requests, or other significant operations, briefly explain the purpose and request the user's permission. Group related operations into one request, and call out potentially expensive work separately. Do not run an operation before asking. Reading and editing project files that are part of an explicitly authorized implementation task are covered by that task; do not assume permission for unrelated work. If permission is declined, continue only with work that does not require it and report what is blocked.
