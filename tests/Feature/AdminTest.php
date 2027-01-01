<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\TestMail;
use App\Models\Category;
use App\Models\Contract;
use App\Models\Partner;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_administrators_reach_the_admin_pages(): void
    {
        foreach ([$this->viewer(), $this->editor()] as $user) {
            $this->actingAs($user)->get(route('categories.index'))->assertForbidden();
            $this->actingAs($user)->get(route('users.index'))->assertForbidden();
            $this->actingAs($user)->get(route('settings'))->assertForbidden();
            $this->actingAs($user)->post(route('users.store'), [])->assertForbidden();
            $this->actingAs($user)->put(route('settings.update'), [])->assertForbidden();
        }
    }

    public function test_categories_are_managed_and_deleting_keeps_contracts(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('categories.store'), ['name' => 'Leases', 'color' => 'teal'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('categories.store'), ['name' => 'Leases', 'color' => 'blue'])->assertSessionHasErrors('name');
        $this->actingAs($admin)->post(route('categories.store'), ['name' => 'Other', 'color' => 'url(x)'])->assertSessionHasErrors('color');

        $category = Category::query()->sole();
        $this->actingAs($admin)->put(route('categories.update', $category), ['name' => 'Premises', 'color' => 'green'])->assertSessionHasNoErrors();
        $this->assertSame('Premises', $category->fresh()->name);

        $contract = Contract::factory()->create(['category_id' => $category->id]);
        $this->actingAs($admin)->delete(route('categories.destroy', $category))->assertRedirect();
        $this->assertModelMissing($category);
        $this->assertNull($contract->fresh()->category_id);
    }

    public function test_an_administrator_adds_and_edits_users(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'New Person', 'email' => 'New@Example.com', 'role' => 'viewer', 'locale' => 'fi',
            'is_active' => '1', 'password' => 'another long password',
        ])->assertRedirect(route('users.index'));

        $user = User::query()->where('email', 'new@example.com')->sole();
        $this->assertSame(UserRole::Viewer, $user->role);
        $this->assertTrue(Hash::check('another long password', $user->password));

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Duplicate', 'email' => 'new@example.com', 'role' => 'viewer', 'locale' => 'fi', 'password' => 'another long password',
        ])->assertSessionHasErrors('email');
        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Weak', 'email' => 'weak@example.com', 'role' => 'viewer', 'locale' => 'fi', 'password' => 'short',
        ])->assertSessionHasErrors('password');

        // Editing without a password keeps the old one; a new password also unlocks the account.
        $user->forceFill(['locked_until' => now()->addMinutes(10)])->save();
        $this->actingAs($admin)->put(route('users.update', $user), [
            'name' => 'Renamed', 'email' => 'new@example.com', 'role' => 'editor', 'locale' => 'en', 'is_active' => '1', 'password' => '',
        ])->assertRedirect(route('users.index'));
        $this->assertTrue(Hash::check('another long password', $user->fresh()->password));
        $this->actingAs($admin)->put(route('users.update', $user), [
            'name' => 'Renamed', 'email' => 'new@example.com', 'role' => 'editor', 'locale' => 'en', 'is_active' => '1', 'password' => 'a brand new password',
        ])->assertRedirect(route('users.index'));
        $user->refresh();
        $this->assertSame(UserRole::Editor, $user->role);
        $this->assertTrue(Hash::check('a brand new password', $user->password));
        $this->assertNull($user->locked_until);
    }

    public function test_the_last_active_administrator_is_kept(): void
    {
        $admin = $this->admin(['email' => 'admin@example.com']);
        $input = ['name' => $admin->name, 'email' => 'admin@example.com', 'locale' => 'en', 'is_active' => '1'];

        $this->actingAs($admin)->put(route('users.update', $admin), $input + ['role' => 'editor'])->assertSessionHasErrors('role');
        $this->actingAs($admin)->put(route('users.update', $admin), ['is_active' => '0', 'role' => 'admin'] + $input)->assertSessionHasErrors('is_active');
        $this->assertSame(UserRole::Admin, $admin->fresh()->role);

        $other = $this->admin();
        $this->actingAs($other)->put(route('users.update', $admin), $input + ['role' => 'editor'])->assertSessionHasNoErrors();
        $this->assertSame(UserRole::Editor, $admin->fresh()->role);
    }

    public function test_settings_are_validated_and_saved(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('settings.update'), ['default_reminder_days' => 'often'])->assertSessionHasErrors('default_reminder_days');
        $this->actingAs($admin)->put(route('settings.update'), ['default_reminder_days' => '400'])->assertSessionHasErrors('default_reminder_days');
        $this->actingAs($admin)->put(route('settings.update'), [
            'organization_name' => 'Example Ltd', 'default_reminder_days' => '14, 60, 30', 'email_reminders_enabled' => '0',
        ])->assertSessionHasNoErrors();

        $settings = Setting::current();
        $this->assertSame('Example Ltd', $settings->organization_name);
        $this->assertSame([60, 30, 14], $settings->reminderOffsets());
        $this->assertFalse($settings->email_reminders_enabled);
    }

    public function test_a_test_email_is_sent_to_the_administrator(): void
    {
        Mail::fake();
        $admin = $this->admin(['email' => 'admin@example.com']);

        $this->actingAs($admin)->post(route('settings.test-email'))->assertSessionHas('status');

        Mail::assertSent(TestMail::class, fn (TestMail $mail) => $mail->hasTo('admin@example.com'));
    }

    public function test_partners_in_use_cannot_be_deleted(): void
    {
        $admin = $this->admin();
        $partner = Partner::factory()->create();
        Contract::factory()->create(['partner_id' => $partner->id]);
        $unused = Partner::factory()->create();

        $this->actingAs($this->editor())->delete(route('partners.destroy', $unused))->assertForbidden();
        $this->actingAs($admin)->delete(route('partners.destroy', $partner))->assertSessionHas('error');
        $this->assertModelExists($partner);
        $this->actingAs($admin)->delete(route('partners.destroy', $unused))->assertRedirect(route('partners.index'));
        $this->assertModelMissing($unused);
    }

    public function test_editors_manage_partners_with_validated_details(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->post(route('partners.store'), ['name' => 'Bad', 'website' => 'javascript:alert(1)'])->assertSessionHasErrors('website');
        $this->actingAs($editor)->post(route('partners.store'), ['name' => 'Bad', 'phone' => '<b>'])->assertSessionHasErrors('phone');
        $this->actingAs($editor)->post(route('partners.store'), [
            'name' => 'Example Ltd', 'business_id' => '1234567-8', 'email' => 'sales@example.com', 'phone' => '+358 (0)9 123 456', 'website' => 'https://example.com',
        ])->assertRedirect();

        $partner = Partner::query()->sole();
        $this->actingAs($this->viewer())->post(route('partners.store'), ['name' => 'Viewer'])->assertForbidden();
        $this->actingAs($editor)->get(route('partners.index', ['q' => '1234567']))->assertSee('Example Ltd');
        $this->actingAs($editor)->get(route('partners.index', ['q' => 'nobody']))->assertSee('No partners match your search.')->assertDontSee('No partners yet.');
        $this->actingAs($editor)->put(route('partners.update', $partner), ['name' => 'Renamed Ltd'])->assertRedirect(route('partners.show', $partner));
        $this->assertSame('Renamed Ltd', $partner->fresh()->name);
    }
}
