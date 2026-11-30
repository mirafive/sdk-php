# Changelog

## 2.3.1 — 2026-11-30

### Added

- `AGENT_GUIDE.md`: the setup in order and the rules for AI coding assistants, shipped in the
  package. The README's section "For AI coding assistants" is the same text, written from the
  guide by `composer guide`.

## 2.3.0 (2026-11-30)

### Added

- Order details on `revenue()`: `tax`, `shipping`, `discount` and `items` (product, variant,
  quantity, price), checked exactly as the ingest checks them. A broken detail is reported and the
  order details are dropped; the money is still sent. `tax` is no longer deprecated: it is the tax
  included in `amount`, which stays what the customer paid. `fee` stays deprecated.
- Custom external ids on `identify()`: `custom:` and a lowercase slug (`custom:hubspot`), at most
  10 per event.
- `ScriptTag::render()` takes `integrity` for a pinned release (with `crossorigin`), `consent:
  'shopify'`, and `onError`.
- `context.app.namespace`.
- `retract($eventId, $reason = null)` withdraws an event sent before, as `$retract`: a lead your
  CRM deleted or marked as spam. `$reason` is one of `Mira::RETRACT_REASONS` (`duplicate`, `spam`,
  `test`, `other`). Only a secret key may send it.

### Changed

- `ScriptTag` loads the web SDK's current major, `/sdk/v2/mira.js`, instead of the unversioned
  `/sdk/mira.js`.
- `ScriptTag::render()` never throws: a secret key, an unknown option or a bad host prints nothing
  and reports a `MiraError` with the reason `config` to `onError`, else `error_log()`.
- A host that is not an origin no longer throws `InvalidArgumentException` from the constructor:
  it is reported like a missing key, nothing is sent, and `checkConnection()`, `deliverPrepared()`
  and `deletePerson()` throw it as a `MiraError`.

### Fixed

- With a public key (`mira_pk_…`) and a `handOff`, batches are no longer handed to the queue,
  where no worker could send them.
- `touchpoint()` keeps its own fields within the 64 properties: your properties make room for
  them, so the ingest never rejects the event for too many properties. Its fields are trimmed and
  cut to the ingest's limits.
- Event names over 120 characters or with control characters, ids over 200 characters (`userId`,
  `anonymousId`, `groupId`, `entryId`, `refundOf`, `product`, `subscription.id`) and amounts over
  10^15 are reported instead of being sent and rejected. Context strings are cut to the ingest's
  limits, and an IP address over 45 characters is dropped.
- Dropped external ids are reported.

## 2.2.1 — 2026-11-10

### Fixed

- `deletePerson` no longer chains the transport's exception, whose message can name the whole
  URL and so the user id, into the `MiraError` that ends up in your logs.
- `deletePerson` refuses the user ids `.` and `..`, which HTTP clients fold out of a URL path.

## 2.2.0 — 2026-11-10

### Added

- `deletePerson($userId)`: erases one person (GDPR Art. 17) with the secret key and returns a
  `PersonErasure` proof (`requestId`, rows `deleted` per table, `revenueKept`). Synchronous: it
  throws a `MiraError` (`retryable`, `reason`) instead of queueing. Idempotent, so retrying is safe.
  `RecordingTransport` answers it with an empty proof.

## 2.1.0 — 2026-11-09

### Deprecated

- `fee` and `tax` on `revenue()`. MIRA FIVE counts revenue as the customer paid it, VAT
  included, so they are no longer sent or checked. Passing them still works and does nothing;
  they are removed in 3.0.0.

## 2.0.0 — 2026-11-08

A rewrite for the MIRA FIVE platform. The 1.x SDK spoke the retired v1 collector protocol; 2.0
speaks the MIRA FIVE ingest and mirrors the Node SDK (`@mirafive/node`) method for method.

### New

- `group()` for B2B accounts, `revenue()` for the revenue ledger (integer minor units, `entryId`,
  `entryKind`, `fee`, `tax`, `refundOf`, `product`, subscriptions with their billing period), and
  `touchpoint()` for survey answers, offline contacts and redeemed codes.
- `identify()` takes `externalIds` (`stripe_customer`, `revenuecat_app_user`, `shopify_customer`,
  `shopware_customer`), so connectors link their money to the user.
- Per-event `consent` (default `not_applicable`) with the `Consent` helper, and `context` (`ip`,
  `userAgent`, `page`, `app`, `locale`, `timezone`, `location`).
- `Mira::eventIdFor()`: stable event ids from your own keys, byte-identical to the Node SDK.
- `with()`: a client that fills in the user, consent and context for every event.
- `checkConnection()` (asks `GET /v1/check`, sends no event), `ScriptTag::render()` for the browser SDK, and `Testing\MiraFake` with
  assertions.
- Every batch carries a `stream` and a `seq`, so MIRA can count lost batches.

### Changed

- The default host is `https://events.mirafive.io`; batches go to `POST /v1/batch` with at most
  100 events (was 1000) and about 500 kB.
- Keys are `mira_sk_…` (secret) and `mira_pk_…` (public). A public key in place of the secret key is
  refused with a clear message, and nothing is sent.
- Event methods never throw any more: invalid input is reported to `onError` (or the logger) and the
  event is dropped, like a delivery problem.
- The wire format is snake_case (`event`, `timestamp`, `user_id`, `anonymous_id`, …) with ISO 8601
  times; nested properties are flattened to dot keys up to depth 3.
- `MiraError` has `status`, `eventIds`, `retryable`, `retryAfterMs` and `reason` (the ingest's error
  code).
- Hand-off payloads are `{stream, seq, events}`; `sent_at` is added when the worker sends.

### Removed

- Collection modes (`Mode`, `consentless` and `full`): consent is now stamped per event.
- `send()`, idempotency keys, batch ids and `Receipt`: use `eventId` with `Mira::eventIdFor()` for
  facts that may be reported twice, and `flush()` to send now.
- `sessionId`: the MIRA server makes sessions.
- `$install_check`: use `checkConnection()`.
- The `payment_id` property: use `revenue(entryId: …)`.
- `mf_` keys and `collect.mirafive.io`.

### Migrating from 1.x

| 1.x                                                                                                 | 2.0                                                                              |
| --------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------- |
| `new Mira(key: 'mf_…', mode: Mode::Full)`                                                           | `new Mira(secretKey: 'mira_sk_…')` (or `MIRAFIVE_SECRET_KEY`)                    |
| `track('signup', userId: 'u1', properties: [...])`                                                  | `track(event: 'signup', userId: 'u1', properties: [...])`                        |
| `track('order paid', properties: ['revenue' => 49.0, 'currency' => 'EUR', 'payment_id' => 'in_1'])` | `revenue(amount: 4900, currency: 'EUR', entryId: 'stripe:in_1')`                 |
| `identify('u1', ['email' => …])`                                                                    | `identify(userId: 'u1', traits: ['email' => …])`                                 |
| `time: 1727430000000`                                                                               | `timestamp: 1727430000000` (or a `DateTimeInterface` or ISO string)              |
| `page: ['url' => …]`                                                                                | `context: ['page' => ['url' => …]]`                                              |
| `send($events, idempotencyKey: 'order-1')`                                                          | one call per event with `eventId: Mira::eventIdFor('order-1:…')`, then `flush()` |
| `Mode::Consentless`                                                                                 | `consent: Consent::denied()` on events from visitors without consent             |
| `catch (InvalidArgumentException)` around `track()`                                                 | `onError: fn (MiraError $e) => …`                                                |
