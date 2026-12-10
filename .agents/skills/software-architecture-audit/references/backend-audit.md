# Backend audit reference

Follow real execution paths, not directory labels. Start from process entry points and route registration, then trace handlers into business logic and persistence. Record route, method, authentication/authorization middleware, validation, request/response shape, side effects, transaction behavior, and error handling.

Inspect data models and migrations to establish what is actually persisted. Distinguish ORM models from API DTOs and database schema. Identify external calls, queues, scheduled jobs, and event handlers. Avoid printing secrets or real patient/customer data.

For each important flow, record exact file paths and symbols. If runtime behavior cannot be verified safely, state that the conclusion is static-code evidence only.
