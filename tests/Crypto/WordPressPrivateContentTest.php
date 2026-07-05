<?php
/**
 * Nextcloud - user_sql
 *
 * @copyright 2018 Marcin Łojewski <dev@mlojewski.me>
 * @author    Marcin Łojewski <dev@mlojewski.me>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

namespace Tests\UserSQL\Crypto;

use OCA\UserSQL\Crypto\WordPressPrivateContent;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * Standalone unit tests for the PrivateContent/WordPress password verifier.
 * Run with tests/bootstrap-standalone.php (no Nextcloud harness required).
 */
class WordPressPrivateContentTest extends TestCase
{
    /** @var WordPressPrivateContent */
    private $crypto;

    protected function setUp(): void
    {
        $this->crypto = new WordPressPrivateContent($this->createStub(IL10N::class));
    }

    /** Build a WordPress >= 6.8 "$wp$" hash of an already-transformed plaintext. */
    private static function wpHash(string $transformed): string
    {
        return '$wp' . password_hash(
            base64_encode(hash_hmac('sha384', $transformed, 'wp-sha384', true)),
            PASSWORD_BCRYPT
        );
    }

    public function testWpBcryptValid()
    {
        $hash = self::wpHash('password');
        $this->assertTrue($this->crypto->checkPassword('password', $hash));
    }

    public function testWpBcryptWrongPassword()
    {
        $hash = self::wpHash('password');
        $this->assertFalse($this->crypto->checkPassword('wrong', $hash));
    }

    public function testTrimsSurroundingWhitespace()
    {
        // PrivateContent trims/sanitises before hashing.
        $hash = self::wpHash('password');
        $this->assertTrue($this->crypto->checkPassword('  password  ', $hash));
    }

    public function testQuotedAndBackslashedPassword()
    {
        // PrivateContent addslashes() the plaintext before wp_hash_password().
        $plain = 'a"b\\c\'d';
        $hash = self::wpHash(addslashes($plain));
        $this->assertTrue($this->crypto->checkPassword($plain, $hash));
    }

    public function testLegacyPhpassHash()
    {
        // "$P$..." hash of "password" (from PhpassTest); PrivateContent rows
        // created before WordPress 6.8 still carry these.
        $hash = "\$P\$BxrwraqNTi4as0EI.IpiA/K.muk9ke/";
        $this->assertTrue($this->crypto->checkPassword('password', $hash));
        $this->assertFalse($this->crypto->checkPassword('wrong', $hash));
    }

    public function testLegacyMd5Hash()
    {
        $hash = md5('password');
        $this->assertTrue($this->crypto->checkPassword('password', $hash));
        $this->assertFalse($this->crypto->checkPassword('wrong', $hash));
    }

    public function testOversizedPasswordRejected()
    {
        $hash = self::wpHash('password');
        $this->assertFalse(
            $this->crypto->checkPassword(str_repeat('a', 5000), $hash)
        );
    }

    public function testPasswordGenerationRefused()
    {
        $this->assertFalse($this->crypto->getPasswordHash('password'));
    }

    /**
     * wp_check_password() checks the md5 branch (by hash length) before the
     * >4096-byte guard, so a long password against an md5 hash still verifies.
     */
    public function testMd5BranchTakesPrecedenceOverLengthGuard()
    {
        $long = str_repeat('a', 5000);
        $this->assertTrue($this->crypto->checkPassword($long, md5($long)));
    }
}
