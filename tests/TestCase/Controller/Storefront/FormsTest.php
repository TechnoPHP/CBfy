<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Storefront;

use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\CmsTestTrait;
use App\Test\TestSuite\TestTenants;

/**
 * Storefront forms (Phase 06, P6-D2, P6-D13): contact messages saved and emailed, newsletter
 * sign-ups with consent; CSRF cookie + token, time check, honeypot, rate limits; the admin inbox,
 * subscriber export and permissions.
 */
class FormsTest extends AuthTestCase
{
    use CmsTestTrait;

    private const A = TestTenants::ALPHA;

    private string $owner;

    private string $page;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->owner = $this->loginStaff(self::A, 'owner@alpha.test');
        $this->page = $this->createPage(self::A, $this->owner, 'Contact')['uuid'];
        $this->savePage(self::A, $this->owner, $this->page, ['content' => self::content([
            ['type' => 'contact_form', 'settings' => ['recipient' => 'shop@alpha.test', 'ask_phone' => true]],
            ['type' => 'newsletter', 'settings' => ['ask_name' => true]],
        ])]);
        $this->assertResponseOk();
        $this->publishPage(self::A, $this->owner, $this->page);
    }

    /**
     * Load the page, then post a form like a browser would (cookie + hidden token).
     *
     * @param string $action contact|newsletter
     * @param array<string, string> $fields Visible fields.
     * @param array<string, mixed> $options wait (seconds), cookie (bool), token (string|null), widget
     * @return string Response body.
     */
    private function submit(string $action, array $fields, array $options = []): string
    {
        $html = $this->html(self::A, '/pages/contact');
        $this->assertResponseOk();
        $cookie = $this->responseCookie('sf_form');
        $this->assertNotNull($cookie);
        preg_match('/name="_ft" value="([^"]+)"/', $html, $m);
        $token = $options['token'] ?? $m[1];
        $this->travel((int)($options['wait'] ?? 5));

        $this->_request = [];
        $this->_cookie = [];
        if (($options['cookie'] ?? true) === true) {
            $this->cookie('sf_form', $cookie);
        }
        $this->configRequest(['headers' => ['Accept' => 'text/html']]);
        $this->post('http://' . $this->stores[self::A]['host'] . '/forms/' . $action, $fields + [
            'page' => $this->page,
            'widget' => $options['widget'] ?? ($action === 'contact' ? 'w0' : 'w1'),
            '_ft' => (string)$token,
            'website' => '',
        ]);

        return (string)$this->_response->getBody();
    }

    public function testAContactMessageIsSavedAndEmailedToTheStore(): void
    {
        $this->submit('contact', [
            'name' => 'Asha',
            'email' => 'asha@example.com',
            'phone' => '+91 98765 43210',
            'message' => "Hello,\nDo you ship to Pune?",
        ]);
        $this->assertResponseCode(303);
        $this->assertHeader('Location', '/pages/contact?sent=w0#w0');
        $rows = $this->rows(self::A, 'SELECT name, email, phone, message, status, ip_hash FROM contact_messages');
        $this->assertCount(1, $rows);
        $this->assertSame('Asha', $rows[0]['name']);
        $this->assertSame("Hello,\nDo you ship to Pune?", $rows[0]['message']);
        $this->assertSame('new', $rows[0]['status']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string)$rows[0]['ip_hash'], 'only a hash of the IP');
        $this->assertMailSentTo('shop@alpha.test');
        $this->assertMailContains('Do you ship to Pune?');

        $html = $this->html(self::A, '/pages/contact?sent=w0');
        $this->assertStringContainsString("Thank you! We'll be in touch soon.", html_entity_decode($html, ENT_QUOTES));
    }

    public function testProblemsShowTheFormAgainWithTheVisitorsInput(): void
    {
        $html = $this->submit('contact', ['name' => '', 'email' => 'not-an-email', 'message' => 'Keep <this>']);
        $this->assertResponseCode(422);
        $this->assertStringContainsString('Enter your name', $html);
        $this->assertStringContainsString('Enter a valid email address.', $html);
        $this->assertStringContainsString('Keep &lt;this&gt;</textarea>', $html, 'input is kept and escaped');
        $this->assertStringContainsString('aria-invalid="true"', $html);
        $this->assertSame(0, $this->countRows(self::A, 'SELECT COUNT(*) FROM contact_messages'));
    }

    public function testCsrfTimeAndHoneypotProtection(): void
    {
        $valid = ['name' => 'Bot', 'email' => 'bot@example.com', 'message' => 'Spam'];
        // No cookie (a post from another site): refused.
        $html = $this->submit('contact', $valid, ['cookie' => false]);
        $this->assertResponseCode(422);
        $this->assertStringContainsString('The form had expired', $html);
        // Forged token: refused.
        $this->submit('contact', $valid, ['token' => '1700000000.' . str_repeat('A', 43)]);
        $this->assertResponseCode(422);
        // Too fast: looks like success, nothing saved.
        $this->submit('contact', $valid, ['wait' => 0]);
        $this->assertResponseCode(303);
        // Honeypot filled: same.
        $this->submit('contact', $valid + ['website' => 'https://spam.example']);
        $this->assertResponseCode(303);
        $this->assertSame(0, $this->countRows(self::A, 'SELECT COUNT(*) FROM contact_messages'));
        $this->assertNoMailSent();
        // A widget that isn't on the live page.
        $this->submit('contact', $valid, ['widget' => 'w9']);
        $this->assertResponseCode(404);
    }

    public function testSubmissionsAreRateLimited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->submit('contact', ['name' => "Visitor {$i}", 'email' => "v{$i}@example.com", 'message' => 'Hi']);
            $this->assertResponseCode(303);
        }
        $html = $this->submit('contact', ['name' => 'Six', 'email' => 'six@example.com', 'message' => 'Hi']);
        $this->assertResponseCode(422);
        $this->assertStringContainsString('Too many messages', $html);
        $this->assertSame(5, $this->countRows(self::A, 'SELECT COUNT(*) FROM contact_messages'));
    }

    public function testNewsletterSignUpsNeedConsentAndAreUnique(): void
    {
        $html = $this->submit('newsletter', ['email' => 'reader@example.com']);
        $this->assertResponseCode(422);
        $this->assertStringContainsString('Tick the box', $html);

        $this->submit('newsletter', ['email' => 'Reader@Example.com', 'name' => 'Ravi', 'consent' => '1']);
        $this->assertResponseCode(303);
        $this->submit('newsletter', ['email' => 'reader@example.com', 'consent' => '1']);
        $this->assertResponseCode(303);
        $rows = $this->rows(self::A, 'SELECT email, name, status, consent_text FROM newsletter_subscribers');
        $this->assertCount(1, $rows);
        $this->assertSame('reader@example.com', $rows[0]['email']);
        $this->assertSame('Ravi', $rows[0]['name']);
        $this->assertSame('subscribed', $rows[0]['status']);
        $this->assertSame('I agree to receive marketing emails. I can unsubscribe at any time.', $rows[0]['consent_text']);
    }

    public function testTheAdminInboxAndSubscriberExport(): void
    {
        $this->submit('contact', ['name' => 'Asha', 'email' => 'asha@example.com', 'message' => 'Question']);
        $this->submit('newsletter', ['email' => 'a@example.com', 'name' => '=HYPERLINK("x")', 'consent' => '1']);
        $this->owner = $this->loginStaff(self::A, 'owner@alpha.test');

        $this->call(self::A, 'get', '/api/v1/admin/forms/messages', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $body = $this->json();
        $this->assertSame(1, $body['meta']['unread']);
        $message = $body['data'][0];
        $this->assertSame('Contact', $message['page_title']);
        $this->call(self::A, 'patch', '/api/v1/admin/forms/messages/' . $message['uuid'], ['status' => 'read'], ['STAFFSESSID' => $this->owner]);
        $this->assertSame('read', $this->json()['data']['status']);
        $this->call(self::A, 'patch', '/api/v1/admin/forms/messages/' . $message['uuid'], ['status' => 'spam'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);

        $this->call(self::A, 'get', '/api/v1/admin/forms/subscribers/export', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->assertContentType('text/csv');
        $csv = (string)$this->_response->getBody();
        $this->assertStringStartsWith("\xEF\xBB\xBFemail,name,status", $csv);
        $this->assertStringContainsString('"\'=HYPERLINK(""x"")"', $csv, 'formulas are neutralised');
        $this->assertSame(1, $this->countRows(self::A, "SELECT COUNT(*) FROM audit_events WHERE action = 'subscribers.exported'"));

        $this->call(self::A, 'get', '/api/v1/admin/forms/subscribers', [], ['STAFFSESSID' => $this->owner]);
        $subscriber = $this->json()['data'][0];
        $this->call(self::A, 'patch', '/api/v1/admin/forms/subscribers/' . $subscriber['uuid'], ['status' => 'unsubscribed'], ['STAFFSESSID' => $this->owner]);
        $this->assertSame('unsubscribed', $this->json()['data']['status']);
        $this->call(self::A, 'delete', '/api/v1/admin/forms/messages/' . $message['uuid'], [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();

        $this->ensureRole(self::A, 'support', ['account.self', 'forms.view']);
        $this->createStaff(self::A, 'support@alpha.test', 'support');
        $support = $this->loginStaff(self::A, 'support@alpha.test');
        $this->call(self::A, 'get', '/api/v1/admin/forms/subscribers', [], ['STAFFSESSID' => $support]);
        $this->assertResponseOk();
        $this->call(self::A, 'get', '/api/v1/admin/forms/subscribers/export', [], ['STAFFSESSID' => $support]);
        $this->assertResponseCode(403);
        $this->call(self::A, 'delete', '/api/v1/admin/forms/subscribers/' . $subscriber['uuid'], [], ['STAFFSESSID' => $support]);
        $this->assertResponseCode(403);
    }
}
