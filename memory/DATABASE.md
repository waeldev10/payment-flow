# Payment Flow — Database Design (Source of Truth)

This document describes the implemented database design for Payment Flow. It reflects the actual migrations, Eloquent models, enums, keys, constraints, and business rules. Update it whenever the schema or agreed data rules change.

## 1. Conventions

- **Primary keys:** ULID (`char(26)`) for all domain/application tables and for `notifications`. Eloquent models use `HasUlids`.
- **Foreign keys:** compatible ULID columns (`foreignUlid`). Important financial relationships use `restrictOnDelete()`.
- **Money:** stored as `unsignedBigInteger` in the currency's minor unit (e.g. USD $100.00 = `10000`). No `decimal` or floating-point columns or arithmetic for financial calculations.
- **Currency:** `char(3)` ISO 4217 code. Supported currencies are centrally configured in `config/payment.php`: `USD`, `SAR`, `YER`. Default is `USD`. Clients/users cannot supply arbitrary currency codes.
- **Soft deletes:** users, products, payment gateways, orders, order items, payments, payment attempts, refunds, webhook events, and notifications use `deleted_at`.
- **Statuses and roles:** string columns cast to PHP string-backed enums in `app/Enums`.
- **Snapshots:** order items preserve purchase-time product name and prices; orders preserve a `customer_email` snapshot.
- **Unique identifiers with soft deletes:** unique constraints remain enforced after soft deletion, preventing reuse of financial identifiers and event IDs.
- **Secrets:** never stored in database. Gateway credentials and webhook secrets belong in `.env` and Laravel configuration. Never store sensitive card data or CVV.
- **Transactions/concurrency:** multi-record financial changes use database transactions; refund totals and state transitions require appropriate locking and server-side validation.

## 2. Enums

All enums are string-backed PHP enums in `app/Enums`.

| Enum | Values |
|---|---|
| `UserRole` | `customer`, `admin` |
| `OrderStatus` | `pending`, `paid`, `partially_refunded`, `refunded`, `cancelled` |
| `PaymentStatus` | `pending`, `processing`, `succeeded`, `failed`, `cancelled`, `expired`, `partially_refunded`, `refunded` |
| `PaymentAttemptStatus` | `pending`, `processing`, `succeeded`, `failed`, `cancelled`, `expired` |
| `RefundStatus` | `pending`, `processing`, `succeeded`, `failed`, `cancelled` |
| `WebhookEventStatus` | `pending`, `processing`, `processed`, `failed`, `ignored` |

`OrderStatus` purposes: `pending` (awaiting verified payment), `paid` (successful payment confirmed), `partially_refunded` (some completed refunds below paid total), `refunded` (paid total refunded), `cancelled` (order cancelled before completion). A failed attempt alone does not move an order to a failed state.

## 3. Tables

### 3.1 `users`

Purpose: application accounts for customers and administrators. Guest checkout is not supported.

| Column | Type | Notes |
|---|---|---|
| `id` | ULID PK | |
| `name` | string | |
| `email` | string | unique |
| `email_verified_at` | timestamp nullable | datetime cast |
| `password` | string | `hashed` cast; hidden |
| `role` | string(32) | default `customer`; cast to `UserRole` |
| `remember_token` | string nullable | hidden |
| `deleted_at` | timestamp nullable | soft delete |
| `created_at`, `updated_at` | timestamps | |

- Model: `App\Models\User` extends `Authenticatable`, uses `HasUlids`, `HasFactory`, `HasApiTokens`, `Notifiable`, `SoftDeletes`.
- Fillable: `name`, `email`, `password`, `role`. Hidden: `password`, `remember_token`.
- The `deleted_at` column is defined directly in the original `0001_01_01_000000_create_users_table.php` migration; there is no separate add-deleted-at migration. Existing databases created before this consolidation must have `deleted_at` added manually (or be re-migrated from scratch) before soft-delete features are used.
- Soft deletes are enabled; soft-deleted users cannot authenticate. Administrators can restore soft-deleted users from the dashboard. An admin cannot delete their own account, and the last active admin cannot be deleted. An admin cannot demote their own account, and the last active admin cannot be demoted.
- When editing a user, the dashboard hides the role field only for the signed-in administrator and rejects forged self-role changes server-side; name and email remain editable. Roles of other administrators and customers remain editable, while the last-active-admin protection is preserved. New administrators can still be created with a role.
- `DefaultAdminSeeder` creates the initial administrator from `DEFAULT_ADMIN_*` environment variables using `CreateUserService`. It is idempotent: an existing active admin with the configured email is left unchanged, while an existing customer or soft-deleted user with that email causes a safe failure (no promotion, restoration, or password overwrite).
- Relationships: `orders()` has many `Order`; Sanctum `tokens()` polymorphic many; Laravel `notifications()` polymorphic many. `Order::user()` and `Product::creator()` include soft-deleted users via `withTrashed()` so historical records remain linked.
- Role changes must be authorized server-side; mass assignment of `role` must not be exposed to untrusted registration input.

