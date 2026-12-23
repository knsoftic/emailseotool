<?php

namespace Tests\Feature\Marketing;

use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\Marketing\SpamChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpamCheckTest extends TestCase
{
    use RefreshDatabase;

    private function check(string $subject, string $body): array
    {
        return app(SpamChecker::class)->check($subject, $body);
    }

    public function test_a_plain_personal_email_has_a_low_chance(): void
    {
        $result = $this->check('Guest post idea for {{domain}}', '<p>Hi {{name}},</p>'
            .'<p>I read your recent articles on {{site_name}} and enjoyed the one about local search. I write about technical SEO '
            .'and would like to offer you an original guest post on a topic that fits your readers.</p>'
            .'<p>Here is an example of my work: <a href="https://myblog.example/seo-audit">my article about SEO audits</a>.</p>'
            .'<p>Would that be interesting for you?</p><p>Best regards,<br>Usman</p>');

        $this->assertLessThan(25, $result['chance']);
        $this->assertSame('low', $result['level']);
        $this->assertSame([], $result['issues']);
        $this->assertContains('Uses placeholders, so each email is personal (filters like that).', $result['good']);
        $this->assertContains('Only one link.', $result['good']);
    }

    public function test_a_spammy_email_has_a_high_chance_and_says_why(): void
    {
        $result = $this->check('FREE OFFER!!! ACT NOW, 100% guaranteed $$$', '<p>Dear friend, CLICK HERE to claim your prize!!!! Limited time!</p>'
            .'<p><a href="https://bit.ly/x1">click here</a> <a href="http://203.0.113.5/win">www.paypal.com</a></p>'
            .'<p style="color:#ffffff">cheap viagra casino</p>');

        $this->assertGreaterThan(80, $result['chance']);
        $this->assertSame('high', $result['level']);
        $titles = array_column($result['issues'], 'title');
        foreach (['Subject in capital letters', 'Exclamation mark in the subject', 'Short link (bit.ly or similar)', 'Link to an IP address',
            'Link text shows a different address', 'Hidden or white text', 'Not personal', 'Link that says "click here"'] as $title) {
            $this->assertContains($title, $titles);
        }
        $words = collect($result['issues'])->firstWhere(fn ($i) => str_starts_with($i['title'], 'Spam words:'))['title'];
        $this->assertStringContainsString('"act now"', $words);
        $this->assertStringContainsString('"viagra"', $words);
    }

    public function test_capital_abbreviations_and_a_fake_reply_subject(): void
    {
        $plain = $this->check('SEO and HTML tips for {{domain}}', '<p>Hi {{name}}, '.str_repeat('a few useful words here ', 8).'</p>');
        $this->assertNotContains('Words in capitals in the subject', array_column($plain['issues'], 'title'));

        $fake = $this->check('Re: our call', '<p>Hi {{name}}, '.str_repeat('a few useful words here ', 8).'</p>');
        $this->assertContains('Subject starts with "Re:" or "Fwd:"', array_column($fake['issues'], 'title'));
    }

    public function test_the_editor_checks_live_through_the_endpoint(): void
    {
        $user = User::factory()->create();

        $this->postJson(route('marketing.templates.spam-check'), ['subject' => 'Hi'])->assertUnauthorized();

        $this->actingAs($user)->postJson(route('marketing.templates.spam-check'), ['subject' => 'WIN CASH NOW!!!', 'body' => '<p>Act now</p>'])
            ->assertOk()
            ->assertJsonPath('level', 'high')
            ->assertJsonStructure(['chance', 'level', 'label', 'issues' => [['points', 'title', 'fix']], 'good']);

        $this->postJson(route('marketing.templates.spam-check'), ['subject' => str_repeat('a', 201)])->assertUnprocessable();

        $this->get(route('marketing.templates.create'))->assertOk()->assertSee('Spam check')->assertSee(route('marketing.templates.spam-check'));
        $template = EmailTemplate::factory()->create(['user_id' => $user->id]);
        $this->get(route('marketing.templates.edit', $template))->assertOk()->assertSee('data-spam-check', false);
    }
}
