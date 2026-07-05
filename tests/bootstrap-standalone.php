<?php
/**
 * Standalone bootstrap for the crypto unit tests.
 *
 * The repository's other tests extend Nextcloud's Test\TestCase and need the
 * server test harness. The WordPress/PrivateContent crypto tests only touch
 * OCA\UserSQL\Crypto\* (pure PHP), so this bootstrap autoloads lib/ and, when
 * run outside a Nextcloud tree, declares a minimal OCP\IL10N stub — enough to
 * construct the algorithm classes.
 *
 * Run (PHP >= 8.4, e.g. PHPUnit 13):
 *   php phpunit.phar --bootstrap tests/bootstrap-standalone.php \
 *     tests/Crypto/WordPressPrivateContentTest.php \
 *     tests/Crypto/PhpassWordPressHashTest.php \
 *     tests/Query/QueryProviderActiveColumnTest.php
 */

spl_autoload_register(function ($class) {
    $prefix = 'OCA\\UserSQL\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = __DIR__ . '/../lib/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

// When the app is deployed inside a Nextcloud tree (custom_apps/<app>/), pull in
// the server autoloader so OCP classes are available (lets the framework-coupled
// tests run). Absent on a bare checkout, where those tests skip themselves.
$ncAutoload = __DIR__ . '/../../../lib/composer/autoload.php';
if (is_file($ncAutoload)) {
    require_once $ncAutoload;
}

if (!interface_exists('OCP\\IL10N')) {
    eval(
        'namespace OCP; interface IL10N {'
        . ' public function t(string $text, $parameters = []): string;'
        . ' public function n(string $text_singular, string $text_plural, int $count, array $parameters = []): string;'
        . ' public function l(string $type, $data, array $options = []);'
        . ' public function getLanguageCode(): string;'
        . ' public function getLocaleCode(): string;'
        . ' }'
    );
}