Supporting auth/framework tables:

- `personal_access_tokens`: Sanctum tokens with bigint primary key and ULID-compatible `tokenable` polymorphic columns created with `ulidMorphs('tokenable')`; token hash unique.
- `sessions`: string primary key, nullable ULID `user_id` index.
- `password_reset_tokens`: string email primary key.
- Standard Laravel `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` tables.

### 3.2 `products`

Purpose: sellable products for the demonstration storefront. The creator is the product's administrator owner for dashboard access.

| Column | Type | Notes |
|---|---|---|
| `id` | ULID PK | |
| `created_by` | ULID FK | references `users.id`, `restrictOnDelete()`; assigned server-side from the authenticated user |
| `name` | string | |
| `slug` | string | unique |
| `description` | text nullable | |
| `price` | unsignedBigInteger | minor currency unit |
| `currency` | char(3) | default `USD` |
| `image` | string nullable | storage path |
| `is_active` | boolean | default `true` |
| `deleted_at` | timestamp nullable | soft delete |
| `created_at`, `updated_at` | timestamps | |

- Index: (`is_active`, `created_at`).
- Model: `App\Models\Product`, fillable includes `created_by`, casts `price` integer and `is_active` boolean, uses `HasUlids` and `SoftDeletes`.
- Relationships: `creator()` belongs to `User` via `created_by` (includes soft-deleted users); `User::createdProducts()` is the inverse.
- Dashboard product creation assigns `created_by` from the authenticated administrator. Each administrator can list, view, edit, deactivate, delete, restore, or permanently delete only products with their own `created_by` value. Queries, services, and `ProductPolicy` enforce this boundary.
- Products with a null or otherwise unidentifiable creator are not manageable by dashboard administrators. Public storefront visibility continues to follow active/deleted product status.
- A user can be soft-deleted while products created by that user still reference them; a permanent delete is restricted while products reference the user.
- No categories.
- Product deletion is soft by default; a hard delete sets `order_items.product_id` to null while preserving item snapshots.

### 3.3 `payment_gateways`

Purpose: configured and enabled provider integrations. Records represent configuration, not provider implementation.

| Column | Type | Notes |
|---|---|---|
| `id` | ULID PK | |
| `code` | string | unique stable machine code (e.g. `stripe`, `moyasar`, `paytabs`) |
| `name` | string | display name |
| `is_active` | boolean | default `true` |
| `supported_currencies` | json nullable | array of supported currency codes |
| `settings` | json nullable | non-secret adapter settings only |
| `deleted_at` | timestamp nullable | soft delete |
| `created_at`, `updated_at` | timestamps | |

- Model: `App\Models\PaymentGateway`, casts `is_active` boolean, JSON columns to arrays, uses `HasUlids` and `SoftDeletes`.
- Relationships: `attempts()` has many `PaymentAttempt` via `gateway_id`; `webhookEvents()` has many `WebhookEvent` via `gateway_id`.
- No gateway-name enum and no hardcoded gateway count in database logic.
- Only gateways with an implemented adapter may be configured; `settings` must be validated against that adapter's supported settings. Adapter registration lives in `config/payment.php` (`payment.gateway_adapters`, `payment.default_gateway`); this is configuration only and requires no schema change.
- Secrets stay in `.env`/config and never in `settings`.
- Disabling (`is_active = false`) blocks new payment attempts but must not block processing existing payments or incoming webhooks.

### 3.4 `orders`

Purpose: a user's purchase request and payment/refund state.

