---
description: Lint and run the user_sql standalone tests (crypto, query, countUsers)
allowed-tools: Bash
---

Verify the `user_sql` changes. Do this in order and report a concise pass/fail summary:

1. **Lint** every PHP file under `lib/ appinfo/ templates/ tests/` with `php -l`
   (PHP 8.5). Report only errors.

2. **Standalone unit tests.** These need PHP >= 8.4 and a PHPUnit 13 PHAR
   (download to a scratch/temp dir, do not commit it):
   ```
   php phpunit.phar --bootstrap tests/bootstrap-standalone.php \
     tests/Crypto/WordPressPrivateContentTest.php \
     tests/Crypto/PhpassWordPressHashTest.php \
     tests/Query/QueryProviderActiveColumnTest.php \
     tests/Backend/CountUsersTest.php
   ```
   - `CountUsersTest` loads `UserBackend`, which needs the Nextcloud OCP base
     classes. It **runs** when the app sits inside a Nextcloud tree (the
     bootstrap pulls in `../../../lib/composer/autoload.php`) and **skips**
     cleanly on a bare checkout. A skip there is expected, not a failure.

3. Remember: `php -l` does **not** catch interface-signature mismatches. For any
   change to `UserBackend`/`GroupBackend` or `info.xml`, the real check is
   enabling the app in a live Nextcloud 34 container (see the end-to-end setup)
   and confirming Basic-auth `PROPFIND` returns 207 for a valid user, 401 for
   wrong/disabled/pending.

$ARGUMENTS
