# Submission: Bug Hunt

Fill this in and include it with your solution.

## Time & tools

- Start time: 2026-08-21 10:57 WAT
- End time: 2026-08-21 11:19 WAT
- Tools/resources you used (docs, Stack Overflow, an AI assistant, etc., name them
  plainly; this is informational, not a trick question): OpenAI Codex, the challenge
  README, the existing PHPUnit tests, and the Laravel framework source included in the
  project.
- If you used an AI tool, roughly how did you use it (e.g. "asked it to explain a
  stack trace", "generated a first draft and rewrote most of it", "wrote it myself and
  asked it to review"): I used Codex to inspect the failing tests, identify the
  idempotency and transaction bugs, implement and format the fix, and run both the
  focused and complete test suites.

## Debrief

Answer these about the code you're submitting, not in the abstract.

1. Walk through what happens, step by step, when `fund()` is called twice in immediate
   succession with the same `reference`, using your fixed code.

   On the first call, the service validates the positive amount and wallet, finds no
   existing funding, and starts a transaction. It locks the wallet, checks the reference
   again, creates the funding record, increments the wallet balance, and schedules one
   receipt job after commit. On the second sequential call, the initial reference lookup
   finds the record created by the first call. It immediately returns a result built
   from that funding and its original wallet without incrementing the balance or
   dispatching another receipt.

2. The unique constraint on `reference` is a safety net for true concurrent requests,
   not just sequential retries. Given your implementation, is there a scenario where
   two near-simultaneous requests would still cause one of them to receive a raw 500
   error instead of a graceful "already processed" response? If so, what would you
   change to close that gap?

   The handled unique-reference race should not produce a raw 500. If both requests pass
   the application checks, the database accepts only one insert. Laravel raises a
   `UniqueConstraintViolationException` for the losing insert, its transaction rolls
   back, and the catch block loads and returns the winning record. Other database
   failures are deliberately not treated as duplicates and may still become server
   errors. In production I would add a small bounded retry for the post-conflict lookup
   if the database topology could delay visibility of the winning commit, plus an
   integration test using the production database engine and separate connections.

3. Without running it, what does
   `test_rolls_back_the_wallet_balance_if_the_funding_record_fails_to_persist` actually
   simulate, and why does it use a model event hook instead of a real network or
   database failure?

   The test registers a `WalletFunding::creating` hook that throws a `RuntimeException`
   only for the `force-failure` reference. This simulates funding-record persistence
   failing during the transaction and verifies that the wallet balance remains 1000 and
   no funding row is stored. A model hook makes the failure deterministic, fast, and
   isolated at the required point; a real network or database outage would be slower,
   environment-dependent, and could fail before or after the operation being tested.
