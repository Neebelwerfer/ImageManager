<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\ImageCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M11 step 6c (B2): the category/folder picker answers with the full event name its opener gives (`context.answer`),
 * never a name glued together from parts. Every name an opener uses must have a listener on the same page.
 */
class PickerAnswersTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_picker_answer_on_a_page_has_a_listener_there(): void
    {
        $me = User::factory()->create();
        $folder = Album::factory()->create(['owner_id' => $me->id]);
        $category = ImageCategory::factory()->create(['owner_id' => $me->id]);
        // UploadPage.js opens the pickers of a card's panel itself.
        $uploadScript = file_get_contents(resource_path('js/Images/UploadPage.js'));

        $pages = [
            'images' => [route('collection'), ''],
            'folder' => [route('collection.type.show', ['albums', $folder->id]), ''],
            'category' => [route('collection.type.show', ['categories', $category->id]), ''],
            'upload' => [route('upload'), $uploadScript],
        ];
        foreach ($pages as $name => [$url, $script]) {
            $html = html_entity_decode($this->actingAs($me)->get($url)->assertOk()->getContent(), ENT_QUOTES);
            $source = $html . $script;

            preg_match_all("/answer: '([a-z-]+)'/", $source, $answers);
            preg_match_all("/x-on:([a-z-]+)\\.window|addEventListener\\('([a-z-]+)'/", $source, $listeners);
            $listened = array_filter([...$listeners[1], ...$listeners[2]]);

            $this->assertNotEmpty($answers[1], "$name: the page opens the picker");
            foreach (array_unique($answers[1]) as $answer) {
                $this->assertContains($answer, $listened, "$name: nobody listens to the picker answer '$answer'");
            }
            $this->assertStringNotContainsString('context.event', $source, "$name: the old glued name");
        }
    }
}
