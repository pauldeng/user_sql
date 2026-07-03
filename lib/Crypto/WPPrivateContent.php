<?php
/**
 * Nextcloud - user_sql
 *
 * @copyright 2018 Marcin Łojewski <dev@mlojewski.me>
 * @author    Paul Deng <paul.deng@freestyletechnology.com.au>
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

use OCP\IL10N;

/**
 * WordPress PrivateContent plugin hash implementation.
 *
 * This format is known to be used by the WP PrivateContent plugin v1.037.
 * The plugin stores the password as
 * base64(serialize([base64(password), md5(sha1(10091988 * strlen(password)))])).
 * The "salt" is derived from the password length only, so the hash is
 * deterministic and verification is a plain recompute-and-compare, which is
 * handled by AbstractAlgorithm::checkPassword().
 *
 * @author Paul Deng <paul.deng@freestyletechnology.com.au>
 */
class WPPrivateContent extends AbstractAlgorithm
{
    /**
     * The class constructor.
     *
     * @param IL10N $localization The localization service.
     */
    public function __construct(IL10N $localization)
    {
        parent::__construct($localization);
    }

    /**
     * @inheritdoc
     */
    public function getPasswordHash($password, $salt = null)
    {
        return base64_encode(
            serialize(
                array(
                    base64_encode($password),
                    md5(sha1(10091988 * strlen($password)))
                )
            )
        );
    }

    /**
     * @inheritdoc
     */
    protected function getAlgorithmName()
    {
        return "WP PrivateContent Plugin v1.037";
    }
}