| Column | Type | Notes |
|---|---|---|
| `id` | ULID PK | |
| `user_id` | ULID FK | references `users.id`, `restrictOnDelete()` |
| `order_number` | string | unique business reference |
| `status` | string(32) | default `pending`; cast to `OrderStatus` |
| `subtotal` | unsignedBigInteger | minor unit, default 0 |
| `discount_amount` | unsignedBigInteger | minor unit, default 0 |
| `total_amount` | unsignedBigInteger | minor unit, default 0 |
| `currency` | char(3) | |
| `customer_email` | string | purchase-time snapshot |
| `paid_at` | timestamp nullable | set when verified paid |
| `deleted_at` | timestamp nullable | soft delete |
| `created_at`, `updated_at` | timestamps | |

- Indexes: (`user_id`, `status`) and (`user_id`, `created_at`).
- Model: `App\Models\Order`, enum cast for `status`, integer casts for amounts, datetime cast for `paid_at`, uses `HasUlids` and `SoftDeletes`.
- Relationships: `user()` belongs to `User` (includes soft-deleted users); `items()` has many `OrderItem`; `payments()` has many `Payment`.
- Order deletion is restricted at the database level. Application-level order deletion is a soft delete via `App\Services\Orders\DeleteOrderService` only for `cancelled` orders; `payments`, `payment_attempts`, `refunds`, and `webhook_events` remain intact (FKs are `restrictOnDelete`). There is no order restore service or policy action. `App\Services\Orders\ForceDeleteOrderService` may permanently delete only already soft-deleted `cancelled` orders that have no payments (including soft-deleted); it hard-deletes the order's associated `order_items` (including soft-deleted items) in the same transaction before force-deleting the order, and never deletes financial records/history. Cancellation via `App\Services\Orders\CancelOrderService` only applies to unpaid `pending` orders without unresolved/successful payment attempts or successful/refunded payments; there is no reconciliation service in the repository, so uncertain attempts block cancellation until resolved by future work.
- Payment gateway management: gateways have no delete, restore, or permanent-delete workflow. `App\Services\Dashboard\Payments\UpdatePaymentGatewayService` updates only `name` and `supported_currencies` under an admin check, transaction, and row lock, leaving `code`, `is_active`, and `settings` unchanged; credentials remain in environment configuration. Payment management (`ListPaymentsService` with `trashed` mode, `DeletePaymentService`, `RestorePaymentService`, `ForceDeletePaymentService`) soft-deletes active payments, restores trashed payments, and permanently deletes only those with no attempts or refunds including soft-deleted rows. Webhook Event management (`ListWebhookEventsService` with `trashed` mode, `DeleteWebhookEventService`, `RestoreWebhookEventService`, `ForceDeleteWebhookEventService`) soft-deletes active events, restores trashed events, and permanently deletes only events with no `payment_attempt_id` or `refund_id`; duplicate delivery lookup includes soft-deleted events. There is no global Trash page or standalone Payments/Webhook Trash route.

### 3.5 `order_items`

Purpose: historical line items with purchase-time snapshots.

| Column | Type | Notes |
|---|---|---|
| `id` | ULID PK | |
| `order_id` | ULID FK | references `orders.id`, `restrictOnDelete()` |
| `product_id` | ULID FK nullable | references `products.id`, `nullOnDelete()` |
| `product_name` | string | snapshot of product name at purchase |
| `unit_price` | unsignedBigInteger | minor unit snapshot |
| `quantity` | unsignedInteger | |
| `total_price` | unsignedBigInteger | server-calculated `unit_price * quantity` |
| `deleted_at` | timestamp nullable | soft delete |
| `created_at`, `updated_at` | timestamps | |

- Model: `App\Models\OrderItem`, integer casts, uses `HasUlids` and `SoftDeletes`.
- Relationships: `order()` belongs to `Order`; `product()` belongs to `Product` and uses `withTrashed()` so historical order thumbnails survive product soft deletion.
- No currency column: items inherit order currency.
- Item totals must be calculated server-side using safe integer arithmetic.
- Soft-deleting a product preserves `order_items.product_id` and snapshot data; a hard product delete nulls `product_id`. Order deletion is restricted; permanent deletion of an eligible cancelled order hard-deletes its active and trashed item snapshots first.

### 3.6 `payments`

Purpose: a logical payment cycle for an order. Separate from individual gateway attempts.

