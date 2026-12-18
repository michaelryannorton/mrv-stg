<?php

namespace Tests\Feature\Groups;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * SQLite ignores the length of a string column and MySQL does not, so a kind longer than the column passes every
 * local test and fails on the server (staging, 2026-12-18). The column is 32 characters (migration 2026_12_18_000001).
 */
class GroupNoticeKindLengthTest extends TestCase
{
    #[Test]
    public function every_kind_of_group_notice_fits_the_kind_column(): void
    {
        $source = file_get_contents(app_path('Support/Groups/GroupNotices.php'));
        preg_match_all("/'kind' => '([a-z_]+)'/", $source, $literals);
        preg_match_all("/when '([a-z_]+)' then/", $source, $ordered);
        $kinds = array_unique([...$literals[1], ...$ordered[1]]);

        $this->assertContains('application_received', $kinds);
        $this->assertContains('application_approved', $kinds);
        $this->assertContains('application_declined', $kinds);
        foreach ($kinds as $kind) {
            $this->assertLessThanOrEqual(32, strlen($kind), $kind);
        }
    }
}
