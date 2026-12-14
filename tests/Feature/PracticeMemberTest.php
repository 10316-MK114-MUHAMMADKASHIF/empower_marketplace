<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\Package;
use App\Models\Practice;
use App\Models\User;
use App\Services\ClientActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A colleague who joins a practice that is already set up: no package screens, a trimmed My Account. */
class PracticeMemberTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $owner = User::factory()->create(['name' => 'Wayne Best', 'is_practice_admin' => true]);
        Practice::factory()->create([
            'user_id' => $owner->id, 'source_system' => 'talkehr', 'external_practice_id' => '1011163', 'name' => 'Testing Practice',
        ]);
        $package = Package::factory()->create(['slug' => 'professional', 'is_active' => true]);
        Order::factory()->create([
            'user_id' => $owner->id, 'package_id' => $package->id, 'external_practice_id' => '1011163',
            'status' => OrderStatus::Paid, 'payment_status' => PaymentStatus::Paid, 'paid_at' => now(),
        ]);

        return $owner;
    }

    private function colleague(): User
    {
        $user = User::factory()->create(['name' => 'Jordan Reyes']);
        Practice::factory()->create([
            'user_id' => $user->id, 'source_system' => 'talkehr', 'external_practice_id' => '1011163', 'name' => 'Testing Practice',
        ]);

        return $user;
    }

    public function test_only_someone_joining_a_practice_that_already_bought_is_a_member(): void
    {
        $owner = $this->owner();
        $colleague = $this->colleague();

        $this->assertFalse($owner->isPracticeMember());
        $this->assertTrue($colleague->isPracticeMember());

        $stranger = User::factory()->create();
        Practice::factory()->create(['user_id' => $stranger->id, 'source_system' => 'talkehr', 'external_practice_id' => '999']);
        $this->assertFalse($stranger->isPracticeMember());
    }

    public function test_a_member_skips_the_package_screens_and_lands_on_my_account(): void
    {
        $this->owner();
        $colleague = $this->colleague();

        $this->actingAs($colleague)->get(route('portal'))->assertRedirect(route('account'));
    }

    public function test_my_account_hides_overview_plan_documents_and_whats_next_for_a_member(): void
    {
        $this->owner();

        $this->actingAs($this->colleague())->get(route('account'))
            ->assertOk()
            ->assertDontSee('data-account-nav="overview"', false)
            ->assertDontSee('data-account-nav="next-steps"', false)
            ->assertDontSee('data-account-nav="plan"', false)
            ->assertDontSee('data-account-nav="documents"', false)
            ->assertSee('data-account-nav="profile"', false)
            ->assertSee('data-account-nav="activity"', false);
    }

    public function test_the_owner_still_sees_the_full_my_account(): void
    {
        $this->actingAs($this->owner())->get(route('account'))
            ->assertOk()
            ->assertSee('data-account-nav="overview"', false)
            ->assertSee('data-account-nav="plan"', false)
            ->assertSee('data-account-nav="documents"', false);
    }

    public function test_a_member_sees_only_their_own_activity_and_has_no_export(): void
    {
        $owner = $this->owner();
        $colleague = $this->colleague();
        ActivityLog::record('auth.login', 'Signed in as the owner', user: $owner);
        ActivityLog::record('auth.login', 'Signed in as the colleague', user: $colleague);

        // Even a practice admin flag does not widen a member's view.
        $colleague->forceFill(['is_practice_admin' => true])->save();
        $ids = ClientActivity::for($colleague->fresh())->visibleUserIds();
        $this->assertSame([$colleague->id], $ids);

        $this->actingAs($colleague)->get(route('account'))
            ->assertDontSee('data-activity-export', false);

        $this->actingAs($colleague)->get(route('account.activity.export', 'csv'))->assertForbidden();
        $this->actingAs($owner)->get(route('account.activity.export', 'csv'))->assertOk();
    }

    public function test_signing_in_sends_a_member_to_my_account(): void
    {
        $this->owner();
        $colleague = $this->colleague();
        $colleague->forceFill(['password' => 'Secret-pass-123'])->save();

        Livewire::test('auth.login-form')
            ->set('email', $colleague->email)
            ->set('password', 'Secret-pass-123')
            ->call('login')
            ->assertRedirect(route('account'));
    }
}
