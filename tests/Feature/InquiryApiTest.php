<?php

namespace Tests\Feature;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Models\Inquiry;
use App\Notifications\NewInquiryReceived;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class InquiryApiTest extends TestCase
{
    use RefreshDatabase;

    private const API_KEY = 'test-frontend-key';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'inquiries.api_key' => self::API_KEY,
            'inquiries.notify' => ['team@zylvexa.test'],
        ]);
        Notification::fake();
    }

    /**
     * @return array<string, mixed>
     */
    private function contactPayload(array $overrides = []): array
    {
        return array_merge([
            'type' => 'contact',
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'company' => 'Acme',
            'subject' => 'ERP demo',
            'message' => 'We would like to see a demo of the ERP.',
            'consent' => true,
            'meta' => ['ip' => '203.0.113.7', 'user_agent' => 'Mozilla/5.0'],
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function quotePayload(array $overrides = []): array
    {
        return array_merge([
            'type' => 'quote',
            'name' => 'Rahim Uddin',
            'email' => 'rahim@example.com',
            'phone' => '+880 1700-000000',
            'country' => 'Bangladesh',
            'interest' => 'POS Software',
            'budget' => 'Not sure yet',
            'timeline' => '1–3 months',
            'message' => 'We run four retail branches and need a shared POS.',
            'consent' => true,
        ], $overrides);
    }

    private function postInquiry(array $payload, ?string $key = self::API_KEY): TestResponse
    {
        $headers = $key === null ? [] : ['Authorization' => 'Bearer '.$key];

        return $this->postJson(route('api.v1.inquiries.store'), $payload, $headers);
    }

    public function test_it_stores_a_contact_inquiry_and_notifies_the_team(): void
    {
        $response = $this->postInquiry($this->contactPayload());

        $response->assertCreated()
            ->assertJsonPath('data.type', 'contact')
            ->assertJsonPath('data.status', 'new')
            ->assertJsonStructure(['data' => ['reference', 'type', 'status', 'created_at']]);

        $inquiry = Inquiry::sole();
        $this->assertSame(InquiryType::Contact, $inquiry->type);
        $this->assertSame(InquiryStatus::New, $inquiry->status);
        $this->assertMatchesRegularExpression('/^ZX-[A-Z0-9]{6}$/', $inquiry->reference);
        $this->assertNotNull($inquiry->consented_at);
        $this->assertSame(Inquiry::hashIp('203.0.113.7'), $inquiry->ip_hash);
        $this->assertStringNotContainsString('203.0.113.7', (string) $inquiry->ip_hash);

        Notification::assertSentTo(
            new AnonymousNotifiable,
            NewInquiryReceived::class,
            fn (NewInquiryReceived $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === ['team@zylvexa.test']
                && $notification->inquiry->is($inquiry),
        );
    }

    public function test_it_stores_a_quote_request(): void
    {
        $this->postInquiry($this->quotePayload())->assertCreated()->assertJsonPath('data.type', 'quote');

        $this->assertDatabaseHas('inquiries', [
            'type' => 'quote',
            'interest' => 'POS Software',
            'budget' => 'Not sure yet',
            'subject' => null,
        ]);
    }

    public function test_quote_requests_require_project_fields(): void
    {
        $this->postInquiry($this->quotePayload(['interest' => null, 'budget' => '', 'message' => 'Too short']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['interest', 'budget', 'message']);
    }

    public function test_it_rejects_requests_without_a_valid_api_key(): void
    {
        $this->postInquiry($this->contactPayload(), null)->assertUnauthorized();
        $this->postInquiry($this->contactPayload(), 'wrong-key')->assertUnauthorized();

        $this->assertDatabaseCount('inquiries', 0);
    }

    public function test_it_is_unavailable_when_no_api_key_is_configured(): void
    {
        config(['inquiries.api_key' => null]);

        $this->postInquiry($this->contactPayload(), '')->assertServiceUnavailable();
    }

    public function test_it_rejects_header_injection_and_invalid_data(): void
    {
        $this->postInquiry($this->contactPayload([
            'subject' => "Hello\r\nBcc: victim@example.com",
            'email' => 'not-an-email',
            'consent' => false,
            'type' => 'newsletter',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['subject', 'email', 'consent', 'type']);

        $this->assertDatabaseCount('inquiries', 0);
        Notification::assertNothingSent();
    }

    public function test_it_ignores_fields_that_clients_must_not_set(): void
    {
        $this->postInquiry($this->contactPayload(['status' => 'closed', 'assigned_to' => 1, 'reference' => 'HACKED']))
            ->assertCreated();

        $inquiry = Inquiry::sole();
        $this->assertSame(InquiryStatus::New, $inquiry->status);
        $this->assertNull($inquiry->assigned_to);
        $this->assertNotSame('HACKED', $inquiry->reference);
    }

    public function test_it_skips_notifications_when_no_recipients_are_configured(): void
    {
        config(['inquiries.notify' => []]);

        $this->postInquiry($this->contactPayload())->assertCreated();

        Notification::assertNothingSent();
    }

    public function test_notification_email_escapes_customer_markdown(): void
    {
        $inquiry = Inquiry::factory()->create(['message' => 'Click [here](http://evil.test) now']);

        $mail = (new NewInquiryReceived($inquiry))->toMail(new AnonymousNotifiable);

        $this->assertContains('Click \[here\]\(http://evil.test\) now', $mail->introLines);
        $this->assertStringContainsString($inquiry->reference, (string) $mail->subject);
        $this->assertSame([[$inquiry->email, $inquiry->name]], $mail->replyTo);
    }
}
