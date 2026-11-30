<?php

namespace Tests\Feature;

use App\Enums\InquiryStatus;
use App\Filament\Resources\Inquiries\Pages\EditInquiry;
use App\Filament\Resources\Inquiries\Pages\ListInquiries;
use App\Filament\Resources\Inquiries\Pages\ViewInquiry;
use App\Filament\Resources\Inquiries\RelationManagers\NotesRelationManager;
use App\Filament\Widgets\InquiriesChart;
use App\Filament\Widgets\InquiryStats;
use App\Filament\Widgets\LatestInquiries;
use App\Models\Inquiry;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_non_admin_users_cannot_access_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_admins_see_the_dashboard_with_widgets(): void
    {
        $open = Inquiry::factory()->count(3)->create();
        $responded = Inquiry::factory()->quote()->status(InquiryStatus::Responded)->create([
            'created_at' => now()->subHours(5),
            'responded_at' => now()->subHours(3),
        ]);

        $this->actingAs($this->admin)->get('/admin')->assertOk();

        // Widgets are lazy-loaded on the page, so render them directly.
        Livewire::test(InquiryStats::class)
            ->assertSee('Avg. response time')
            ->assertSee('2 h');

        Livewire::test(InquiriesChart::class)->assertOk();

        Livewire::test(LatestInquiries::class)
            ->assertCanSeeTableRecords($open)
            ->assertCanNotSeeTableRecords([$responded]);
    }

    public function test_the_list_shows_open_inquiries_and_supports_search(): void
    {
        $open = Inquiry::factory()->count(2)->create();
        $closed = Inquiry::factory()->status(InquiryStatus::Closed)->create();

        $this->actingAs($this->admin);

        Livewire::test(ListInquiries::class)
            ->assertCanSeeTableRecords($open)
            ->assertCanNotSeeTableRecords([$closed])
            ->searchTable($open->first()->email)
            ->assertCanSeeTableRecords($open->take(1))
            ->assertCanNotSeeTableRecords($open->skip(1));
    }

    public function test_bulk_status_change(): void
    {
        $inquiries = Inquiry::factory()->count(2)->create();
        $this->actingAs($this->admin);

        Livewire::test(ListInquiries::class)
            ->selectTableRecords($inquiries)
            ->callAction(TestAction::make('changeStatus')->table()->bulk(), ['status' => InquiryStatus::Closed->value])
            ->assertHasNoFormErrors();

        $this->assertSame(2, Inquiry::query()->where('status', InquiryStatus::Closed)->count());
    }

    public function test_view_page_actions_assign_and_mark_responded(): void
    {
        $inquiry = Inquiry::factory()->create();
        $this->actingAs($this->admin);

        Livewire::test(ViewInquiry::class, ['record' => $inquiry->getKey()])
            ->assertSee($inquiry->reference)
            ->assertSee($inquiry->message)
            ->callAction('assignToMe')
            ->assertNotified();

        $inquiry->refresh();
        $this->assertTrue($inquiry->assignee->is($this->admin));
        $this->assertSame(InquiryStatus::InProgress, $inquiry->status);

        Livewire::test(ViewInquiry::class, ['record' => $inquiry->getKey()])
            ->callAction('markResponded')
            ->assertNotified();

        $inquiry->refresh();
        $this->assertSame(InquiryStatus::Responded, $inquiry->status);
        $this->assertNotNull($inquiry->responded_at);
    }

    public function test_edit_page_updates_handling_fields(): void
    {
        $inquiry = Inquiry::factory()->create();
        $this->actingAs($this->admin);

        Livewire::test(EditInquiry::class, ['record' => $inquiry->getKey()])
            ->fillForm(['status' => InquiryStatus::Closed->value, 'assigned_to' => $this->admin->getKey(), 'company' => 'Corrected Ltd'])
            ->call('save')
            ->assertHasNoFormErrors();

        $inquiry->refresh();
        $this->assertSame(InquiryStatus::Closed, $inquiry->status);
        $this->assertSame('Corrected Ltd', $inquiry->company);
    }

    public function test_admins_can_add_internal_notes(): void
    {
        $inquiry = Inquiry::factory()->create();
        $this->actingAs($this->admin);

        Livewire::test(NotesRelationManager::class, ['ownerRecord' => $inquiry, 'pageClass' => ViewInquiry::class])
            ->callAction(TestAction::make('create')->table(), ['body' => 'Called the customer, demo booked.'])
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('inquiry_notes', [
            'inquiry_id' => $inquiry->getKey(),
            'user_id' => $this->admin->getKey(),
            'body' => 'Called the customer, demo booked.',
        ]);
    }

    public function test_create_admin_command(): void
    {
        $this->artisan('zylvexa:create-admin', ['--name' => 'Ops Lead', '--email' => 'ops@zylvexa.test'])
            ->expectsQuestion('Password', 'a-strong-password-123')
            ->assertSuccessful();

        $user = User::query()->where('email', 'ops@zylvexa.test')->sole();
        $this->assertTrue($user->is_admin);
    }
}
