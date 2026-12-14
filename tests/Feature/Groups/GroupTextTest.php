<?php

namespace Tests\Feature\Groups;

use App\Models\GroupMembership;
use App\Models\Report;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

/** The text the server writes about Groups and a person's account is kept in lang/, not in the code. */
class GroupTextTest extends TestCase
{
    /** @return array<string, string> source by path, for the code a member of a group meets */
    private function sources(): array
    {
        $files = [
            ...File::allFiles(app_path('Http/Controllers/Groups')),
            ...File::allFiles(app_path('Support/Groups')),
            ...File::allFiles(app_path('Support/Account')),
            app_path('Http/Controllers/Settings/ProfileController.php'),
        ];
        foreach (['GroupInvitationMail', 'GroupSignupConfirmation', 'GroupAccountExists', 'ConfirmNewEmail', 'EmailInUse', 'EmailChangeRequested', 'GroupEventMail', 'GroupMessageMail'] as $mail) {
            $files[] = app_path("Notifications/{$mail}.php");
        }

        return collect($files)->mapWithKeys(fn ($file) => [(string) $file => File::get((string) $file)])->all();
    }

    public function test_every_key_the_code_names_exists(): void
    {
        $missing = [];
        $named = 0;
        foreach (File::allFiles(app_path()) as $file) {
            preg_match_all("/__\\('((?:groups|account|pictures)\\.[a-z0-9_.]+)'/", $file->getContents(), $found);
            foreach ($found[1] as $key) {
                $named++;
                if (! str_ends_with($key, '.') && ! Lang::has($key)) {
                    $missing[] = $key;
                }
            }
        }

        $this->assertSame([], $missing);
        $this->assertGreaterThan(60, $named);
    }

    public function test_every_role_category_and_status_has_a_name(): void
    {
        foreach (GroupMembership::ROLES as $role) {
            $this->assertTrue(Lang::has("groups.role.{$role}"), $role);
        }
        foreach (Report::CATEGORIES as $category) {
            $this->assertTrue(Lang::has("groups.category.{$category}"), $category);
        }
        foreach (Report::STATUSES as $status) {
            $this->assertTrue(Lang::has("groups.report_status.{$status}"), $status);
        }
    }

    public function test_no_message_or_email_line_is_written_into_the_code(): void
    {
        $written = [];
        foreach ($this->sources() as $path => $source) {
            preg_match_all("/(?:with|flash)\\('(?:success|error)',\\s*['\"].*|->(?:subject|greeting|line|action|salutation)\\(['\"].*|withMessages\\(\\[[^\\]]*=>\\s*['\"].*/", $source, $found);
            foreach ($found[0] as $line) {
                $written[] = basename($path).': '.$line;
            }
        }

        $this->assertSame([], $written);
    }
}
