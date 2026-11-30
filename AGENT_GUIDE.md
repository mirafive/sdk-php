# mirafive/sdk-php: guide for coding agents

How to add MIRA FIVE to a PHP app with this version of `mirafive/sdk-php`: the setup in order, then
the rules that hold for every MIRA FIVE SDK. This is a server SDK; its only browser part is
`ScriptTag::render()`, which prints the browser SDK's script tag. Every option and the full API are
in this package's `README.md`.

**Setup, in this order**

1. **Install:** `composer require mirafive/sdk-php`. It needs PHP 8.3 or later. In Laravel use
   `mirafive/sdk-laravel`, in Symfony `mirafive/sdk-symfony` instead: they configure this client
   and flush after the response.
2. **Keys:** the secret key (`mira_sk_…`) is `MIRAFIVE_SECRET_KEY` in the server's environment, and
   the person puts it there: never ask for it in a conversation, and never write it into a
   template, a page, JavaScript or the repository. The public key (`mira_pk_…`) is
   `MIRAFIVE_PUBLIC_KEY` and is the only key a page may carry. The SDK refuses the wrong key in each
   place: a public key sends nothing, a secret key prints no tag. A host that MIRA FIVE's setup
   names is `MIRAFIVE_HOST` for the client and `host:` for the script tag; without one the
   default is right.
3. **Browser:** this package covers the server only. Print the browser SDK once in the layout's
   `<head>`: `echo MiraFive\ScriptTag::render(publicKey: getenv('MIRAFIVE_PUBLIC_KEY') ?: '')`.
   Page views, route changes, engagement, outbound clicks, downloads and form submits are sent from
   then on; write no code for them. Pass `nonce:` when the site has a CSP.
4. **Consent:** the script tag follows the site's consent banner by default (`consent: 'auto'`).
   Without consent it stores nothing on the device and still counts, so never load it behind
   consent yourself. A banner the site built itself calls
   `mira("consent", { analytics: true, marketing: false })` in the page, from its accept and
   decline handlers. On the server, events about your business (a paid invoice) keep the default
   `not_applicable`. For what a visitor did, pass what the banner recorded:
   `consent: Consent::analyticsOnly()`, `Consent::granted()`, `Consent::denied()` or
   `Consent::of(analytics: true, marketing: false)`. Never invent consent.
5. **Identify:** `$mira = new Mira();` reads the environment; keep one client per request or
   process. `$mira->identify(userId: (string) $user->id, traits: ['plan' => $user->plan])` when a
   user signs in or changes. The id is the app's own user id, never an email; email, name and phone
   go into the traits, which MIRA FIVE encrypts at rest.
6. **Events:** `$mira->track(event: 'report_exported', userId: 'user_42', properties: ['format' =>
   'csv'])` for what a person does that only the server sees. A result that must count exactly once
   (a sign-up, a lead, an order) gets a stable `eventId`, step 7. Which events count as conversions
   is set in MIRA FIVE, not in code.
7. **Revenue:** only from the server, one call per payment:
   `$mira->revenue(amount: 1999, currency: 'EUR', userId: 'user_42', entryId: 'stripe:in_123',
   eventId: Mira::eventIdFor('order:123:paid'))`. Refunds are negative amounts with
   `refundOf: 'stripe:in_123'`. A lead your CRM later drops is withdrawn with
   `$mira->retract(Mira::eventIdFor('lead:81'), 'spam')`.
8. **Check:** `$mira->checkConnection()` returns `'secret'` or throws a `MiraError` that says what
   to fix; it sends no event. Pass `onError: fn (MiraError $e) => error_log($e->getMessage())` to
   see every dropped event, and `ScriptTag::render(..., debug: true)` for the browser. MIRA FIVE
   then shows the source receiving: Sources in the dashboard, or `get_source_health` through MIRA
   FIVE's MCP server.

**Rules**

- **Money** is sent only from the server: integer minor units plus an ISO 4217 currency
  (`amount: 1999, currency: 'EUR'` is 19.99 EUR), never floats like `19.99`.
- **Count once:** give money an `entryId` from the payment provider (`stripe:in_123`), so the
  Stripe connector and retries do not double it. Give business events a stable id:
  `eventId: Mira::eventIdFor('order:123:paid')`. The same key gives the same id in every SDK.
- **Personal data** never goes into event names or properties.
- **Never block on analytics:** event methods return nothing and never throw. Do not wrap them in
  `try`, and do not call `flush()` after every event. A plain PHP request flushes when it ends; in
  a worker or daemon call `flush()` after each job and `shutdown()` before the process exits.
- **Server events and visitors:** pass the browser's `mira.anonymousId` to your server and set it
  as `anonymousId` on server events, so a purchase joins the visit and its source.