| Column | Type | Notes |
|---|---|---|
| `id` | ULID PK | |
| `order_id` | ULID FK | references `orders.id`, `restrictOnDelete()` |
| `payment_number` | string | unique business reference |
| `amount` | unsignedBigInteger | minor unit |
| `currency` | char(3) | |
| `status` | string(32) | default `pending`; cast to `PaymentStatus` |
| `paid_at` | timestamp nullable | verified success time |
| `expires_at` | timestamp nullable | payment expiry |
| `metadata` | json nullable | sanitized non-secret metadata |
| `deleted_at` | timestamp nullable | soft delete |
| `created_at`, `updated_at` | timestamps | |

- Index: (`order_id`, `status`).
- Model: `App\Models\Payment`, enum cast for `status`, integer cast for `amount`, array cast for `metadata`, datetime casts, uses `HasUlids` and `SoftDeletes`.
- Relationships: `order()` belongs to `Order`; `attempts()` has many `PaymentAttempt`; `refunds()` has many `Refund`.

### 3.7 `payment_attempts`

Purpose: an actual interaction with a payment provider gateway.

| Column | Type | Notes |
|---|---|---|
| `id` | ULID PK | |
| `payment_id` | ULID FK | references `payments.id`, `restrictOnDelete()` |
| `gateway_id` | ULID FK | references `payment_gateways.id`, `restrictOnDelete()` |
| `attempt_number` | unsignedInteger | sequential within a payment |
| `status` | string(32) | default `pending`; cast to `PaymentAttemptStatus` |
| `gateway_reference` | string nullable | provider reference |
| `idempotency_key` | string | unique |
| `checkout_url` | text nullable | provider checkout redirect |
| `request_data` | json nullable | sanitized request data; hidden |
| `response_data` | json nullable | sanitized response data; hidden |
| `error_code` | string nullable | normalized provider/application error code |
| `error_message` | text nullable | safe error message |
| `initiated_at` | timestamp nullable | |
| `completed_at` | timestamp nullable | |
| `deleted_at` | timestamp nullable | soft delete |
| `created_at`, `updated_at` | timestamps | |

- Unique: (`payment_id`, `attempt_number`), (`gateway_id`, `gateway_reference`), (`idempotency_key`).
- Index: (`payment_id`, `status`).
- Model: `App\Models\PaymentAttempt`, enum cast for `status`, integer cast for `attempt_number`, array casts for `request_data`/`response_data`, datetime casts for `initiated_at`/`completed_at`, hidden `request_data`/`response_data`, uses `HasUlids` and `SoftDeletes`.
- Relationships: `payment()` belongs to `Payment`; `gateway()` belongs to `PaymentGateway`; `webhookEvents()` has many `WebhookEvent`; `refunds()` has many `Refund`.

### 3.8 `refunds`

Purpose: partial or full refund request against a successful payment attempt.

| Column | Type | Notes |
|---|---|---|
| `id` | ULID PK | |
| `payment_id` | ULID FK | references `payments.id`, `restrictOnDelete()` |
| `payment_attempt_id` | ULID FK required | references `payment_attempts.id`, `restrictOnDelete()` |
| `gateway_refund_id` | string nullable | provider refund reference |
| `amount` | unsignedBigInteger | minor unit |
| `currency` | char(3) | |
| `status` | string(32) | default `pending`; cast to `RefundStatus` |
| `reason` | text nullable | |
| `idempotency_key` | string | unique |
| `processed_at` | timestamp nullable | terminal-state timestamp (`succeeded`, `failed`, `cancelled`) |
| `deleted_at` | timestamp nullable | soft delete |
| `created_at`, `updated_at` | timestamps | |

- Indexes: (`payment_id`, `status`) for refund totals/status queries; `payment_attempt_id` for attempt lookups.
- Model: `App\Models\Refund`, enum cast for `status`, integer cast for `amount`, datetime cast for `processed_at`, uses `HasUlids` and `SoftDeletes`.
- Relationships: `payment()` belongs to `Payment`; `paymentAttempt()` belongs to `PaymentAttempt`; `webhookEvents()` has many `WebhookEvent`.

### 3.9 `webhook_events`

Purpose: a verified incoming provider notification, not a payment or refund itself.

