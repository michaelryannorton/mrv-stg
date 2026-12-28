<?php

namespace Tests\Feature\Emails;

use App\Notifications\EmailChangeRequested;
use App\Notifications\GroupMessageMail;
use App\Support\Emails\EmailCatalog;
use App\Support\Emails\EmailPreview;
use App\Support\Emails\EmailSamples;
use App\Support\Emails\EmailValue;
use App\Support\Emails\EmailWording;
use App\Support\Emails\ReplyAddress;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Each email against its recorded wording, and the rules by which values are put into the words. */
class EmailWordingTest extends TestCase
{
    /**
     * The words of each email, recorded. After a change that is meant, write the record again with
     * `UPDATE_EMAIL_RECORD=1 php artisan test --filter=EmailWordingTest` and read the difference before keeping it.
     */
    private const RECORD = 'tests/Fixtures/emails/wording.json';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://mojaverivervalley.org', 'app.name' => 'Mojave River Valley']);
        URL::forceRootUrl('https://mojaverivervalley.org');
        URL::forceScheme('https');
        Carbon::setTestNow('2026-12-21 12:00:00');
    }

    public function test_each_email_reads_as_recorded(): void
    {
        $now = [];
        foreach ([false, true] as $holiday) {
            config(['services.holiday_lights.enabled' => $holiday]);
            foreach (EmailSamples::all() + EmailSamples::branches() as $id => $notification) {
                $mail = EmailPreview::of($notification);
                $now[$id.($holiday ? '+holiday' : '')] = ['subject' => $mail->subject, 'text' => $mail->text, 'headers' => $mail->headers];
            }
        }
        // The samples with Holiday Lights on are kept only where that changes them.
        $now = array_filter($now, fn (array $mail, string $id) => ! str_ends_with($id, '+holiday') || $mail !== $now[substr($id, 0, -8)], ARRAY_FILTER_USE_BOTH);

        if (getenv('UPDATE_EMAIL_RECORD')) {
            file_put_contents(base_path(self::RECORD), json_encode($now, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        }
        $record = json_decode(file_get_contents(base_path(self::RECORD)), true);

        $this->assertSame(array_keys($record), array_keys($now));
        foreach ($record as $id => $mail) {
            $this->assertSame($mail, $now[$id], $id);
        }
    }

    public function test_no_email_is_left_with_an_unfilled_name(): void
    {
        foreach (EmailSamples::all() + EmailSamples::branches() as $id => $notification) {
            $mail = EmailPreview::of($notification);
            $this->assertDoesNotMatchRegularExpression('/\{[a-z_]+\}/', $mail->subject.$mail->text, $id);
        }
    }

    public function test_words_from_outside_are_not_read_as_formatting_links_or_names(): void
    {
        $mail = EmailWording::message('question-received', ['group' => '**{group}** [here](https://evil.example)'], 'https://mojaverivervalley.org/q');

        $this->assertSame('A question for **{group}** [here](https://evil.example)', $mail->subject);
        $this->assertStringNotContainsString('](', $mail->introLines[0]);
        $this->assertStringNotContainsString('**', $mail->introLines[0]);
        $this->assertStringNotContainsString('href="https://evil.example', (string) $mail->render());

        $mail = EmailWording::message('event-cancelled', [
            'group' => '{title}', 'title' => 'Walk', 'when' => 'Monday', 'reason' => EmailValue::nothing(), 'where' => EmailValue::nothing(), 'choices' => EmailValue::nothing(),
        ], 'https://mojaverivervalley.org/e');
        $this->assertSame('{title} has cancelled this event.', $mail->introLines[0]);
    }

    public function test_a_new_address_is_shown_as_it_is_and_cannot_carry_a_link(): void
    {
        foreach (['john_smith@example.org', 'a_b_c@example.org', '_john@example.org', "o'neil_x+tag@my-host.example.org"] as $address) {
            $mail = EmailPreview::of(new EmailChangeRequested($address));
            $this->assertStringContainsString("to {$address}.", $mail->text);
            $this->assertStringContainsString("to {$address}.", html_entity_decode($mail->html, ENT_QUOTES));
        }

        $mail = EmailPreview::of(new EmailChangeRequested('"[_here_](https://evil.example)"@example.org'));
        $this->assertStringNotContainsString('href="https://evil.example', $mail->html);
        $this->assertStringNotContainsString('://evil', $mail->text);
    }

    public function test_a_subject_is_one_line(): void
    {
        $this->assertSame('New event: Walk Bcc: a@example.org', EmailWording::subject('event-new_event', ['title' => "Walk\r\nBcc: a@example.org"]));
    }

    public function test_a_paragraph_with_nothing_in_it_is_left_out(): void
    {
        $mail = EmailWording::message('art-published', ['name' => 'Ann', 'note' => EmailValue::nothing()], 'https://mojaverivervalley.org/a');

        $this->assertSame(['The changes you sent for your artist page are now on it.'], $mail->introLines);
    }

    public function test_the_password_reset_email_uses_the_site_wording(): void
    {
        $this->assertSame('password-reset', EmailPreview::of(EmailSamples::all()['password-reset'])->template);
    }

    public function test_an_email_that_does_not_exist_is_an_error(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        EmailWording::message('no-such-email');
    }

    public function test_the_list_of_emails_is_complete(): void
    {
        $emails = array_merge(...array_column(EmailCatalog::sections(), 'emails'));
        $listed = array_merge(...array_map(fn (array $email) => array_keys($email['samples']), $emails));
        $this->assertEqualsCanonicalizing(array_keys(EmailSamples::all()), $listed);
        $this->assertSameSize($emails, array_unique(array_column($emails, 'number')));
        $this->assertSameSize($emails, array_unique(array_column($emails, 'key')));

        // Each notification class has a sample, and each template is used by one.
        $classes = array_map(fn (object $mail) => class_basename($mail), EmailSamples::all());
        foreach (glob(app_path('Notifications/*.php')) as $file) {
            $this->assertContains(basename($file, '.php'), $classes);
        }
        $used = array_map(fn (object $mail) => EmailPreview::of($mail)->template, EmailSamples::all());
        $this->assertEqualsCanonicalizing(array_keys(__('emails.templates')), array_values(array_unique($used)));
    }

    public function test_the_facts_shown_have_no_code_in_them_and_each_value_is_explained(): void
    {
        foreach (array_merge(...array_column(EmailCatalog::sections(), 'emails')) as $email) {
            foreach (['occasion', 'recipient', 'limits', 'controls'] as $fact) {
                $this->assertDoesNotMatchRegularExpression('/`|::|\.php|->/', EmailCatalog::words($email[$fact]), $email['key']);
            }
            $this->assertArrayHasKey($email['delivery'], EmailCatalog::DELIVERY);
        }
        foreach (EmailSamples::all() as $id => $notification) {
            foreach (array_keys(EmailPreview::of($notification)->values) as $name) {
                $this->assertArrayHasKey($name, EmailCatalog::VALUES, $id);
            }
        }
    }

    public function test_each_email_has_the_site_s_look_and_no_marks_in_its_plain_text(): void
    {
        foreach (EmailSamples::all() as $id => $notification) {
            $mail = EmailPreview::of($notification);
            $this->assertStringContainsString('Mojave River <span class="accent"', $mail->html, $id);
            $this->assertSame(1, preg_match_all('/<h1[ >]/', $mail->html), $id);
            $this->assertDoesNotMatchRegularExpression('/\*\*|\]\(|^#|^>|<\/?[a-z]/m', $mail->text, $id);
            $this->assertStringNotContainsString('Laravel', $mail->html.$mail->text, $id);
            // What a list of messages shows is not the greeting.
            preg_match('/<div class="preheader"[^>]*>(.*?)<\/div>/s', $mail->html, $begins);
            $this->assertDoesNotMatchRegularExpression('/^(Hello|$)/', trim($begins[1]), $id);
        }
        $this->assertStringContainsString('<p class="code"', EmailPreview::of(EmailSamples::all()['second-step-code'])->html);
    }

    public function test_what_a_person_typed_keeps_its_lines_and_means_only_itself(): void
    {
        $typed = "# Not a heading\n===\n- not a list\n1. nor this\n\n    <b>four spaces</b> & [x](https://evil.example) `a` **b**";
        $html = EmailPreview::of(new GroupMessageMail('Walkers', 'Hi', $typed, null, 'https://mojaverivervalley.org/g', 'https://mojaverivervalley.org/c'))->html;

        foreach (['<h2', '<ul', '<ol', '<code', '<pre', 'href="https://evil.example', '<b>'] as $mark) {
            $this->assertStringNotContainsString($mark, $html);
        }
        $this->assertStringContainsString('# Not a heading<br>', preg_replace('/<br[^>]*>/', '<br>', $html));
    }

    public function test_replies_go_to_an_address_that_fits_the_email(): void
    {
        // The rest are for people outside the site's staff, so each of those has to have an address.
        $notices = ['deletion-requested', 'wording-changed', 'submissions-waiting', 'holiday-new', 'holiday-change', 'art-waiting', 'report-received', 'report-received-urgent', 'appeal-received', 'reports-daily', 'held-items'];
        foreach (array_keys(__('emails.templates')) as $template) {
            $this->assertSame(in_array($template, $notices, true), ReplyAddress::for($template) === null, $template);
        }
        foreach (['sign-in-link' => 'help', 'invitation-editor' => 'help', 'event-cancelled' => 'groups', 'announcement' => 'groups', 'art-reviewed-published' => 'listings', 'confirm-details' => 'listings'] as $id => $name) {
            $this->assertSame("{$name}@mojaverivervalley.org", EmailPreview::of(EmailSamples::all()[$id])->replyTo, $id);
        }

        config(['mail.default' => 'array', 'mail.from.address' => 'no-reply@mojaverivervalley.org']);
        EmailSamples::person()->notifyNow(EmailSamples::all()['sign-in-link']);
        $sent = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame('help@mojaverivervalley.org', $sent->getReplyTo()[0]->getAddress());
        $this->assertSame('no-reply@mojaverivervalley.org', $sent->getFrom()[0]->getAddress());
    }
}
