<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeContentCampaignNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_active_offer_with_notify_sends_campaign_to_customers(): void
    {
        $customer = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_CUSTOMER,
            'is_admin' => false,
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_ADMIN,
            'is_admin' => true,
        ]);

        $this->seed(RolesAndPermissionsSeeder::class);
        $admin->refresh()->syncRolesByName(['super_admin']);

        $this->actingAs($admin)
            ->post(route('admin.home.offers.store'), [
                'title_en' => 'Istanbul weekend deal',
                'title_ar' => 'عرض عطلة إسطنبول',
                'subtitle_en' => 'Flights from Tripoli this weekend.',
                'subtitle_ar' => 'رحلات من طرابلس هذا الأسبوع.',
                'category' => 'flights',
                'action_type' => 'search_flights',
                'action_value' => '/flights',
                'is_active' => 1,
                'notify_users' => 1,
            ])
            ->assertRedirect(route('admin.home.index', ['tab' => 'offers']));

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $customer->id,
            'template_code' => 'HOME_CONTENT_CAMPAIGN',
        ]);

        $notification = UserNotification::query()
            ->where('user_id', $customer->id)
            ->where('template_code', 'HOME_CONTENT_CAMPAIGN')
            ->firstOrFail();

        $this->assertTrue(
            str_contains((string) $notification->title, 'Istanbul')
            || str_contains((string) $notification->title, 'إسطنبول'),
        );
        $this->assertSame('/flights', data_get($notification->data, 'variables.deep_link'));
        $this->assertSame('offer', data_get($notification->data, 'variables.content_type'));
    }

    public function test_creating_banner_without_notify_flag_skips_campaign_push(): void
    {
        $customer = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_CUSTOMER,
            'is_admin' => false,
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_ADMIN,
            'is_admin' => true,
        ]);

        $this->seed(RolesAndPermissionsSeeder::class);
        $admin->refresh()->syncRolesByName(['super_admin']);

        $this->actingAs($admin)
            ->post(route('admin.home.banners.store'), [
                'title_en' => 'Quiet banner',
                'action_type' => 'none',
                'is_active' => 1,
                'notify_users' => 0,
            ])
            ->assertRedirect(route('admin.home.index', ['tab' => 'banners']));

        $this->assertDatabaseMissing('user_notifications', [
            'user_id' => $customer->id,
            'template_code' => 'HOME_CONTENT_CAMPAIGN',
        ]);
    }

    public function test_inactive_offer_does_not_notify_even_with_flag(): void
    {
        $customer = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_CUSTOMER,
            'is_admin' => false,
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'account_type' => User::ACCOUNT_TYPE_ADMIN,
            'is_admin' => true,
        ]);

        $this->seed(RolesAndPermissionsSeeder::class);
        $admin->refresh()->syncRolesByName(['super_admin']);

        $this->actingAs($admin)
            ->post(route('admin.home.offers.store'), [
                'title_en' => 'Draft offer',
                'category' => 'hotels',
                'action_type' => 'none',
                'is_active' => 0,
                'notify_users' => 1,
            ])
            ->assertRedirect(route('admin.home.index', ['tab' => 'offers']));

        $this->assertDatabaseMissing('user_notifications', [
            'user_id' => $customer->id,
            'template_code' => 'HOME_CONTENT_CAMPAIGN',
        ]);
    }
}