| Column | Type | Notes |
|---|---|---|
| `id` | ULID PK | |
| `gateway_id` | ULID FK | references `payment_gateways.id`, `restrictOnDelete()` |
| `event_id` | string | provider event identifier |
| `event_type` | string | provider's original event type |
| `payment_attempt_id` | ULID FK nullable | references `payment_attempts.id`, `restrictOnDelete()` |
| `refund_id` | ULID FK nullable | references `refunds.id`, `restrictOnDelete()` |
| `payload` | json | sanitized provider payload; hidden |
| `status` | string(32) | default `pending`; cast to `WebhookEventStatus` |
| `attempts` | unsignedInteger | default 0 |
| `processed_at` | timestamp nullable | |
| `last_error` | text nullable | safe error summary |
| `deleted_at` | timestamp nullable | soft delete |
| `created_at`, `updated_at` | timestamps | |

- Unique: (`gateway_id`, `event_id`) for deduplication.
- Index: (`status`, `created_at`).
- Model: `App\Models\WebhookEvent`, enum cast for `status`, array cast for `payload`, integer cast for `attempts`, datetime cast for `processed_at`, hidden `payload`, fillable includes `refund_id`, uses `HasUlids` and `SoftDeletes`.
- Relationships: `gateway()` belongs to `PaymentGateway`; `paymentAttempt()` belongs to `PaymentAttempt`; `refund()` belongs to `Refund`.

### 3.10 `notifications`

Purpose: ordinary Laravel database notifications for user-facing application messages. **Not** for payment gateway webhooks.

| Column | Type | Notes |
|---|---|---|
| `id` | `char(26)` PK, not null | ULID primary key generated by the ULID-aware database channel |
| `type` | `varchar(255)`, not null | notification class / database type |
| `notifiable_type` | `varchar(255)`, not null | polymorphic type |
| `notifiable_id` | `char(26)`, not null | polymorphic ULID key |
| `data` | `json`, not null | notification payload |
| `read_at` | `timestamp`, nullable | read timestamp |
| `created_at` | `timestamp`, nullable | creation timestamp |
| `updated_at` | `timestamp`, nullable | last update timestamp |
| `deleted_at` | `timestamp`, nullable | soft-delete timestamp |

- Primary key: unique index on `id`.
- Composite index: non-unique B-tree index `notifications_notifiable_type_notifiable_id_index` on (`notifiable_type`, `notifiable_id`) created by `ulidMorphs('notifiable')`.
- No foreign keys, check constraints, or triggers; the polymorphic pair is intentionally not unique.
- Uses Laravel's built-in `DatabaseNotification` model, `Notifiable` trait on `User`, and `database` channel.
- No custom notification engine or notification enum.
- Notifications are soft-deleted for the user-facing trash flow and are not tied to webhook processing.
- The `deleted_at` column is defined directly in `2026_12_20_202018_create_notifications_table.php`; there is no separate add-deleted-at migration or compatibility migration. Existing databases created before this consolidation must have `deleted_at` added manually (or be re-migrated from scratch) before notification trash features are used.

## 4. Relationship Overview

- `User` 1—N `Order` (restrict user permanent deletion; users are soft-deleted by default).
- `User` 1—N `Product` as creator via `created_by` (restrict user permanent deletion; users are soft-deleted by default); `Product::creator()` is the inverse and includes soft-deleted users.
- `Order` 1—N `OrderItem`; `OrderItem` N—1 `Order` (restrict order deletion).
- `Product` 1—N `OrderItem` (optional; product hard delete nulls `product_id`, soft delete preserves reference).
- `Order` 1—N `Payment`.
- `Payment` 1—N `PaymentAttempt`.
- `Payment` 1—N `Refund`.
- `PaymentAttempt` 1—N `Refund`, 1—N `WebhookEvent`.
- `Refund` 1—N `WebhookEvent`.
- `PaymentGateway` 1—N `PaymentAttempt`, 1—N `WebhookEvent`.
- `User` 1—N `Notification` (polymorphic, ULID-compatible).
- `User` 1—N Sanctum `PersonalAccessToken` (polymorphic, ULID-compatible).

## 5. Payment Lifecycle and Attempt Rules

