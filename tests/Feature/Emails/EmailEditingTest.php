<?php

namespace Tests\Feature\Emails;

use App\Models\EmailWordingVersion;
use App\Models\User;
use App\Notifications\EmailWordingChanged;
use App\Notifications\GroupEventMail;
use App\Notifications\GroupQuestionReceived;
use App\Services\Emails\SavedWording;
use App\Support\Emails\EditableWording;
use App\Support\Emails\EmailPreview;
use App\Support\Emails\EmailSamples;
use App\Support\Emails\WordingCheck;
use App\Support\Groups\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** Changing the words of an email on the Emails screen. */
class EmailEditingTest extends TestCase
{
    use RefreshDatabase;

    private const WORDS = ['subject' => 'Someone asked {group} something', 'above' => "## A question\n\nFor **{group}**:\n\n- read it\n- [see the groups](https://mojaverivervalley.org/groups)", 'button' => 'Read it', 'sign_off' => 'The *MRV* team'];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['email' => 'ann@example.test'])->assignRole('administrator');
        Invitations::recordTerms($this->admin);
        $this->actingAs($this->admin);
    }

    private function at(string $action, string $entry = 'question-received'): string
    {
        return "/admin/emails/edit/{$entry}/{$action}";
    }

    private function token(string $entry = 'question-received'): string
    {
        return app(SavedWording::class)->token($entry);
    }

    private function save(array $words = self::WORDS, string $entry = 'question-received')
    {
        return $this->putJson($this->at('draft', $entry), ['words' => $words, 'token' => $this->token($entry)]);
    }

    private function publish(array $words = self::WORDS, string $entry = 'question-received')
    {
        $this->save($words, $entry)->assertOk();

        return $this->postJson($this->at('publish', $entry), ['token' => $this->token($entry)]);
    }

    private function question(string $group = 'Walkers'): EmailPreview
    {
        return EmailPreview::of(new GroupQuestionReceived($group, 'https://mojaverivervalley.org/q'));
    }

    public function test_a_draft_is_kept_across_sign_ins_and_does_not_change_what_is_sent(): void
    {
        $this->save()->assertOk()->assertJsonPath('state.live', null)->assertJsonPath('words.subject', self::WORDS['subject']);
        $this->assertSame('A question for Walkers', $this->question()->subject);

        $this->post('/logout');
        $this->get($this->at(''))->assertRedirect('/login');
        $this->actingAs($this->admin)->get('/admin/emails/edit/question-received')->assertInertia(fn (Assert $page) => $page
            ->component('admin/emails/edit')->where('words.subject', self::WORDS['subject'])->where('original.subject', 'A question for {group}')
            ->where('state.draft.by', $this->admin->name));
        $this->get('/admin/emails/question-received')->assertInertia(fn (Assert $page) => $page
            ->where('wording.draft', true)->where('wording.edited', false)->where('preview.subject', 'A question for High Desert Hackers & Devs'));
    }

    public function test_published_words_are_sent_with_their_formatting_in_html_and_none_in_plain_text(): void
    {
        $this->publish()->assertOk()->assertJsonPath('state.draft', null);
        $mail = $this->question();

        $this->assertSame('Someone asked Walkers something', $mail->subject);
        $this->assertMatchesRegularExpression('/<h2[^>]*>A question<\/h2>/', $mail->html);
        $this->assertMatchesRegularExpression('/<strong[^>]*>Walkers<\/strong>/', $mail->html);
        $this->assertSame(2, preg_match_all('/<li[ >]/', $mail->html));
        $this->assertStringContainsString('href="https://mojaverivervalley.org/groups"', $mail->html);
        // A greeting and a sign-off are plain words: a star in one is a star.
        $this->assertStringContainsString('The *MRV* team', $mail->html);
        $this->assertStringContainsString("A question\n\nFor Walkers:\n\n- read it\n- see the groups: https://mojaverivervalley.org/groups\n\nRead it: https://mojaverivervalley.org/q", $mail->text);
        $this->assertStringContainsString("Hello,\n\n", $mail->text);
        $this->assertStringNotContainsString('# ', $mail->text);

        // What a real send hands to the mail program.
        config(['mail.default' => 'array']);
        $this->admin->notifyNow(new GroupQuestionReceived('Walkers', 'https://mojaverivervalley.org/q'));
        /** @var Email $sent */
        $sent = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame('Someone asked Walkers something', $sent->getSubject());
        $this->assertStringContainsString('<h2', $sent->getHtmlBody());
        $this->assertStringContainsString('- read it', $sent->getTextBody());
    }

    public function test_discarding_a_draft_and_going_back_to_the_original_or_to_earlier_words(): void
    {
        $this->save()->assertOk();
        $this->deleteJson($this->at('draft'), ['token' => $this->token()])->assertOk()->assertJsonPath('words.subject', 'A question for {group}');
        $this->assertSame(0, EmailWordingVersion::count());

        $this->publish()->assertOk();
        $this->save(['subject' => 'Second'] + self::WORDS)->assertOk();
        $this->deleteJson($this->at('draft'), ['token' => $this->token()])->assertOk()->assertJsonPath('words.subject', self::WORDS['subject']);
        $this->publish(['subject' => 'Second'] + self::WORDS)->assertOk();
        $this->assertSame('Second', $this->question()->subject);

        $history = $this->postJson($this->at('original'), ['token' => $this->token()])->assertOk()->assertJsonPath('state.live', null)->json('state.history');
        $this->assertSame('A question for Walkers', $this->question()->subject);
        $this->assertSame(['The original words', 'Second', self::WORDS['subject']], array_column($history, 'words'));

        $this->postJson($this->at('restore'), ['version' => $history[2]['id'], 'token' => $this->token()])->assertOk()->assertJsonPath('words.subject', self::WORDS['subject']);
        $this->assertSame('A question for Walkers', $this->question()->subject);
        $this->postJson($this->at('publish'), ['token' => $this->token()])->assertOk();
        $this->assertSame('Someone asked Walkers something', $this->question()->subject);

        // The history of one email cannot be brought into another.
        $this->postJson($this->at('restore', 'deletion-requested'), ['version' => $history[2]['id'], 'token' => $this->token('deletion-requested')])->assertNotFound();
    }

    public function test_a_change_made_from_an_older_copy_is_refused(): void
    {
        $old = $this->token();
        $this->save()->assertOk();

        foreach ([['putJson', 'draft'], ['postJson', 'publish'], ['deleteJson', 'draft'], ['postJson', 'original']] as [$method, $action]) {
            $this->{$method}($this->at($action), ['words' => ['subject' => 'Mine'] + self::WORDS, 'token' => $old])->assertStatus(409);
        }
        $this->assertSame(self::WORDS['subject'], app(SavedWording::class)->draft('question-received')->words['subject']);
    }

    public function test_what_cannot_be_published_and_why(): void
    {
        $bad = [
            'subject' => ['', '{groop}: a question', str_repeat('a', 151)],
            'above' => [
                '', '<b>Hello</b>', "<div>\nx\n</div>", '![a](https://mojaverivervalley.org/a.png)', '`code`', "| a |\n|---|\n| b |", '# Too big',
                '[x](https://evil.example)', '[x](javascript:alert(1))', '[x](/groups)', '[x]({group})', '[x](https://mojaverivervalley.org@evil.example)',
                '[x](https://mojaverivervalley.org.evil.example)', '{link}',
            ],
            'button' => ['', str_repeat('a', 61)],
        ];
        foreach ($bad as $field => $texts) {
            foreach ($texts as $text) {
                $this->publish([$field => $text] + self::WORDS)->assertStatus(422)->assertJsonPath('problems.0.field', $field);
                $this->assertSame('A question for Walkers', $this->question()->subject, $text);
            }
        }

        // What another person wrote, and the way out of the email, have to stay.
        $this->publish(['subject' => 'Cancelled', 'above' => '{title} is off. {reason}', 'button' => 'See', 'below' => 'Bye'], 'event-cancelled')
            ->assertStatus(422)->assertJsonPath('problems.0.field', 'below')->assertJsonFragment(['message' => 'Not published. {choices} has to stay. The link to the person’s email choices. An email from a group always carries it.']);
    }

    public function test_a_bad_saved_text_or_a_missing_table_never_stops_an_email(): void
    {
        Exceptions::fake();
        foreach ([['subject' => '{nothing}'] + self::WORDS, ['subject' => 'Only this'], ['subject' => ['a']] + self::WORDS, []] as $words) {
            EmailWordingVersion::query()->delete();
            EmailWordingVersion::create(['entry' => 'question-received', 'words' => $words, 'original' => 'x', 'published_at' => now()]);
            $this->app->forgetScopedInstances();
            $this->assertSame('A question for Walkers', $this->question()->subject);
        }
        Exceptions::assertNothingReported();

        Schema::drop('email_wordings');
        $this->app->forgetScopedInstances();
        $this->assertSame('A question for Walkers', $this->question()->subject);
        $this->question();
        Exceptions::assertReportedCount(1);
    }

    public function test_one_setting_puts_the_original_words_back_everywhere(): void
    {
        $this->publish()->assertOk();
        config(['mail.custom_wording' => false]);

        $this->assertSame('A question for Walkers', $this->question()->subject);
    }

    public function test_words_from_outside_stay_plain_in_a_changed_email(): void
    {
        $this->publish(['above' => "{title}\n\n> {group}\n\n{reason}\n\n{where}", 'subject' => '{title}', 'button' => 'See', 'below' => '{choices}'], 'event-cancelled')->assertOk();
        $nasty = '[click](https://evil.example) <img src=x onerror=1> {choices} **b**';
        $mail = EmailPreview::of(new GroupEventMail('cancelled', $nasty, $nasty, 'Mon', $nasty, 'https://mojaverivervalley.org/e', 'https://mojaverivervalley.org/c?a=1&signature=S'));

        $this->assertStringNotContainsString('href="https://evil.example', $mail->html);
        $this->assertStringNotContainsString('<img src=x', $mail->html);
        // The email's own link is there once, and its address is whole in both versions.
        $this->assertSame(1, substr_count($mail->html, 'href="https://mojaverivervalley.org/c?a=1&amp;signature=S"'));
        $this->assertStringContainsString('https://mojaverivervalley.org/c?a=1&signature=S', $mail->text);
    }

    public function test_the_original_words_can_each_be_published_and_then_read_the_same(): void
    {
        $words = fn (EmailPreview $mail) => preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('/<(style|head)\b.*?<\/\1>/s', '', $mail->html)), ENT_QUOTES));
        $samples = EditableWording::samples();
        $changeable = 0;
        foreach ($samples as $entry => $shown) {
            if (EditableWording::isLocked($entry)) {
                continue;
            }
            $changeable++;
            $original = WordingCheck::tidy($entry, EditableWording::original($entry));
            $names = array_column(EditableWording::values($entry, array_keys($shown)), 'name');
            $this->assertSame([], WordingCheck::problems($entry, $original, $names), $entry);
            $this->get("/admin/emails/edit/{$entry}")->assertOk();
            foreach (array_slice(array_keys($shown), 0, 4) as $id) {
                $before = EditableWording::preview($id);
                $after = app(SavedWording::class)->trying($entry, $original, fn () => EditableWording::preview($id));
                $this->assertSame($before->subject, $after->subject, "{$entry} {$id}");
                $this->assertSame($words($before), $words($after), "{$entry} {$id}");
                $this->assertSame($before->headers, $after->headers);
            }
        }
        $this->assertGreaterThan(60, $changeable);
        foreach (EditableWording::phrases() as $entry => $label) {
            $this->assertNotNull(EditableWording::original($entry), $entry);
            $this->assertArrayHasKey($entry, $samples);
        }
    }

    public function test_a_shared_phrase_changes_each_email_that_uses_it(): void
    {
        $this->publish(['text' => 'Place: {place}'], 'phrases.event_where')->assertOk();
        foreach (['event-cancelled', 'event-reminder'] as $id) {
            $this->assertStringContainsString('Place: ', EmailPreview::of(EmailSamples::all()[$id])->text);
        }
        foreach (['Place', 'Place: **{place}**', 'Place: {place} [x](https://mojaverivervalley.org)', '<b>{place}</b>'] as $bad) {
            $this->publish(['text' => $bad], 'phrases.event_where')->assertStatus(422);
        }
        $this->publish(['text' => '[Your emails from {group}]({link})'], 'phrases.choices')->assertOk();
        $this->publish(['text' => '[Your emails from {group}](https://mojaverivervalley.org) {link}'], 'phrases.choices')->assertStatus(422);
        $this->get('/admin/emails/phrases')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/emails/phrases')
            ->where('phrases', fn ($phrases) => collect($phrases)->firstWhere('entry', 'phrases.event_where')['edited'] === true));
    }

    public function test_a_test_goes_only_to_the_person_who_asks(): void
    {
        config(['mail.default' => 'array']);
        $this->postJson($this->at('test'), ['words' => self::WORDS, 'sample' => 'nope', 'to' => 'other@example.test'])->assertOk();
        $messages = app('mailer')->getSymfonyTransport()->messages();

        $this->assertCount(1, $messages);
        $mail = $messages->last()->getOriginalMessage();
        $this->assertSame(['ann@example.test'], array_map(fn ($to) => $to->getAddress(), $mail->getTo()));
        $this->assertStringStartsWith('[Test] Someone asked High Desert', $mail->getSubject());
        $this->assertSame('groups@mojaverivervalley.org', $mail->getReplyTo()[0]->getAddress());
        $this->assertStringContainsString('- read it', $mail->getTextBody());
        $this->assertSame(0, EmailWordingVersion::count());

        $this->postJson($this->at('test'), ['words' => ['subject' => ''] + self::WORDS])->assertStatus(422);
        $this->assertCount(1, $messages);
    }

    public function test_locked_and_hidden_emails_cannot_be_changed_and_a_saved_row_for_one_is_not_used(): void
    {
        foreach ([...EditableWording::LOCKED, 'holiday-new', 'nothing', 'phrases.nothing', 'phrases.held'] as $entry) {
            $this->get("/admin/emails/edit/{$entry}")->assertNotFound();
            $this->putJson($this->at('draft', $entry), ['words' => ['subject' => 'x'], 'token' => 'live:0'])->assertNotFound();
        }
        EmailWordingVersion::create(['entry' => 'sign-in-code', 'words' => ['subject' => 'Hi', 'above' => 'No code', 'button' => 'x'], 'original' => 'x', 'published_at' => now()]);
        $this->assertSame('Your sign-in code for Mojave River Valley', EmailPreview::of(EmailSamples::all()['second-step-code'])->subject);

        foreach (['phrases', 'edit/submissions-waiting', 'edit/phrases.submissions.one', 'edit/site-invitation', 'edit/phrases.invitation_each.editor', 'edit/phrases.invitation_role.editor'] as $page) {
            $this->assertStringNotContainsStringIgnoringCase('holiday', json_encode($this->get("/admin/emails/{$page}")->assertOk()->viewData('page')['props']));
        }
    }

    public function test_a_guarded_email_takes_the_password_and_tells_the_other_administrators(): void
    {
        Notification::fake();
        $other = User::factory()->create()->assignRole('administrator');
        User::factory()->create()->assignRole('editor');
        $words = ['subject' => 'Your code', 'above' => "Here it is:\n\n**{code}**\n\nIt works for {minutes} minutes.", 'button' => 'Go on'];
        $subject = fn () => EmailPreview::of(EmailSamples::all()['second-step-code'])->subject;
        $go = fn (string $action, array $with = []) => $this->postJson($this->at($action, 'sign-in-code'), ['token' => $this->token('sign-in-code'), ...$with]);

        $this->publish($words, 'sign-in-code')->assertStatus(422);
        $go('publish', ['password' => 'not it'])->assertStatus(422)->assertJsonPath('message', 'That is not your password. What is sent has not changed.');
        $go('publish', ['password' => ['password']])->assertStatus(422);
        $this->assertSame('Your sign-in code for Mojave River Valley', $subject());
        Notification::assertNothingSent();

        $go('publish', ['password' => 'password'])->assertOk()->assertJsonPath('told', 'The other administrators were told by email.');
        $this->assertSame('Your code', $subject());
        $this->assertStringContainsString('<p class="code"', EmailPreview::of(EmailSamples::all()['second-step-code'])->html);
        Notification::assertCount(1);
        Notification::assertSentTo($other, EmailWordingChanged::class, function (EmailWordingChanged $notice) use ($other) {
            $mail = EmailPreview::of($notice, $other);

            return str_contains($mail->text, 'Sign-in code') && str_contains($mail->text, 'New words were published.') && str_contains($mail->text, $this->admin->name)
                && str_contains($mail->text, '/admin/emails/edit/sign-in-code') && ! str_contains($mail->text, 'Your code');
        });

        $go('original')->assertStatus(422);
        $this->assertSame('Your code', $subject());
        $go('original', ['password' => 'password'])->assertOk();
        $this->assertSame('Your sign-in code for Mojave River Valley', $subject());
        Notification::assertCount(2);
        // Nothing was changed, so nobody is told.
        $go('original', ['password' => 'password'])->assertOk()->assertJsonPath('told', null);
        Notification::assertCount(2);
        $this->publish()->assertOk()->assertJsonPath('told', null);
        Notification::assertCount(2);
    }

    public function test_the_only_administrator_is_told_and_a_notice_that_fails_does_not_undo_the_change(): void
    {
        $publish = function () {
            $this->save(['text' => 'The team'], 'phrases.sign_off')->assertOk();

            return $this->postJson($this->at('publish', 'phrases.sign_off'), ['token' => $this->token('phrases.sign_off'), 'password' => 'password'])->assertOk();
        };
        config(['mail.default' => 'array']);
        $publish()->assertJsonPath('told', 'You are the only administrator, so the email about this change went to you.');
        $sent = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame(['ann@example.test'], array_map(fn ($to) => $to->getAddress(), $sent->getTo()));
        // The new sign-off is in the other emails and not in the notice about it.
        $this->assertStringContainsString("\n\nThe team\n", $this->question()->text);
        $this->assertStringNotContainsString('The team', $sent->getTextBody());

        Exceptions::fake();
        config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'nothing-like-this']]);
        $publish()->assertJsonPath('told', 'The email about this change could not be sent, so nobody was told.');
    }

    public function test_wrong_passwords_are_limited(): void
    {
        $this->save(['text' => 'Hi,'], 'phrases.greeting')->assertOk();
        $try = fn (string $password) => $this->postJson($this->at('publish', 'phrases.greeting'), ['token' => $this->token('phrases.greeting'), 'password' => $password]);
        foreach (range(1, 5) as $n) {
            $try("wrong {$n}")->assertStatus(422);
        }
        $try('password')->assertStatus(429);
        $this->travel(6)->minutes();
        $try('password')->assertOk();
    }

    public function test_a_guarded_email_keeps_its_code_and_dates_in_the_text(): void
    {
        $this->save(['subject' => 'Your code {code}', 'above' => 'See the subject. {minutes} minutes.', 'button' => 'Go on'], 'sign-in-code')->assertOk();
        $this->postJson($this->at('publish', 'sign-in-code'), ['token' => $this->token('sign-in-code'), 'password' => 'password'])->assertStatus(422)
            ->assertJsonPath('problems.0.message', '{code} has to stay. The sign-in code.');
        $needed = ['sign-in-link' => ['minutes'], 'password-reset' => ['minutes'], 'site-invitation' => ['collections', 'expires', 'invitation'], 'group-invitation' => ['expires', 'inviter'], 'address-change-notice' => ['email'], 'confirm-details' => ['days']];
        foreach ($needed as $entry => $names) {
            $this->assertEqualsCanonicalizing($names, EditableWording::required($entry), $entry);
        }
    }

    public function test_only_administrators_can_change_words(): void
    {
        $editor = User::factory()->create()->assignRole('editor');
        Invitations::recordTerms($editor);
        $this->actingAs($editor);

        $this->get('/admin/emails/edit/question-received')->assertForbidden();
        $this->save()->assertForbidden();
        $this->postJson($this->at('test'), ['words' => self::WORDS])->assertForbidden();
        $this->get('/admin/emails/export')->assertForbidden();
    }

    public function test_the_changed_words_can_be_downloaded(): void
    {
        $this->publish()->assertOk();
        $this->save(['text' => 'Place: {place}'], 'phrases.event_where')->assertOk();

        $this->get('/admin/emails/export')->assertOk()->assertHeader('Content-Disposition')
            ->assertJsonPath('in_use.question-received.subject', self::WORDS['subject'])
            ->assertJsonPath('drafts', ['phrases.event_where' => ['text' => 'Place: {place}']]);
    }
}
