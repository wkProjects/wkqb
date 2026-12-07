<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/** `bin/console cron:cleanup-sessions` (Wkqb\Command\CleanupSessionsCommand). */
final class CleanupSessionsTest extends WebTestCase
{
    public function testDeletesOnlyExpiredSessions(): void
    {
        TestDatabase::run('DELETE FROM `sessions`');
        TestDatabase::run("INSERT INTO `sessions` (`sess_id`, `sess_data`, `sess_lifetime`, `sess_time`) VALUES
            ('abgelaufen', '', UNIX_TIMESTAMP() - 1, UNIX_TIMESTAMP() - 1500), ('aktiv', '', UNIX_TIMESTAMP() + 600, UNIX_TIMESTAMP())");
        $this->assertStringContainsString('1 abgelaufene Sitzungen gelöscht', $this->runConsole('cron:cleanup-sessions'));
        $this->assertSame('aktiv', TestDatabase::value('SELECT GROUP_CONCAT(`sess_id`) FROM `sessions`'));
        TestDatabase::run('DELETE FROM `sessions`');
    }
}
