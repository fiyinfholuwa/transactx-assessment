# Submission: App Completion

Fill this in and include it with your solution.

## Time & tools

- Start time:2026-08-21 10:05 WAT 
- End time: 2026-08-21 10:57 WAT
- Tools/resources you used (docs, Stack Overflow, an AI assistant, etc., name them
  plainly; this is informational, not a trick question): OpenAI Codex, the challenge
  README, and the existing PHPUnit test suite.
- If you used an AI tool, roughly how did you use it (e.g. "asked it to explain
  `lockForUpdate`", "generated a first draft and rewrote most of it", "wrote it myself
  and asked it to review"): I used Codex to review the starter code, implement the
  transfer service, explain `DomainException` and the expected error codes, format the
  code, and run the focused tests.

## Debrief

Answer these about the code you're submitting, not in the abstract.

1. Without running it, what does `test_rejects_transfer_from_a_suspended_wallet`
   expect your code to do, and which lines make that pass?

   It creates a suspended source wallet with enough money, attempts a transfer, and
   expects a `DomainException` whose error code is `WALLET_NOT_ACTIVE`. Lines 54-59 of
   `WalletTransferService.php` call `$fromWallet->isActive()` after loading and locking
   the wallets and throw that exact error code when the source wallet is not active.

2. Why did you lock wallet rows in the order you chose? What would you observe in
   production if you'd locked them in request order (`from_wallet_id` then
   `to_wallet_id`) instead?

   I query and lock both wallets in ascending wallet-ID order on lines 33-38. This gives
   every transfer involving the same pair of wallets the same lock-acquisition order,
   regardless of transfer direction. If rows were locked in request order, an A-to-B
   transfer could lock A while a concurrent B-to-A transfer locked B. Each transaction
   could then wait for the row held by the other, producing database deadlocks,
   rollbacks, and intermittent failed requests under concurrency.

3. Suppose `WalletTransfer::create()` threw an exception right after you'd already
   debited the source wallet, but `DB::transaction()` wasn't there to wrap the whole
   operation. What state would the database be left in? None of the automated tests
   force this failure directly. Why not, and how would you test for it if you had
   more time?

   Without the transaction, the source debit and destination credit could already be
   persisted while no `wallet_transfers` record existed. The database would contain
   changed balances without the audit record that explains them; if only the source
   save had completed, money would also disappear from the system. The current tests
   exercise normal success and validation failures but do not inject a persistence
   failure at that exact point. With more time, I would force transfer creation to fail
   after both wallet saves, catch the exception, and assert that both wallet balances
   remain at their original values and that no transfer row exists. I would run the
   concurrency and locking tests against the same production database engine because
   the in-memory SQLite test database does not enforce real row-level locks.
