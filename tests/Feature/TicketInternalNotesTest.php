<?php

namespace Tests\Feature;

use App\Mail\DevliopayMail;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TicketInternalNotesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $owner;

    protected Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin');
        Role::findOrCreate('client');

        $this->admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole('admin');

        $this->owner = User::query()->create([
            'name' => 'Owner', 'email' => 'owner@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->owner->assignRole('client');

        $this->ticket = Ticket::query()->create([
            'user_id' => $this->owner->id,
            'subject' => 'Help needed',
            'department' => 'technical',
            'priority' => 'medium',
            'status' => 'open',
        ]);
    }

    public function test_internal_reply_is_hidden_from_customer_and_sends_no_mail(): void
    {
        Mail::fake();

        $this->actingAs($this->admin)
            ->post(route('admin.tickets.reply', $this->ticket), [
                'message' => 'SECRETNOTE123',
                'internal' => 1,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('ticket_replies', [
            'ticket_id' => $this->ticket->id,
            'message' => 'SECRETNOTE123',
            'is_internal' => 1,
        ]);

        // Internal notes neither answer the ticket nor notify the customer.
        $this->assertEquals('open', $this->ticket->fresh()->status);
        Mail::assertNothingQueued();

        $this->actingAs($this->owner)
            ->get(route('tickets.show', $this->ticket))
            ->assertOk()
            ->assertDontSee('SECRETNOTE123');
    }

    public function test_admin_sees_internal_note_with_badge(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.tickets.reply', $this->ticket), [
                'message' => 'SECRETNOTE123',
                'internal' => 1,
            ])
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->get(route('admin.tickets.show', $this->ticket))
            ->assertOk()
            ->assertSee('SECRETNOTE123')
            ->assertSee('Internal note');
    }

    public function test_public_reply_still_notifies_and_marks_answered(): void
    {
        Mail::fake();

        $this->actingAs($this->admin)
            ->post(route('admin.tickets.reply', $this->ticket), [
                'message' => 'PUBLICREPLY123',
            ])
            ->assertRedirect();

        $this->assertEquals('answered', $this->ticket->fresh()->status);

        Mail::assertQueued(
            DevliopayMail::class,
            fn ($m) => $m->hasTo('owner@test.com')
        );

        $this->actingAs($this->owner)
            ->get(route('tickets.show', $this->ticket))
            ->assertOk()
            ->assertSee('PUBLICREPLY123');
    }
}
