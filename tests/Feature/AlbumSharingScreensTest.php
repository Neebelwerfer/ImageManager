<?php

namespace Tests\Feature;

use App\Livewire\Collection\Albums as AlbumsPage;
use App\Livewire\Collection\Images as ImagesPage;
use App\Livewire\Collection\Show\Collection as AlbumPage;
use App\Livewire\Modal\Album\Participants;
use App\Livewire\Modal\Image\AddTag;
use App\Livewire\Modal\Image\Details;
use App\Models\Album;
use App\Models\Image;
use App\Models\Tags;
use App\Models\User;
use App\Services\AlbumService;
use App\Services\TagService;
use App\Support\Enums\AlbumRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\WritesImageFiles;
use Tests\TestCase;

/** U5-U9, U12 / V5-V7, V12: what the screens and files let each role do. */
class AlbumSharingScreensTest extends TestCase
{
    use RefreshDatabase, WritesImageFiles;

    private User $owner;
    private User $sharee;
    private User $stranger;
    private Album $album;
    private Image $shared;
    private Image $private;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        [$this->owner, $this->sharee, $this->stranger] = User::factory()->count(3)->create()->all();
        $this->album = Album::factory()->create(['owner_id' => $this->owner->id, 'name' => 'Holiday']);
        $this->shared = Image::factory()->create(['owner_id' => $this->owner->id]);
        $this->private = Image::factory()->create(['owner_id' => $this->owner->id]);
        $this->writeImageFiles($this->shared);
        $this->writeImageFiles($this->private);
        app(AlbumService::class)->addImage($this->owner, $this->shared, $this->album);
        app(AlbumService::class)->share($this->owner, $this->album, $this->sharee, AlbumRole::Viewer);
    }

    protected function tearDown(): void
    {
        $this->deleteImageFiles($this->shared);
        $this->deleteImageFiles($this->private);
        parent::tearDown();
    }

    public function test_sharee_gets_files_of_album_images_only(): void
    {
        $this->actingAs($this->sharee)->get('/images/' . $this->shared->uuid)->assertOk();
        $this->actingAs($this->sharee)->get('/thumbnail/' . $this->shared->uuid)->assertOk();
        $this->actingAs($this->sharee)->get('/images/' . $this->private->uuid)->assertNotFound();
        $this->actingAs($this->stranger)->get('/images/' . $this->shared->uuid)->assertNotFound();
    }

    public function test_albums_page_lists_shared_album_with_owner_name_and_email(): void
    {
        Livewire::actingAs($this->sharee)->test(AlbumsPage::class)
            ->assertSee('Holiday')->assertSee($this->owner->name)->assertSee($this->owner->email);
        Livewire::actingAs($this->stranger)->test(AlbumsPage::class)->assertDontSee('Holiday');
    }

    public function test_album_page_shows_shared_images_to_sharee_and_404s_for_stranger(): void
    {
        $page = Livewire::actingAs($this->sharee)->test(AlbumPage::class, ['collectionType' => 'albums', 'collectionID' => $this->album->id])->assertOk();
        $this->assertSame('Holiday', $page->instance()->collectionName);
        $this->getJson(route('grid.list', $page->viewData('gridConfig')['params']))->assertJson(['ids' => [$this->shared->uuid]]);
        $this->assertSame(AlbumRole::Viewer, $page->instance()->albumRole());
        Livewire::actingAs($this->stranger)->test(AlbumPage::class, ['collectionType' => 'albums', 'collectionID' => $this->album->id])
            ->assertNotFound();
    }

    public function test_images_page_includes_shared_only_when_asked(): void
    {
        $mine = Image::factory()->create(['owner_id' => $this->sharee->id]);

        // The page tells the grid which list to ask for; the list endpoint answers with the ids.
        $page = Livewire::actingAs($this->sharee)->test(ImagesPage::class);
        $this->assertFalse($page->viewData('gridConfig')['params']['shared']);
        $this->actingAs($this->sharee)->getJson(route('grid.list', $page->viewData('gridConfig')['params']))->assertJson(['ids' => [$mine->uuid]]);

        $page->set('includeShared', true);
        $params = $page->viewData('gridConfig')['params'];
        $this->assertTrue($params['shared']);
        $this->assertEqualsCanonicalizing([$mine->uuid, $this->shared->uuid], $this->actingAs($this->sharee)->getJson(route('grid.list', $params))->json('ids'));
    }

    public function test_details_is_read_only_for_a_sharee_and_shows_the_owner(): void
    {
        $tag = Tags::factory()->create(['name' => 'dog']);
        $this->shared->tags()->attach($tag, ['added_by' => $this->owner->id]);

        $component = Livewire::actingAs($this->sharee)->test(Details::class, ['imageUuid' => $this->shared->uuid])
            ->assertSee('Dog')->assertSee($this->owner->email)->assertDontSee('modal.image.add-tag')->assertDontSee('Delete');

        // The Add Tag modal refuses to open on an image the user does not own, and cannot be forged into tagging it.
        Livewire::actingAs($this->sharee)->test(AddTag::class, ['imageUuid' => $this->shared->uuid])->assertNotFound();
        $this->assertSame(['dog'], $this->shared->tags()->pluck('name')->all(), 'a sharee cannot tag');

        $component->call('removeTag', $tag->id);
        $this->assertSame(1, $this->shared->tags()->count());

        $component->call('deleteImage');
        $this->assertNotNull(Image::find($this->shared->uuid), 'a sharee cannot delete');
    }

    public function test_category_stays_private_to_the_owner(): void
    {
        $category = \App\Models\ImageCategory::factory()->create(['owner_id' => $this->owner->id, 'name' => 'SECRETCAT']);
        $this->shared->update(['category_id' => $category->id]);

        Livewire::actingAs($this->owner)->test(Details::class, ['imageUuid' => $this->shared->uuid])->assertSee('SECRETCAT');
        Livewire::actingAs($this->sharee)->test(Details::class, ['imageUuid' => $this->shared->uuid])->assertDontSee('SECRETCAT');
    }

    public function test_tag_suggestion_with_quotes_stays_a_string_argument(): void
    {
        $evil = "x'),\$wire.deleteImage(),('";
        $this->shared->tags()->attach(Tags::factory()->create(['name' => $evil]), ['added_by' => $this->owner->id]);

        $html = Livewire::actingAs($this->owner)->test(AddTag::class, ['imageUuid' => $this->private->uuid])->set('name', 'x')->html();

        // The attribute value, read back the way a browser does, must be one call with one string argument.
        preg_match('/wire:click="(pick\(.*?\))"/s', $html, $m);
        $this->assertNotEmpty($m, 'suggestion button is rendered');
        $call = html_entity_decode($m[1], ENT_QUOTES);
        $this->assertSame(1, substr_count($call, 'pick('), 'one call');
        $this->assertStringNotContainsString("'),\$wire", $call, 'the quote inside the name cannot end the string');
        $this->assertStringNotContainsString('"),$wire', $call);
    }

    public function test_viewer_cannot_probe_which_emails_have_accounts(): void
    {
        $known = User::factory()->create();
        $modal = Livewire::actingAs($this->sharee)->test(Participants::class, ['albumId' => $this->album->id]);

        $modal->set('email', $known->email)->call('invite');
        $known_error = $modal->errors()->first('email');
        $modal->set('email', 'nobody@example.test')->call('invite');
        $this->assertSame($known_error, $modal->errors()->first('email'), 'same answer for known and unknown emails');
    }

    public function test_forged_role_is_refused_not_a_server_error(): void
    {
        $new = User::factory()->create();
        Livewire::actingAs($this->owner)->test(Participants::class, ['albumId' => $this->album->id])
            ->set('email', $new->email)->set('newRole', 'owner')->call('invite')->assertHasErrors('email')
            ->call('changeRole', $this->sharee->id, 'superadmin')->assertHasErrors('email');
        $this->assertFalse($this->album->shares()->where('shared_with_user_id', $new->id)->exists());
        $this->assertSame(AlbumRole::Viewer, $this->album->shares()->where('shared_with_user_id', $this->sharee->id)->first()->role);
    }

    public function test_album_thumbnail_cache_cannot_point_at_an_image_that_left_the_album(): void
    {
        \Illuminate\Support\Facades\Cache::put('album-thumbnail-'.$this->album->id, $this->private->uuid, 3600);
        $image = Livewire::actingAs($this->sharee)->test(AlbumsPage::class)->instance()->getImageFromAlbum($this->album);
        $this->assertSame($this->shared->uuid, $image->uuid);
    }

    public function test_details_404_for_an_image_outside_shared_albums(): void
    {
        Livewire::actingAs($this->sharee)->test(Details::class, ['imageUuid' => $this->private->uuid])->assertNotFound();
    }

    public function test_owner_types_a_tag_which_becomes_global_lowercase_and_is_suggested(): void
    {
        // A tag that exists on an image the user can see is suggested; one on a stranger's image is not.
        $other = Image::factory()->create(['owner_id' => $this->stranger->id]);
        $other->tags()->attach(Tags::factory()->create(['name' => 'secretdog']), ['added_by' => $this->stranger->id]);
        $this->shared->tags()->attach(Tags::factory()->create(['name' => 'doggo']), ['added_by' => $this->owner->id]);
        $this->private->tags()->attach(Tags::factory()->create(['name' => 'dolphin']), ['added_by' => $this->owner->id]);

        $modal = Livewire::actingAs($this->owner)->test(AddTag::class, ['imageUuid' => $this->private->uuid])->set('name', 'dog');
        $this->assertSame(['doggo'], $modal->instance()->suggestions(), 'secretdog and the own tag dolphin are not suggested');

        $modal->set('name', '  DoGGo ')->call('save')->assertDispatched('imageTagsChanged');
        $this->assertEqualsCanonicalizing(['dolphin', 'doggo'], $this->private->tags()->pluck('name')->all());
        $this->assertSame(1, Tags::where('name', 'doggo')->count(), 'one global tag, not a copy');
    }

    public function test_sharee_suggestions_come_from_tags_on_images_they_can_see(): void
    {
        $this->shared->tags()->attach(Tags::factory()->create(['name' => 'beach']), ['added_by' => $this->owner->id]);
        $this->private->tags()->attach(Tags::factory()->create(['name' => 'beachprivate']), ['added_by' => $this->owner->id]);
        $mine = Image::factory()->create(['owner_id' => $this->sharee->id]);

        $modal = Livewire::actingAs($this->sharee)->test(AddTag::class, ['imageUuid' => $mine->uuid])->set('name', 'bea');
        $this->assertSame(['beach'], $modal->instance()->suggestions());
    }

    public function test_partial_tag_search_on_shared_images(): void
    {
        $this->shared->tags()->attach(Tags::factory()->create(['name' => 'landscape']), ['added_by' => $this->owner->id]);
        $page = Livewire::actingAs($this->sharee)->test(ImagesPage::class)->set('includeShared', true)->set('tags', 'land');
        $this->actingAs($this->sharee)->getJson(route('grid.list', $page->viewData('gridConfig')['params']))->assertJson(['ids' => [$this->shared->uuid]]);
    }

    public function test_participants_modal_invite_change_remove(): void
    {
        $new = User::factory()->create();
        $modal = Livewire::actingAs($this->owner)->test(Participants::class, ['albumId' => $this->album->id])
            ->assertSee($this->sharee->email)
            ->set('email', $new->email)->set('newRole', 'contributor')->call('invite');
        $this->assertSame(AlbumRole::Contributor, $this->album->shares()->where('shared_with_user_id', $new->id)->first()->role);

        $modal->call('changeRole', $new->id, 'manager');
        $this->assertSame(AlbumRole::Manager, $this->album->shares()->where('shared_with_user_id', $new->id)->first()->role);

        $modal->call('remove', $new->id);
        $this->assertFalse($this->album->shares()->where('shared_with_user_id', $new->id)->exists());

        $modal->set('email', 'nobody@example.test')->call('invite')->assertHasErrors('email');
    }

    public function test_participants_modal_refuses_a_viewer_and_a_stranger(): void
    {
        $new = User::factory()->create();
        Livewire::actingAs($this->sharee)->test(Participants::class, ['albumId' => $this->album->id])
            ->assertDontSee('Invite by email')
            ->set('email', $new->email)->call('invite')->assertHasErrors('email');
        $this->assertFalse($this->album->shares()->where('shared_with_user_id', $new->id)->exists());

        Livewire::actingAs($this->stranger)->test(Participants::class, ['albumId' => $this->album->id])->assertNotFound();
    }

    public function test_leave_removes_the_share(): void
    {
        Livewire::actingAs($this->sharee)->test(Participants::class, ['albumId' => $this->album->id])->call('leave');
        $this->assertFalse($this->album->shares()->where('shared_with_user_id', $this->sharee->id)->exists());
        $this->actingAs($this->sharee)->get('/images/' . $this->shared->uuid)->assertNotFound();
    }

    public function test_add_tag_modal_without_an_image_hands_the_tag_back_to_the_upload_page(): void
    {
        Livewire::actingAs($this->owner)->test(AddTag::class)->set('name', 'Sunset')->call('save')
            ->assertDispatched('tagSelected', fn ($event, $params) => ($params[0]['name'] ?? null) === 'sunset' && isset($params[0]['id']));
        $this->assertSame(1, Tags::where('name', 'sunset')->count());
    }

    public function test_add_tag_modal_enforces_the_name_rules(): void
    {
        $modal = Livewire::actingAs($this->owner)->test(AddTag::class, ['imageUuid' => $this->private->uuid]);
        foreach (['two words', 'ab', str_repeat('a', TagService::MAX_NAME_LENGTH_CHARS + 1)] as $bad) {
            $modal->set('name', $bad)->call('save')->assertHasErrors('name');
        }
        $this->assertSame(0, $this->private->tags()->count());

        $modal->set('name', 'abc')->call('save')->assertHasNoErrors();
        $modal->set('name', str_repeat('b', TagService::MAX_NAME_LENGTH_CHARS))->call('save')->assertHasNoErrors();
        $this->assertSame(2, $this->private->tags()->count(), 'the limits themselves are allowed');
    }

    public function test_tag_service_refuses_invalid_names_even_when_called_directly(): void
    {
        $this->expectException(\Exception::class);
        app(TagService::class)->getOrCreate('ab');
    }

    public function test_tags_are_shown_with_a_capital_first_letter_but_stored_lowercase(): void
    {
        $this->private->tags()->attach(Tags::factory()->create(['name' => 'beach']), ['added_by' => $this->owner->id]);
        $this->shared->tags()->attach(Tags::factory()->create(['name' => 'beachball']), ['added_by' => $this->owner->id]);

        Livewire::actingAs($this->owner)->test(Details::class, ['imageUuid' => $this->private->uuid])->assertSee('Beach')->assertDontSee('>beach<', false);
        Livewire::actingAs($this->owner)->test(AddTag::class, ['imageUuid' => $this->private->uuid])->set('name', 'beachb')->assertSee('Beachball');
        $this->assertSame(['beach'], $this->private->tags()->pluck('name')->all());
    }

    public function test_name_rules_reject_any_whitespace_and_a_leading_dash(): void
    {
        $service = app(TagService::class);
        // Look-alike spaces (no-break, thin, ideographic, line separator) count as spaces too.
        foreach (["tab\tbed", "line\nbreak", "nbsp\u{00A0}x", "thin\u{2009}x", "wide\u{3000}x", "sep\u{2028}x", '-cat', 'ab', str_repeat('a', 51)] as $bad) {
            $this->assertNotNull($service->nameProblem($bad), 'should be refused: ' . json_encode($bad));
        }
        // Length counts characters, not bytes: 50 two-byte letters still fit.
        foreach (['abc', 'a-b', str_repeat('a', 50), 'Österreich', str_repeat('é', 50)] as $good) {
            $this->assertNull($service->nameProblem($good), 'should be accepted: ' . $good);
        }
    }

    public function test_an_existing_tag_that_breaks_the_rules_can_still_be_reused(): void
    {
        $old = Tags::factory()->create(['name' => 'ok']);
        $this->assertSame($old->id, app(TagService::class)->getOrCreate('OK')->id);
        $this->assertSame(1, Tags::count());
    }

    public function test_people_modal_does_not_crash_when_access_disappears_while_open(): void
    {
        $modal = Livewire::actingAs($this->sharee)->test(Participants::class, ['albumId' => $this->album->id]);
        $this->album->shares()->delete();
        $modal->call('$refresh')->assertNotFound();
    }

    public function test_the_image_page_ignores_a_deleted_event_for_another_image(): void
    {
        $page = Livewire::actingAs($this->sharee)->test(\App\Livewire\ImageShow::class, ['imageUuid' => $this->shared->uuid]);
        $page->dispatch('imageDeleted', uuid: $this->private->uuid)->assertNoRedirect();
        $this->assertNotNull(Image::find($this->shared->uuid));
        $this->assertNotNull(Image::find($this->private->uuid));
    }

    public function test_a_sharee_cannot_delete_through_the_image_page_event(): void
    {
        Livewire::actingAs($this->sharee)->test(\App\Livewire\ImageShow::class, ['imageUuid' => $this->shared->uuid])
            ->dispatch('imageDeleted', uuid: $this->shared->uuid)->assertRedirect(route('collection'));
        $this->assertNotNull(Image::find($this->shared->uuid), 'the page only leaves, it deletes nothing');
    }

    public function test_foreign_album_and_category_ids_into_details_events_change_nothing(): void
    {
        $theirs = Album::factory()->create(['owner_id' => $this->stranger->id]);
        $mine = Image::factory()->create(['owner_id' => $this->owner->id]);

        Livewire::actingAs($this->owner)->test(Details::class, ['imageUuid' => $mine->uuid])
            ->dispatch('albumSelected', $theirs->id)->dispatch('categorySelected', 999999)->dispatch('categorySelected', -1);
        $this->assertSame(0, $mine->albums()->count());
        $this->assertNull($mine->fresh()->category_id);

        // None removes the image's own category.
        $own = \App\Models\ImageCategory::factory()->create(['owner_id' => $this->owner->id]);
        $mine->update(['category_id' => $own->id]);
        Livewire::actingAs($this->owner)->test(Details::class, ['imageUuid' => $mine->uuid])->dispatch('categorySelected', 999999);
        $this->assertSame($own->id, $mine->fresh()->category_id, 'an unknown id changes nothing');
        Livewire::actingAs($this->owner)->test(Details::class, ['imageUuid' => $mine->uuid])->dispatch('categorySelected', -1);
        $this->assertNull($mine->fresh()->category_id);
    }
    public function test_a_deleted_image_is_not_served_during_the_grace_period(): void
    {
        app(\App\Services\ImageService::class)->deleteImage($this->shared);

        // The files are still on disk for the grace period, so only the soft-delete scope keeps them private.
        $this->assertTrue(\Illuminate\Support\Facades\Storage::disk('local')->exists($this->shared->getImagePath()));
        foreach ([$this->owner, $this->sharee] as $user) {
            $this->actingAs($user)->get('/images/' . $this->shared->uuid)->assertNotFound();
            $this->actingAs($user)->get('/thumbnail/' . $this->shared->uuid)->assertNotFound();
        }
    }

    public function test_participant_actions_fail_cleanly_when_access_ends_while_the_modal_is_open(): void
    {
        // A fresh modal per call: after a 404 the test helper has no snapshot left to reuse.
        $open = fn () => Livewire::actingAs($this->sharee)->test(Participants::class, ['albumId' => $this->album->id]);
        $leave = $open();
        $remove = $open();
        $change = $open();
        $this->album->shares()->where('shared_with_user_id', $this->sharee->id)->delete();

        $leave->call('leave')->assertNotFound();
        $remove->call('remove', $this->owner->id)->assertNotFound();
        $change->call('changeRole', $this->owner->id, 'viewer')->assertNotFound();
    }

    public function test_add_tag_modal_reuses_an_old_tag_that_breaks_the_rules_but_refuses_a_new_one(): void
    {
        Tags::create(['name' => 'ok']);
        $modal = Livewire::actingAs($this->owner)->test(AddTag::class, ['imageUuid' => $this->private->uuid]);

        $modal->set('name', 'ok')->call('save')->assertHasNoErrors();
        $this->assertTrue($this->private->tags()->where('name', 'ok')->exists());

        Livewire::actingAs($this->owner)->test(AddTag::class, ['imageUuid' => $this->private->uuid])
            ->set('name', 'no')->call('save')->assertHasErrors('name');
        $this->assertFalse(Tags::where('name', 'no')->exists());
    }
}
