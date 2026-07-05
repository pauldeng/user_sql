# Lessons learned — the NC 34 + WordPress PrivateContent port

A candid account of how this change actually went, for the next engineer or LLM
who extends `user_sql` or does a similar framework/auth port. `CLAUDE.md` is the
operational guide; this is the "what was hard and what I got wrong" companion.

## The task

Make PrivateContent (a WordPress plugin) users log into Nextcloud 34 via
`user_sql`. The app had stalled at NC 27 / PHP 8.0 and used APIs removed since.
So it was really two jobs: **modernise** to NC 34 / PHP 8.5, and **add** a
PrivateContent password verifier.

## What worked well

- **Reuse the ecosystem instead of hand-porting.** The riskiest part —
  ILogger→PSR-3, `app.php`→`IBootstrap`, DBAL 3/4, dozens of PHP 8.x strictness
  fixes — was already done, in production, by a fork (`renaudallard`, pinned tag
  `v4.7.4`) that sat directly on our exact `master` HEAD, so it fast-forwarded
  cleanly. We merged that and added only the PrivateContent-specific delta.
  Surveying the fork network first saved days of re-debugging.
- **Cherry-pick the small upstream fix.** WordPress 6.8 `$wp$` support was a
  6-line upstream PR (StalkR #201). No reason to reinvent it.
- **Prove it end to end.** The only real proof that a PrivateContent user logs
  in is: real WordPress hashing → real Nextcloud login. A disposable Docker
  stack (MariaDB + WordPress + Nextcloud, matching the target versions) did that.
  Every layer below (unit tests, lint) is necessary but not sufficient.

## Mistakes I made (and how they were caught)

The design was reviewed three times; each round caught real defects. That is the
lesson in itself — **an auth/crypto change needs adversarial review and a live
test, not just "the tests pass."**

1. **Trusted stale forks.** Old `*_wp_pvc_mod` branches implemented a bespoke
   PrivateContent hash. But PrivateContent has delegated to WordPress
   `wp_hash_password()` since v7 — that old code was dead. *Fix:* read the
   *current* plugin source, not what a years-old branch did.

2. **Claimed compatibility without tracing the storage pipeline.** I recommended
   the PrivateContent verifier for ordinary `wp_users` too. But PrivateContent
   `addslashes()` the plaintext before hashing and standard WordPress does not,
   so that verifier silently fails on passwords containing `'`, `"` or `\` in a
   plain `wp_users` table. *Fix:* trace exactly what bytes get hashed on both the
   store and login paths before asserting two systems are compatible.

3. **`php -l` gave false confidence.** I switched `UserBackend` to
   `ILimitAwareCountUsersBackend` but declared `countUsers()` with no return
   type. `php -l` passed. Nextcloud 34 **fatally** rejected it at load
   (`must be compatible with … : int|false`). *Lesson:* lint checks syntax, not
   interface compatibility — only loading the class in the real framework does.

4. **A password check that could throw.** `Phpass::checkPassword()` fell through
   to `hash_equals($dbHash, $this->crypt(...))`, and `crypt()` returns `null` for
   an unrecognised hash (legacy md5, bare bcrypt) → `TypeError`. A verifier must
   **return false**, never throw. *Fix:* guard the `null`.

5. **Didn't mirror the reference algorithm's order.** My verifier checked the
   >4096-byte guard before the md5 branch; `wp_check_password()` checks md5
   (by hash length) first. Unreachable in practice, but "mirrors wp_check_password"
   has to actually be true. *Fix:* copy the branch order exactly.

6. **Self-inflicted deprecation.** The `countUsers` test used
   `ReflectionProperty::setAccessible()`, deprecated in PHP 8.5. The test suite
   itself surfaced it. *Lesson:* run the tests on the *target* PHP, and read the
   deprecation output, don't just check the green count.

7. **`occ` silently no-opped.** While the `countUsers` fatal was live, every
   `occ config:app:set` exited non-zero and wrote nothing — I only noticed
   because the config list came back empty. *Lesson:* confirm the app actually
   loads before trusting a batch of CLI config writes.

8. **Test-data creation is its own minefield.** Creating PrivateContent users via
   WP-CLI needed: `--user=<admin>` (WordPress capability checks), `wp_slash()` on
   the data (`insert_user()` runs `wp_unslash` on `$_POST`), an explicit
   `check_psw` (or `$_POST` bleeds between loop iterations and the confirm field
   mismatches), and a pre-created `pg_user_categories` term. None of this is the
   app under test — but all of it blocks the e2e until right.

## Transferable principles

- **Lint ≠ load ≠ works.** Three different guarantees. For framework-coupled or
  interface-implementing code, only the running framework proves the second, and
  only e2e proves the third.
- **A verifier never throws.** On any unparseable input, return "no".
- **When you mirror an external algorithm, mirror it exactly** — same branches,
  same order, same input transform — and pin the exact reference version you read.
- **Understand the byte-level data flow before claiming compatibility.** "It's
  all WordPress hashes" hid a plugin-specific `addslashes` that changes the bytes.
- **Prefer merging a maintained fork over re-porting.** Then keep your own diff
  as small and specific as possible so review can focus on it.
- **Scale review effort to blast radius.** This is authentication: wrong-but-
  plausible code lets the wrong people in or the right people out. Adversarial
  review plus a real login test is proportionate, not paranoid.

## Test strategy chosen (and why)

- **Standalone unit tests** for pure logic (crypto branches, the query remap):
  no Nextcloud harness, so they run fast anywhere with a PHPUnit PHAR.
- **A framework-coupled test** (`CountUsersTest`) that needs the OCP base classes:
  it runs when the app is inside a Nextcloud tree and skips cleanly otherwise, so
  the standalone suite stays runnable on a bare checkout.
- **End-to-end in Docker** as the final proof of real login. Unit tests could all
  pass while the app fails to load in NC 34 (see mistake #3) — only e2e closes
  that gap.
