<?php

namespace Tests\Feature;

use App\Models\CannedReply;
use App\Models\Faq;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ContentAdminTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin');

        $this->admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole('admin');
    }

    public function test_faq_crud_and_homepage(): void
    {
        $this->actingAs($this->admin)->post(route('admin.faqs.store'), [
            'trans' => ['ar' => ['question' => 'س؟', 'answer' => 'ج'], 'en' => ['question' => 'Q?', 'answer' => 'A']],
        ])->assertRedirect(route('admin.faqs.index'));

        $faq = Faq::first();
        $this->assertEquals('Q?', $faq->question('en'));

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('Q?', $html);

        $this->actingAs($this->admin)->delete(route('admin.faqs.destroy', $faq))->assertRedirect();
        $this->assertEquals(0, Faq::count());
    }

    public function test_testimonial_crud_and_homepage(): void
    {
        $this->actingAs($this->admin)->post(route('admin.testimonials.store'), [
            'name' => 'Karim',
            'trans' => ['ar' => ['text' => 'ممتاز'], 'en' => ['text' => 'Great']],
            'rating' => 5,
        ])->assertRedirect(route('admin.testimonials.index'));

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('Great', $html);
        $this->assertStringContainsString('Karim', $html);
    }

    public function test_testimonial_avatar_is_optional_but_saved(): void
    {
        $this->actingAs($this->admin)->post(route('admin.testimonials.store'), [
            'name' => 'With Photo',
            'avatar' => 'https://example.com/a.jpg',
            'trans' => ['ar' => ['text' => 'ممتاز'], 'en' => ['text' => 'Great pic']],
            'rating' => 5,
        ])->assertRedirect(route('admin.testimonials.index'));

        $this->assertEquals('https://example.com/a.jpg', Testimonial::query()->where('name', 'With Photo')->firstOrFail()->avatar);

        $this->actingAs($this->admin)->post(route('admin.testimonials.store'), [
            'name' => 'Bad Avatar',
            'avatar' => 'not-a-url',
            'trans' => ['ar' => ['text' => 'ممتاز'], 'en' => ['text' => 'Bad']],
            'rating' => 5,
        ])->assertSessionHasErrors('avatar');
    }

    public function test_homepage_wall_uses_dual_marquees(): void
    {
        foreach (range(1, 4) as $i) {
            Testimonial::query()->create([
                'name' => "Fan {$i}",
                'avatar' => "https://example.com/{$i}.jpg",
                'text' => ['en' => "Love it {$i}", 'ar' => "عظيم {$i}"],
                'rating' => 5, 'active' => true, 'sort' => $i,
            ]);
        }

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('marquee t-row t-marquee', $html);
        $this->assertStringContainsString('marquee t-row t-marquee marquee-rev', $html);
        $this->assertStringContainsString('https://example.com/1.jpg', $html);
        $this->assertStringContainsString('Fan 4', $html);
    }

    public function test_canned_replies_and_ticket_insert(): void
    {
        $this->actingAs($this->admin)->post(route('admin.canned.store'), [
            'title' => 'Maintenance', 'body' => 'Node reboot at 3am.',
        ])->assertRedirect();

        // Ticket reply form offers the canned insert.
        Role::findOrCreate('client');
        $client = User::query()->create([
            'name' => 'C', 'email' => 'c@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $client->assignRole('client');
        $ticket = $client->tickets()->create(['subject' => 'Hi', 'priority' => 'low']);
        $ticket->replies()->create(['user_id' => $client->id, 'message' => 'Help']);

        $html = $this->actingAs($this->admin)->get(route('admin.tickets.show', $ticket))->assertOk()->getContent();
        $this->assertStringContainsString('canned-select', $html);
        $this->assertStringContainsString('Node reboot at 3am.', $html);

        $this->actingAs($this->admin)
            ->delete(route('admin.canned.destroy', CannedReply::first()))
            ->assertRedirect();
        $this->assertEquals(0, CannedReply::count());
    }
}
