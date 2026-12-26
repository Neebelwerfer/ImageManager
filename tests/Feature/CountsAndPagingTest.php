<?php

namespace Tests\Feature;

use App\Livewire\Admin\Users as AdminUsers;
use App\Livewire\Manage\Albums as ManageAlbums;
use App\Livewire\Manage\Categories as ManageCategories;
use App\Models\Album;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\LoginActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** M11 step 6b: counts come from one COUNT query (withCount) and lists are paged in the query; the numbers shown stay the same. */
class CountsAndPagingTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_admin_users_page_counts_only_images_not_in_recently_deleted(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $user = User::factory()->create(['name' => 'Counted Person']);
        Image::factory()->count(3)->create(['owner_id' => $user->id]);
        Image::factory()->create(['owner_id' => $user->id])->delete();

        Livewire::actingAs($admin)->test(AdminUsers::class)
            ->assertOk()
            ->assertSeeInOrder(['Counted Person', $user->email, '3'], false);
    }

    public function test_the_admin_users_page_has_the_paging_bar(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        User::factory()->count(20)->create(); // 21 people with the admin: the second page holds one

        Livewire::actingAs($admin)->test(AdminUsers::class)
            ->assertSeeHtml('data-testid="pagination"')->assertSee('Page 1 of 2')
            ->call('nextPage')->assertSee('Page 2 of 2');
    }

    public function test_the_manage_pages_count_like_before(): void
    {
        $me = User::factory()->create();
        $folder = Album::factory()->create(['owner_id' => $me->id, 'name' => 'Counted folder']);
        $category = ImageCategory::factory()->create(['owner_id' => $me->id, 'name' => 'Counted category']);
        $images = Image::factory()->count(3)->create(['owner_id' => $me->id, 'category_id' => $category->id]);
        foreach ($images as $image) {
            $folder->images()->attach($image, ['added_by' => $me->id]);
        }
        $images[0]->delete(); // Recently deleted images were never counted

        Livewire::actingAs($me)->test(ManageAlbums::class)->assertSeeInOrder(['Counted folder', 'Images: 2']);
        Livewire::actingAs($me)->test(ManageCategories::class)->assertSeeInOrder(['Counted category', 'Images: 2']);
    }

    public function test_the_manage_folders_page_has_the_paging_bar_instead_of_cutting_silently(): void
    {
        $me = User::factory()->create();
        foreach (range(51, 1) as $number) {
            Album::factory()->create(['owner_id' => $me->id, 'name' => sprintf('Folder %02d', $number)]);
        }

        $page = Livewire::actingAs($me)->test(ManageAlbums::class)
            ->assertSeeInOrder(['Folder 01', 'Folder 50'])->assertDontSee('Folder 51')->assertSee('Page 1 of 2');
        $page->call('nextPage')->assertSee('Folder 51')->assertDontSee('Folder 50');
    }

    public function test_login_tries_are_newest_first_ten_per_page(): void
    {
        $me = User::factory()->create();
        foreach (range(1, 12) as $minutesAgo) {
            LoginActivity::create(['user_id' => $me->id, 'time' => now()->subMinutes($minutesAgo), 'ip' => 'ip-' . (100 + $minutesAgo), 'is_successful' => true]);
        }

        $page = Volt::actingAs($me)->test('profile.login-activity');
        $page->assertSeeInOrder(['ip-101', 'ip-102', 'ip-110'])->assertDontSee('ip-111');
        $page->call('nextPage')->assertSeeInOrder(['ip-111', 'ip-112'])->assertDontSee('ip-101');
    }
}
