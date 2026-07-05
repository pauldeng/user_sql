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

namespace Tests\UserSQL\Backend;

use OCA\UserSQL\Backend\UserBackend;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * ILimitAwareCountUsersBackend::countUsers(int $limit) must cache the FULL
 * count and cap only the returned value — never re-query, never cache a capped
 * value. UserBackend needs the Nextcloud OCP base classes to load, so this
 * runs in the Nextcloud container (skipped on a bare CLI).
 */
class CountUsersTest extends TestCase
{
    protected function setUp(): void
    {
        if (!interface_exists(\OCP\User\Backend\ILimitAwareCountUsersBackend::class)) {
            $this->markTestSkipped('Needs Nextcloud OCP classes; run inside the Nextcloud container.');
        }
    }

    private function backend(object $cache, object $repo): UserBackend
    {
        // Skip the 9-argument constructor (and initActions()); inject only the
        // two collaborators countUsers() touches.
        $ref = new ReflectionClass(UserBackend::class);
        $backend = $ref->newInstanceWithoutConstructor();
        $logger = new class {
            public function debug($m, $c = []): void {}
        };
        // ReflectionProperty on private members needs no setAccessible() since PHP 8.1.
        foreach (['cache' => $cache, 'userRepository' => $repo, 'logger' => $logger, 'appName' => 'user_sql'] as $name => $value) {
            $ref->getProperty($name)->setValue($backend, $value);
        }
        return $backend;
    }

    public function testCachesFullCountCapsAtReadAndNeverRequeries()
    {
        $cache = new class {
            public array $store = [];
            public function get($key) { return $this->store[$key] ?? null; }
            public function set($key, $value): void { $this->store[$key] = $value; }
        };
        $repo = new class {
            public int $calls = 0;
            public function countAll($search) { $this->calls++; return 42; }
        };
        $backend = $this->backend($cache, $repo);

        // First call caps the result but caches the full count.
        $this->assertSame(5, $backend->countUsers(5));
        $this->assertSame(1, $repo->calls);
        $this->assertSame(42, array_values($cache->store)[0]); // cached value is the full count

        // Later calls read the cache (no re-query) and cap independently.
        $this->assertSame(42, $backend->countUsers(0));   // 0 = no cap
        $this->assertSame(42, $backend->countUsers(100)); // cap above count
        $this->assertSame(10, $backend->countUsers(10));
        $this->assertSame(1, $repo->calls);
    }

    public function testReturnsZeroWhenRepositoryFails()
    {
        $cache = new class {
            public function get($key) { return null; }
            public function set($key, $value): void {}
        };
        $repo = new class {
            public function countAll($search) { return false; }
        };
        $this->assertSame(0, $this->backend($cache, $repo)->countUsers(0));
    }
}