1. An order is created as `pending` with order items and a total.
2. A logical `Payment` (`pending`) is created for the order amount/currency.
3. A `PaymentAttempt` (`pending` → `processing` → terminal) is created through an active gateway adapter. `attempt_number` is sequential per payment and generated safely under concurrency. `idempotency_key` prevents duplicate initiation.
4. A failed attempt does not automatically make the order failed. Retrying may reuse the same Payment with a new PaymentAttempt, including switching gateways.
5. A timeout or uncertain result must remain uncertain/`processing` and be reconciled before another attempt is created.
6. Never charge again after a successful payment.
7. A new Payment may be created only when a prior Payment expired without useful attempts, per business rules.
8. Verified success sets attempt/payment success, `paid_at`, and order `paid` atomically.
9. Payment statuses also support `cancelled`, `expired`, `partially_refunded`, and `refunded` as the lifecycle progresses.
10. Attempt request/response data is sanitized; secrets and sensitive payment/card data are never stored.
11. Verified transitions are centralized in `App\Services\Payments\PaymentLifecycleService`. Success applies only to a non-terminal attempt on a pending payment/order; failure and expiry apply only to pending/processing attempts and never overwrite a succeeded/refunded payment or paid order.
12. Checkout return and cancel URLs never mutate financial records; return outcomes are derived from persisted state. A cancelled return leaves the active attempt reusable; retrying after failed/expired creates a new sequential attempt under the same Payment.
13. An unpaid `checkout.session.completed` webhook keeps attempt/payment `processing` and leaves attempt `completed_at` and order `paid_at` null. Out-of-order or late provider events cannot downgrade terminal states.
14. Disabled gateways still process verified webhooks for existing attempts; they only block new attempts.

## 6. Refund Lifecycle and Rules

1. Refunds are created in `pending` with a unique `idempotency_key`.
2. `payment_attempt_id` is required and must reference a `succeeded` attempt belonging to the same Payment.
3. Refunds use the original payment provider and stored provider reference.
4. Both partial and full refunds are supported; multiple Refund rows may belong to one Payment.
5. Under a transaction and appropriate locks, server-side validation ensures the sum of successful and in-progress refunds does not exceed the original paid amount.
6. Provider acceptance is not success; the refund moves to `processing` and only becomes `succeeded` after final confirmation or a verified status.
7. Terminal states are `succeeded`, `failed`, and `cancelled`; `processed_at` records when that terminal state is reached.
8. Completed refunds update the Payment and relevant Order to `partially_refunded` or `refunded`.

## 7. Webhook Processing, Retries, and Deduplication

1. Receive payload, verify provider signature in the adapter before trusting/processing, and sanitize stored payload data.
2. Store/upsert by unique (`gateway_id`, `event_id`). Duplicate deliveries must not create duplicate effects.
3. An event may reference a `payment_attempt_id`, a `refund_id`, or neither — never both. Unmatched events are preserved for later reconciliation.
4. Processing statuses: `pending` → `processing` → `processed`, or `failed`/`ignored`. `attempts` counts processing tries; `last_error` stores a safe summary.
5. Queued jobs may retry processing safely and idempotently.
6. Out-of-order or duplicate events must not revert a successful payment or refund to an older state.
7. Disabling a gateway does not prevent receiving/processing its existing webhooks.
8. A verified webhook that marks an attempt/payment failed or expired dispatches the corresponding customer notification after the state transaction completes; the same event redelivery does not repeat state changes or notifications.

## 8. Webhook Events vs Notifications

| Aspect | `webhook_events` | `notifications` |
|---|---|---|
| Source | External payment provider callback | Application code |
| Purpose | Provider event intake, verification, reconciliation | User-facing application messages |
| Primary key | ULID | ULID |
| Subject | Gateway, optional attempt/refund | Polymorphic notifiable (e.g. User) |
| Deduplication | Unique (`gateway_id`, `event_id`) | None required |
| Processing | Status, attempts, retries, payload | Laravel `read_at`, `data` |
| Soft deletes | Yes | Yes |

Every webhook does not automatically create a user notification. Notifications are generated intentionally for meaningful events such as payment success, failure, or expiry. Payment notifications use `PaymentSucceededNotification`, `PaymentFailedNotification`, and `PaymentExpiredNotification`, are dispatched only after verified state commits, are deduplicated per payment/type, and record safe payment/order references. Notification delivery failures are logged without reverting payment state. Admin payment details show only persisted notification records and do not claim queued email delivery has completed.

## 9. Currency and Money Rules

- Store all amounts as `unsignedBigInteger` minor units; never use floating point.
- Currency code is `char(3)` and follows `config/payment.php` supported currencies (`USD`, `SAR`, `YER`); default is `USD`.
- Not all currencies have two decimal places; provider adapters handle any provider-specific representation/conversion.
- Do not accept arbitrary client-supplied currency codes.
- Order items inherit order currency; no item currency column.
