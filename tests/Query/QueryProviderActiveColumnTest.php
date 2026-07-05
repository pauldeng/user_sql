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

namespace Tests\UserSQL\Query;

use OCA\UserSQL\Constant\DB;
use OCA\UserSQL\Constant\Opt;
use OCA\UserSQL\Constant\Query;
use OCA\UserSQL\Crypto\WordPressPrivateContent;
use OCA\UserSQL\Properties;
use OCA\UserSQL\Query\QueryProvider;
use PHPUnit\Framework\TestCase;

/**
 * The active-column SELECT expression must become "= 1" for the PrivateContent
 * algorithm (status 1=active / 2=disabled / 3=pending) and keep the plain
 * boolean/reverse behaviour otherwise. Standalone (Properties subclass; no
 * Nextcloud harness).
 */
class QueryProviderActiveColumnTest extends TestCase
{
    private function activeExpression(string $cryptoClass, bool $reverse): string
    {
        $props = new class([
            DB::USER_TABLE            => 'wp_pc_users',
            DB::USER_UID_COLUMN       => 'username',
            DB::USER_USERNAME_COLUMN  => 'username',
            DB::USER_NAME_COLUMN      => 'name',
            DB::USER_ACTIVE_COLUMN    => 'status',
            Opt::CRYPTO_CLASS         => $cryptoClass,
            Opt::REVERSE_ACTIVE       => $reverse,
        ]) extends Properties {
            private array $vals;
            public function __construct(array $vals) { $this->vals = $vals; }
            public function offsetExists(mixed $offset): bool { return isset($this->vals[$offset]); }
            public function offsetGet(mixed $offset): mixed { return $this->vals[$offset] ?? null; }
            public function offsetSet(mixed $offset, mixed $value): void { $this->vals[$offset] = $value; }
            public function offsetUnset(mixed $offset): void { unset($this->vals[$offset]); }
        };

        $query = (new QueryProvider($props))[Query::FIND_USER_BY_UID];
        // Grab the "<expr> AS active" term ([^,]+? cannot cross a column comma).
        $this->assertMatchesRegularExpression('/[^,]+? AS active/', $query);
        preg_match('/([^,]+?) AS active/', $query, $m);
        return trim($m[1]);
    }

    public function testPrivateContentForcesEqualsOne()
    {
        $this->assertSame(
            '(u.status = 1)',
            $this->activeExpression(WordPressPrivateContent::class, false)
        );
    }

    public function testPrivateContentIgnoresReverseActive()
    {
        $this->assertSame(
            '(u.status = 1)',
            $this->activeExpression(WordPressPrivateContent::class, true)
        );
    }

    public function testPlainAlgorithmUsesBooleanColumn()
    {
        $this->assertSame(
            'u.status',
            $this->activeExpression(\OCA\UserSQL\Crypto\Phpass::class, false)
        );
    }

    public function testPlainAlgorithmHonoursReverseActive()
    {
        $this->assertSame(
            'NOT u.status',
            $this->activeExpression(\OCA\UserSQL\Crypto\Phpass::class, true)
        );
    }
}
