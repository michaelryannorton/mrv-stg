<?php

namespace Tests\Feature\Auth;

use App\Models\CommunityGroup;
use App\Models\GroupQuestion;
use App\Models\User;
use App\Support\Account\PersonalData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PersonalDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_column_that_points_at_a_person_is_in_the_file_or_listed_as_left_out(): void
    {
        $columns = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            foreach (Schema::getColumnListing($table) as $column) {
                if (preg_match('/(^|_)(user_id|by|actor_id|reporter_id|owner_id|author_id|blocker_id)$|^email$/', $column) === 1) {
                    $columns[] = "{$table}.{$column}";
                }
            }
        }
        $columns[] = 'users.id';
        $known = [...PersonalData::covered(), ...array_keys(PersonalData::LEFT_OUT)];

        $this->assertSame([], array_values(array_diff($columns, $known)));
        $this->assertSame([], array_values(array_diff($known, $columns)));
    }

    public function test_a_person_downloads_their_own_and_nobody_elses_after_their_password(): void
    {
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        Role::findOrCreate('resident');
        $group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        [$mine, $other] = [User::factory()->create(['name' => 'Mina Mine']), User::factory()->create(['name' => 'Otto Other'])];
        foreach ([$mine, $other] as $user) {
            $user->assignRole('resident');
        }
        $group->appoint($mine, 'member');
        GroupQuestion::create(['community_group_id' => $group->id, 'user_id' => $mine->id, 'body' => 'My own question']);
        GroupQuestion::create(['community_group_id' => $group->id, 'user_id' => $other->id, 'body' => 'Somebody elses question']);

        $this->actingAs($mine)->get('/settings/data')->assertRedirect('/settings/profile');
        $this->actingAs($mine)->post('/settings/data', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->actingAs($mine)->post('/settings/data', ['current_password' => 'password'])->assertSessionHasNoErrors();

        $response = $this->actingAs($mine)->get('/settings/data')->assertOk()->assertHeader('Content-Disposition');
        $data = json_decode($response->getContent(), true);
        $this->assertSame($mine->email, $data['account'][0]['email']);
        $this->assertSame('Walkers', $data['group_memberships'][0]['group']);
        $this->assertSame(['My own question'], array_column($data['questions_sent'], 'body'));
        foreach (['Otto Other', $other->email, 'Somebody elses question', $mine->password] as $never) {
            $this->assertStringNotContainsString($never, $response->getContent());
        }

        $this->travel(6)->minutes();
        $this->actingAs($mine)->get('/settings/data')->assertRedirect('/settings/profile');
    }
}
