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

use OCA\UserSQL\Crypto\Phpass;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * Standalone tests for the WordPress 6.8 "$wp$" branch added to the generic
 * "Portable PHP password" (Phpass) algorithm.
 */
class PhpassWordPressHashTest extends TestCase
{
    /** @var Phpass */
    private $crypto;

    protected function setUp(): void
    {
        $this->crypto = new Phpass($this->createStub(IL10N::class));
    }

    public function testWpBcryptHash()
    {
        // Phpass verifies the raw password (no addslashes/trim transform).
        $hash = '$wp' . password_hash(
            base64_encode(hash_hmac('sha384', 'password', 'wp-sha384', true)),
            PASSWORD_BCRYPT
        );
        $this->assertTrue($this->crypto->checkPassword('password', $hash));
        $this->assertFalse($this->crypto->checkPassword('wrong', $hash));
    }

    public function testLegacyPhpassStillWorks()
    {
        $hash = "\$P\$BxrwraqNTi4as0EI.IpiA/K.muk9ke/";
        $this->assertTrue($this->crypto->checkPassword('password', $hash));
    }

    /**
     * Phpass only understands "$P$"/"$wp$". A legacy md5 or bare bcrypt hash
     * must fail authentication, not raise a TypeError from hash_equals(null).
     */
    public function testUnsupportedHashesReturnFalseWithoutError()
    {
        $this->assertFalse($this->crypto->checkPassword('password', md5('password')));
        $this->assertFalse(
            $this->crypto->checkPassword('password', password_hash('password', PASSWORD_BCRYPT))
        );
    }
}
