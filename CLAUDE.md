# CLAUDE.md — working on `user_sql`

Orientation for engineers and LLMs. Keep it accurate; fix it when it drifts.

## What this app is

A Nextcloud **user/group authentication backend** that reads users from an
*external* SQL database instead of Nextcloud's own tables. The admin maps table
and column names in the settings UI; passwords are verified by a pluggable
**hash algorithm**. It opens a *second* DB connection (separate from
Nextcloud's) to that external database.

This fork adds authentication against the WordPress **PrivateContent** plugin
(users in `<prefix>pc_users`, hashed by WordPress `wp_hash_password()`), targets
**Nextcloud 34** and **PHP 8.5**.

## Layout (only edit `user_sql/`)

- `lib/Backend/UserBackend.php`, `GroupBackend.php` — implement the `OCP\User\Backend\*` / `OCP\Group\Backend\*` interfaces. `checkPassword()` is the auth entry point.
- `lib/Crypto/*.php` — one class per hash algorithm, all implement `IPasswordAlgorithm` (via `AbstractAlgorithm`). **Auto-discovered** by a `glob()` in `templates/admin.php` — drop a new class in and it appears in the admin dropdown. No registry to edit.
- `lib/Query/QueryProvider.php` — builds every SQL string from the configured table/column names. `loadQueries()` is the whole story.
- `lib/Query/DataQuery.php` — runs those queries on the external connection (`OC\DB\ConnectionFactory`).
- `lib/Repository/*`, `lib/Model/*` — thin data access + row objects.
- `lib/AppInfo/Application.php` — `IBootstrap`; registers the backends in `boot()` **only when `isConfigured()`**.
- `appinfo/info.xml` — app version + `<nextcloud>`/`<php>` constraints.
- `tests/` — see below.

## The WordPress / PrivateContent integration (what to know)

- **`lib/Crypto/WordPressPrivateContent.php`** verifies PrivateContent hashes. PrivateContent (>= v7) calls WordPress `wp_hash_password()`, so hashes are `$wp$2y$…` bcrypt (WordPress >= 6.8), legacy phpass `$P$…`, or legacy md5. This class mirrors WordPress `wp_check_password()`'s branch order **and** applies PrivateContent's `addslashes(trim())` transform (PVC slashes the plaintext before hashing). Password generation is refused (`getPasswordHash()` returns `false`) — passwords change on the WordPress side.
- **Do not** offer `WordPressPrivateContent` for a plain `wp_users` table: the `addslashes` transform is PVC-specific and breaks quote/backslash passwords there. For plain `wp_users` use *Portable PHP password* (`Phpass`), which handles `$P$` and `$wp$` (but not legacy md5 / bare bcrypt).
- **`QueryProvider` active-column remap**: PrivateContent's `status` is `1=active / 2=disabled / 3=pending`. A plain truthy read would let 2 and 3 log in (the only enforcement is `UserBackend`'s loose `$user->active == false` check). So when the crypto class is `WordPressPrivateContent`, `QueryProvider` emits `(u.<col> = 1)` for the active column and ignores `reverse_active`.
- Recommended mapping: `uid = username`, `password = psw`, `active = status`, **leave the Disabled column empty** (mapping `status` there would emit `AND NOT u.status`, excluding everyone). Full config is in `README.md`.

## Testing

Two layers. Run both before claiming done.

1. **Standalone unit tests** (`tests/bootstrap-standalone.php`) — pure crypto/query logic, no Nextcloud harness. Needs PHP >= 8.4 + a PHPUnit 13 PHAR. The bootstrap autoloads `lib/`, stubs `OCP\IL10N`, and — when the app sits inside a Nextcloud tree — pulls in the server autoloader so framework-coupled tests (e.g. `CountUsersTest`) can run. On a bare checkout those skip themselves.
   ```
   php phpunit.phar --bootstrap tests/bootstrap-standalone.php \
     tests/Crypto/WordPressPrivateContentTest.php \
     tests/Crypto/PhpassWordPressHashTest.php \
     tests/Query/QueryProviderActiveColumnTest.php \
     tests/Backend/CountUsersTest.php
   ```
   (The repo's *other* tests extend Nextcloud's `Test\TestCase` and need the full server test harness.)
2. **End-to-end** — the only way to prove real login. Bring up MariaDB + WordPress + Nextcloud in Docker, create PrivateContent users through the plugin's own `insert_user()`, point `user_sql` at `wp_pc_users`, and assert Basic-auth `PROPFIND`s (207 valid, 401 wrong/disabled/pending). `php -l` never catches interface-signature mismatches — only the running server does. See `.claude/commands/`.

## Conventions & gotchas

- `php -l` checks **syntax only**. Interface incompatibilities (wrong return type on an overridden method) surface *only* when the class is loaded by Nextcloud. Always run the e2e or at least load the app in a real NC 34 container.
- A hash algorithm's `checkPassword()` must **never throw** — return `false` for hashes it can't parse. `Phpass::crypt()` can return `null`; guard before `hash_equals()`.
- To mirror an external verifier (WordPress, etc.), match its **branch order exactly** (e.g. `wp_check_password` checks the md5-by-length branch before the >4096-byte guard).
- New hash class = new file in `lib/Crypto/` implementing `IPasswordAlgorithm`, constructible with just `IL10N`. Override `getAlgorithmName()` (localised via `AbstractAlgorithm::getVisibleName()`), and `configuration()` (return `[]` if it needs no admin params).
- Uses some **private** `OC\…` classes (`OC\DB\ConnectionFactory`, `OC\DB\Connection`, `OC\User\LazyUser`). They're not public API; re-verify them on each Nextcloud major.
- Config is plain app-config keys (`db.*`, `opt.*` in `lib/Constant/`), settable with `occ config:app:set user_sql <key> --value=<v>`.

## Lessons from the NC 34 / PrivateContent port (don't relearn these)

> Fuller narrative — decisions, review rounds, and every mistake — in
> [`.claude/lessons-learned.md`](.claude/lessons-learned.md).


- **Verify current source, not old forks.** Earlier `*_wp_pvc_mod` branches implemented a bespoke PVC hash; PrivateContent has delegated to `wp_hash_password()` since v7. The old code was dead weight.
- **Understand the storage pipeline before claiming compatibility.** PrivateContent `addslashes()` the plaintext before hashing; standard WordPress does not. Getting this wrong silently breaks passwords containing `'`, `"`, `\`. Trace it end to end (`classes/users_manag.php`, `simple_form_validator.php`) — don't assume.
- **Lint ≠ load.** The `countUsers(): int|false` return-type mismatch passed `php -l` and only fatally surfaced when NC 34 loaded the class.
- **`occ` exits non-zero if the app fatals on boot**, so a batch of `config:app:set` calls can silently no-op. Check the app actually loads first.
- **Test-data creation via WP-CLI has traps**: run `wp eval-file` with `--user=<admin>` (capabilities), `wp_slash()` the data passed to `insert_user()` (it `wp_unslash`es `$_POST`), pass `check_psw` explicitly (avoid `$_POST` bleed between calls), and create a `pg_user_categories` term first (mandatory field).

## Never

- Modify the WordPress, PrivateContent, or Nextcloud server trees — only `user_sql/`.
- Commit without being asked; each commit needs human approval here.
- Add a dependency for something a few lines of core PHP handle.
