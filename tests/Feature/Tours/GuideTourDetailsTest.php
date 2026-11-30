<?php

namespace Tests\Feature\Tours;

use App\Models\Shop\Tour_reservation;
use App\Services\TourGuideService;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/**
 * Guide page + tour details modal for a plain helper guide (role Guide only, no admin
 * permissions). docs/FUNCTIONS_DOCS/shop/tour_guides.md#guide-role--guide-page
 */
class GuideTourDetailsTest extends TourTestCase
{
    public function test_helper_guide_sees_tour_in_panel_and_opens_details(): void
    {
        $tour = $this->tour();
        $helper = $this->user(['name' => 'Helper']);
        $this->assertNull(TourGuideService::add_guide($tour, $helper->id));
        $this->assertFalse($helper->fresh()->hasPermissionFor('tour', 'show'), 'helper is not an admin');

        Sanctum::actingAs($helper->fresh());

        $panel = $this->getJson('/api/set_tour/get_guide_panel')->assertOk();
        $row = collect($panel->json('tours'))->firstWhere('id', $tour->id);
        $this->assertNotNull($row);
        $this->assertSame(2, $row['guides_count'], 'general + helper');
        $this->assertFalse($row['is_main']);
        $this->assertArrayHasKey('category', $row);
        $this->assertArrayHasKey('my_upcoming', $row);

        $this->getJson('/api/set_tour/get_guide_tour/' . $tour->id)->assertOk()
            ->assertJsonPath('id', $tour->id)
            ->assertJsonStructure(['us', 'ka', 'images', 'schedule', 'summary', 'prices', 'guides', 'currency']);
    }

    public function test_guide_in_charge_only_sees_tour_and_details(): void
    {
        $tour = $this->tour();
        $guide = $this->user(['name' => 'InCharge']);
        $r = Tour_reservation::create(['tour_id' => $tour->id, 'name' => 'Guest', 'email' => 'g@example.test', 'check_in' => now()->addDays(10)->toDateString(), 'persons' => 2]);
        DB::table('tour_reservations')->where('id', $r->id)->update(['guide_id' => $guide->id]);

        Sanctum::actingAs($guide->fresh());

        $tours = collect($this->getJson('/api/set_tour/get_guide_panel')->assertOk()->json('tours'));
        $this->assertTrue((bool) optional($tours->firstWhere('id', $tour->id))['in_charge_only']);
        $this->assertSame(1, optional($tours->firstWhere('id', $tour->id))['my_upcoming']);

        // the modal lists this tour's reservations in my charge
        $mine = $this->getJson('/api/set_tour/get_guide_tour/' . $tour->id)->assertOk()->json('my_reservations');
        $this->assertSame([$r->id], array_column($mine, 'id'));
        $this->assertTrue($mine[0]['upcoming']);
    }

    public function test_guide_cannot_open_a_tour_they_have_nothing_to_do_with(): void
    {
        $tour = $this->tour();
        $stranger = $this->user(['name' => 'Stranger']);
        Sanctum::actingAs($stranger->fresh());
        $this->getJson('/api/set_tour/get_guide_tour/' . $tour->id)->assertStatus(403);
    }

    public function test_tour_creator_without_guide_role_gets_it(): void
    {
        $tour = $this->tour();
        $u = $this->user(['name' => 'Creator']);
        DB::table('user_role')->where('user_id', $u->id)->delete();
        $this->assertFalse($u->fresh()->hasPermissionFor('tour_guide', 'show'));

        TourGuideService::add_guide($tour, $u->id, false);
        $this->assertTrue($u->fresh()->hasPermissionFor('tour_guide', 'show'));
    }
}
