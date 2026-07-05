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

namespace OCA\UserSQL\Crypto;

/**
 * Verify passwords stored by the WordPress "PrivateContent" plugin.
 *
 * PrivateContent (>= v7) hashes with WordPress' wp_hash_password(), so stored
 * values are current bcrypt "$wp$..." hashes (WordPress >= 6.8) or legacy
 * phpass "$P$..." hashes. This mirrors wp_check_password()'s default branches.
 *
 * PrivateContent slashes the plaintext before hashing (addslashes, after the
 * form validator trims/sanitises), so the same transform is applied here.
 * Verified with PrivateContent 9.10.0. Generation is unsupported (passwords
 * change on the WordPress side); getPasswordHash() returns false.
 */
class WordPressPrivateContent extends Phpass
{
    /**
     * @inheritdoc
     */
    public function checkPassword($password, $dbHash, $salt = null)
    {
        $password = addslashes(trim((string)$password));

        // Same branch order as WordPress wp_check_password(): md5 by hash
        // length first, then the bcrypt length guard, then the prefixes.
        if (strlen($dbHash) <= 32) {
            return hash_equals($dbHash, md5($password));
        }
        if (strlen($password) > 4096) {
            return false;
        }
        if (str_starts_with($dbHash, '$wp')) {
            $wpHash = base64_encode(
                hash_hmac('sha384', $password, 'wp-sha384', true)
            );
            return password_verify($wpHash, substr($dbHash, 3));
        }
        if (str_starts_with($dbHash, '$P$')) {
            return hash_equals($dbHash, (string)$this->crypt($password, $dbHash));
        }
        return password_verify($password, $dbHash);
    }

    /**
     * @inheritdoc
     */
    public function getPasswordHash($password, $salt = null)
    {
        // ponytail: generation intentionally unsupported; WordPress/PrivateContent
        // owns password changes. setPassword() aborts on a false hash.
        return false;
    }

    /**
     * @inheritdoc
     */
    public function configuration()
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    protected function getAlgorithmName()
    {
        return "WordPress (PrivateContent)";
    }
}
